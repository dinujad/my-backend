<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChatConversation;
use App\Models\Order;
use App\Models\QuoteRequest;
use App\Services\OrderService;
use App\Services\QuoteRequestService;
use App\Support\ProductMediaPath;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What the PrintWorks ERP shows and changes on the website. Guarded by ErpTokenMiddleware. */
class ErpController extends Controller
{
    /** A quote request nobody has priced yet. */
    private const QUOTES_OPEN = ['new', 'reviewing', 'awaiting_pricing', 'customer_responded'];

    private const ORDER_TABS = ['to_make', 'cod', 'pending', 'shipped', 'delivered', 'cancelled', 'all'];

    /** Chats older than this are counted apart, so forgotten ones do not hide today's. */
    private const CHAT_DAYS = 7;

    public function summary(): JsonResponse
    {
        $toMake = $this->orders('to_make');
        $waiting = ChatConversation::where('status', 'waiting');
        $recent = now()->subDays(self::CHAT_DAYS);
        $unanswered = ChatConversation::whereIn('status', ['assigned', 'active', 'transferred'])
            ->where('last_activity_at', '>=', $recent)
            ->whereHas('messages', fn ($q) => $q->where('sender_type', 'customer')->where('is_read', false));

        return response()->json([
            'orders' => [
                'to_make' => (clone $toMake)->count(),
                'cod' => $this->orders('cod')->count(),
                // Oldest first: they have waited the longest.
                'list' => (clone $toMake)->with(['customer', 'items', 'payments'])->oldest()->limit(200)->get()
                    ->map(fn (Order $o) => $this->orderRow($o)),
            ],
            'quotes' => [
                'new' => QuoteRequest::where('status', 'new')->count(),
                'open' => QuoteRequest::whereIn('status', self::QUOTES_OPEN)->count(),
                'list' => QuoteRequest::with('items')->where('status', 'new')->oldest()->limit(5)->get()
                    ->map(fn (QuoteRequest $q) => $this->quoteRow($q)),
            ],
            'chats' => [
                'waiting' => (clone $waiting)->where('last_activity_at', '>=', $recent)->count(),
                'waiting_old' => (clone $waiting)->where('last_activity_at', '<', $recent)->count(),
                'unanswered' => $unanswered->count(),
                'list' => (clone $waiting)->with(['customer', 'messages' => fn ($q) => $q->where('sender_type', 'customer')->orderBy('id')])
                    ->where('last_activity_at', '>=', $recent)->oldest()->limit(5)->get()
                    ->map(fn (ChatConversation $c) => [
                        'id' => $c->id,
                        'name' => $c->customer_name ?: ($c->customer?->name ?: 'Guest'),
                        'phone' => $c->customer_phone,
                        'message' => mb_substr((string) $c->messages->last()?->message, 0, 140),
                        'since' => $c->created_at?->toIso8601String(),
                    ]),
            ],
            'chat_url' => rtrim((string) config('app.frontend_url'), '/').'/admin/live-chat',
        ]);
    }

    public function orderIndex(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tab' => 'nullable|in:'.implode(',', self::ORDER_TABS),
            'q' => 'nullable|string|max:100',
        ]);
        $query = $this->orders($data['tab'] ?? 'all')->with(['customer', 'items', 'payments']);

        if ($search = trim((string) ($data['q'] ?? ''))) {
            $like = "%{$search}%";
            $query->where(fn ($q) => $q->where('order_number', 'like', $like)
                ->orWhere('shipping_address', 'like', $like)
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)
                    ->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like)));
        }

        $page = $query->latest()->latest('id')->paginate(25);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Order $o) => $this->orderRow($o)),
            'total' => $page->total(),
            'per_page' => $page->perPage(),
            'current_page' => $page->currentPage(),
            'counts' => collect(self::ORDER_TABS)->mapWithKeys(fn ($tab) => [$tab => $this->orders($tab)->count()]),
        ]);
    }

    public function orderShow(Order $order): JsonResponse
    {
        $order->load(['customer', 'items', 'payments', 'statusHistory', 'shipments']);
        $address = $order->shipping_address ?? [];
        $shipment = $order->shipments->sortByDesc('id')->first();

        return response()->json($this->orderRow($order) + [
            'email' => $address['email'] ?? $order->customer?->email,
            'address' => $this->address($order),
            'notes' => $order->notes,
            'subtotal' => (float) $order->subtotal,
            'discount' => (float) $order->discount_amount,
            'shipping_cost' => (float) $order->shipping_cost,
            'shipping_method' => $order->shipping_method,
            'tracking_number' => $shipment?->tracking_number,
            'courier' => $shipment?->shipping_method,
            'items' => $order->items->map(fn ($item) => [
                'name' => $item->product_name,
                'quantity' => (int) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'total' => (float) $item->total_price,
                'options' => $this->options($item->customizations),
                'services' => collect($item->additional_services)->map(fn ($s) => is_array($s) ? ($s['name'] ?? $s['label'] ?? null) : $s)
                    ->filter(fn ($s) => is_string($s) && $s !== '')->values(),
            ]),
            'history' => $order->statusHistory->sortBy('id')->values()->map(fn ($h) => [
                'status' => $h->status,
                'notes' => $h->notes,
                'at' => $h->created_at?->toIso8601String(),
            ]),
            'admin_url' => route('admin.orders.show', $order),
        ]);
    }

    public function orderStatus(Request $request, Order $order, OrderService $orders): JsonResponse
    {
        $data = $request->validate([
            'status' => 'required|in:pending,processing,shipped,delivered,cancelled',
            'payment_status' => 'nullable|in:unpaid,paid,refunded',
            'shipping_method' => 'nullable|string|max:255',
            'tracking_number' => 'nullable|string|max:255',
        ]);
        // Nothing chosen: leave the payment as it is (the gateways also write "failed").
        $data['payment_status'] = $data['payment_status'] ?? $order->payment_status;
        $changed = $data['status'] !== $order->status;

        $orders->saveFromAdmin($order, $data);

        if ($changed) {
            $order->statusHistory()->create(['status' => $data['status'], 'notes' => null, 'customer_notified' => true]);
        }

        return $this->orderShow($order->fresh());
    }

    /**
     * Every order since $from that counts as a sale, with when it last changed. The ERP compares this with what it
     * has: new and changed ones are read with saleShow, and ones that are missing here were cancelled or refunded.
     */
    public function saleIndex(Request $request): JsonResponse
    {
        $data = $request->validate(['from' => 'required|date']);
        $from = \Illuminate\Support\Carbon::parse($data['from'])->setTimezone(config('app.timezone'));

        return response()->json([
            'sales' => Order::where('created_at', '>=', $from)
                ->where('status', '!=', 'cancelled')->where('payment_status', '!=', 'refunded')
                // Paid, or accepted by staff (Cash on Delivery). Abandoned checkouts are neither.
                ->where(fn ($q) => $q->where('payment_status', 'paid')->orWhereIn('status', ['processing', 'shipped', 'delivered', 'completed']))
                ->orderBy('id')->get(['id', 'updated_at'])
                ->map(fn (Order $o) => ['id' => $o->id, 'version' => (string) $o->updated_at?->timestamp]),
        ]);
    }

    public function saleShow(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => 'required|array|max:50', 'ids.*' => 'integer']);

        return response()->json([
            'sales' => Order::with(['customer', 'items', 'payments'])->whereIn('id', $data['ids'])->get()->map(function (Order $order) {
                $address = $order->shipping_address ?? [];
                $paid = $order->payments->where('status', 'completed')->sortByDesc('id')->first();

                return $this->orderRow($order) + [
                    'version' => (string) $order->updated_at?->timestamp,
                    'email' => $address['email'] ?? $order->customer?->email,
                    'address' => $this->address($order),
                    'subtotal' => (float) $order->subtotal,
                    'discount' => (float) $order->discount_amount,
                    'shipping_cost' => (float) $order->shipping_cost,
                    'method' => $order->paymentMethodCode(),
                    'payment_ref' => $paid?->transaction_id ?: $paid?->gateway_payment_id,
                    'paid_at' => $order->payment_status === 'paid' ? ($paid?->updated_at ?? $order->updated_at)?->toIso8601String() : null,
                    'items' => $order->items->map(fn ($item) => [
                        'product_id' => $item->product_id,
                        'name' => $item->product_name,
                        'quantity' => (int) $item->quantity,
                        'total' => (float) $item->total_price,
                        'options' => $this->options($item->customizations),
                    ]),
                ];
            }),
        ]);
    }

    public function quoteIndex(Request $request): JsonResponse
    {
        $data = $request->validate(['tab' => 'nullable|string|max:40', 'q' => 'nullable|string|max:100']);
        $tab = $data['tab'] ?? 'open';
        $query = QuoteRequest::with('items');

        if ($tab === 'open') {
            $query->whereIn('status', self::QUOTES_OPEN);
        } elseif (isset(QuoteRequest::$statuses[$tab])) {
            $query->where('status', $tab);
        }

        if ($search = trim((string) ($data['q'] ?? ''))) {
            $query->where(function ($q) use ($search) {
                foreach (['request_number', 'customer_name', 'company_name', 'email', 'phone'] as $column) {
                    $q->orWhere($column, 'like', "%{$search}%");
                }
            });
        }

        $page = $query->latest()->latest('id')->paginate(25);
        $counts = QuoteRequest::groupBy('status')->selectRaw('status, COUNT(*) as total')->pluck('total', 'status');

        return response()->json([
            'data' => $page->getCollection()->map(fn (QuoteRequest $q) => $this->quoteRow($q)),
            'total' => $page->total(),
            'per_page' => $page->perPage(),
            'current_page' => $page->currentPage(),
            'counts' => ['open' => $counts->only(self::QUOTES_OPEN)->sum(), 'all' => $counts->sum()] + $counts->all(),
            'statuses' => QuoteRequest::$statuses,
        ]);
    }

    public function quoteShow(QuoteRequest $quoteRequest): JsonResponse
    {
        $quoteRequest->load(['items', 'quotations', 'statusLogs.changedBy']);
        $quotation = $quoteRequest->quotations->sortByDesc('id')->first();

        return response()->json($this->quoteRow($quoteRequest) + [
            'email' => $quoteRequest->email,
            'address' => $quoteRequest->address,
            'preferred_contact' => $quoteRequest->preferred_contact,
            'customer_notes' => $quoteRequest->customer_notes,
            'admin_notes' => $quoteRequest->admin_notes,
            'items' => $quoteRequest->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'name' => $item->product_name,
                'sku' => $item->product_sku,
                'image' => $item->product_image ? ProductMediaPath::publicUrl($item->product_image) : null,
                'quantity' => (int) $item->quantity,
                'options' => $this->options($item->variation_attributes),
                'notes' => $item->item_notes,
            ]),
            'quotation' => $quotation ? [
                'number' => $quotation->quote_number,
                'status' => $quotation->status,
                'total' => (float) $quotation->total,
            ] : null,
            'history' => $quoteRequest->statusLogs->sortBy('id')->values()->map(fn ($log) => [
                'status' => QuoteRequest::$statuses[$log->to_status] ?? $log->to_status,
                'notes' => $log->note,
                'by' => $log->changedBy?->name,
                'at' => $log->created_at?->toIso8601String(),
            ]),
            'statuses' => QuoteRequest::$statuses,
            'admin_url' => route('admin.quote-requests.show', $quoteRequest),
        ]);
    }

    public function quoteStatus(Request $request, QuoteRequest $quoteRequest, QuoteRequestService $quotes): JsonResponse
    {
        $data = $request->validate([
            'status' => 'required|in:'.implode(',', array_keys(QuoteRequest::$statuses)),
            'note' => 'nullable|string|max:1000',
            'by' => 'nullable|string|max:120',
        ]);
        $by = 'ERP'.(! empty($data['by']) ? ' ('.$data['by'].')' : '');

        $quotes->updateStatus($quoteRequest, $data['status'], null, trim($by.': '.($data['note'] ?? ''), ': '));

        return $this->quoteShow($quoteRequest->fresh());
    }

    private function orders(string $tab): Builder
    {
        $query = Order::query();

        return match ($tab) {
            'to_make' => $query->where('payment_status', 'paid')->where('status', 'processing'),
            // Cash on Delivery orders are not paid online, so somebody has to confirm them.
            'cod' => $query->where('status', 'pending')->whereHas('payments', fn ($q) => $q->where('payment_method', 'cod')),
            'all' => $query,
            default => $query->where('status', $tab),
        };
    }

    private function address(Order $order): string
    {
        $address = $order->shipping_address ?? [];

        return collect(['line1', 'line2', 'address', 'city', 'district', 'postal_code'])
            ->map(fn ($key) => $address[$key] ?? null)->filter()->implode(', ');
    }

    private function orderRow(Order $order): array
    {
        $address = $order->shipping_address ?? [];
        $name = trim(($address['first_name'] ?? '').' '.($address['last_name'] ?? '')) ?: ($address['name'] ?? '');

        return [
            'id' => $order->id,
            'number' => $order->order_number,
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'payment_method' => $order->paymentMethodLabel(),
            'customer' => $name ?: ($order->customer?->name ?: 'Guest'),
            'phone' => ($address['phone'] ?? null) ?: $order->customer?->phone,
            'city' => ($address['city'] ?? null) ?: $order->shipping_district,
            'total' => (float) $order->total,
            'item_count' => $order->items->count(),
            'first_item' => $order->items->first()?->product_name,
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }

    private function quoteRow(QuoteRequest $quote): array
    {
        return [
            'id' => $quote->id,
            'number' => $quote->request_number,
            'status' => $quote->status,
            'status_label' => $quote->status_label ?? (QuoteRequest::$statuses[$quote->status] ?? $quote->status),
            'customer' => $quote->customer_name,
            'company' => $quote->company_name,
            'phone' => $quote->phone,
            'urgency' => $quote->urgency,
            'deadline' => $quote->deadline ? \Illuminate\Support\Carbon::parse($quote->deadline)->toDateString() : null,
            'item_count' => $quote->items->count(),
            'first_item' => $quote->items->first()?->product_name,
            'created_at' => $quote->created_at?->toIso8601String(),
        ];
    }

    /** What the customer chose or uploaded, as label and value. Uploaded files become full links. */
    private function options(mixed $options): array
    {
        $rows = [];
        foreach (is_array($options) ? $options : [] as $label => $value) {
            if (is_array($value)) {
                $label = $value['name'] ?? $value['label'] ?? $label;
                $value = $value['value'] ?? implode(', ', array_filter($value, 'is_scalar'));
            }
            if (! is_scalar($value) || (string) $value === '') {
                continue;
            }
            $value = (string) $value;
            $rows[] = [
                'label' => (string) $label,
                'value' => str_starts_with($value, '/storage/') ? ProductMediaPath::publicUrl($value) : $value,
            ];
        }

        return $rows;
    }
}
