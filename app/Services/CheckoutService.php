<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Customer;
use App\Models\Address;
use App\Models\User;
use App\Services\ShippingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Exception;

class CheckoutService
{
    /**
     * Process checkout form (merged logic).
     * 
     * @param Request $request
     * @return Order
     * @throws Exception
     */
    public function processCheckout(Request $request): Order
    {
        return DB::transaction(function () use ($request) {
            $user = null;
            $customer = null;

            $items = json_decode($request->input('items'), true);
            if (!is_array($items) || empty($items)) {
                throw new Exception("Invalid items payload");
            }

            // 1. Handle "Register while Checkout"
            if ($request->boolean('register')) {
                $user = User::firstOrCreate(
                    ['email' => $request->input('customer_email')],
                    [
                        'name' => $request->input('customer_name') ?? $request->input('customer_first_name') . ' ' . $request->input('customer_last_name'),
                        'password' => Hash::make($request->input('password')),
                        'role' => 'customer',
                    ]
                );

                // Auto login session (if using Sanctum/web guard, this handles web; for API, might need token)
                Auth::login($user);
            } else {
                // If logged in already, get user
                $user = Auth::guard('sanctum')->user() ?? Auth::user();
            }

            // Name handling (since frontend might send customer_name or first/last names)
            $firstName = $request->input('customer_first_name') ?? explode(' ', $request->input('customer_name'))[0] ?? '';
            $lastName = $request->input('customer_last_name') ?? explode(' ', $request->input('customer_name'), 2)[1] ?? '';
            $fullName = trim($firstName . ' ' . $lastName) ?: $request->input('customer_name');

            // 2. Create or Update Customer Profile
            $customer = Customer::firstOrCreate(
                ['email' => $request->input('customer_email')],
                [
                    'name' => $fullName,
                    'phone' => $request->input('customer_phone') ?? null,
                    'user_id' => $user ? $user->id : null,
                ]
            );

            if ($user && !$customer->user_id) {
                $customer->user_id = $user->id;
                $customer->save();
            }

            // 3. Save Address
            $addressData = [
                'type' => 'shipping',
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $request->input('customer_email'),
                'phone' => $request->input('customer_phone') ?? null,
                'line1' => $request->input('customer_address') ?? $request->input('customer_address_line1') ?? '',
                'line2' => $request->input('customer_address_line2') ?? null,
                'city' => $request->input('customer_city') ?? $request->input('customer_district') ?? '',
                'district' => $request->input('customer_district') ?? null,
                'postal_code' => $request->input('customer_postal_code') ?? null,
                'country' => $request->input('customer_country') ?? 'Sri Lanka',
                'customer_id' => $customer->id,
                'user_id' => $user ? $user->id : null,
            ];
            
            $address = Address::create($addressData);

            // 4. Create Order with 0 totals initially
            $order = Order::create([
                'order_number' => Order::generateOrderNumber(),
                'customer_id' => $customer->id,
                'status' => 'pending',
                'payment_status' => 'unpaid',
                'subtotal' => 0,
                'total' => 0,
                'currency' => 'LKR',
                'notes' => $request->input('notes'),
                'shipping_address' => collect($addressData)->except(['customer_id', 'user_id', 'is_default', 'type'])->toArray(),
            ]);

            $subtotal = 0;

            // 5. Create Order Items (Preserving previous logic)
            foreach ($items as $index => $itemData) {
                $product = Product::findOrFail($itemData['product_id']);
                if ($product->price_on_request) {
                    throw ValidationException::withMessages([
                        'items' => "Request a quote for {$product->name} before ordering.",
                    ]);
                }

                $variationId = $itemData['product_variation_id'] ?? $itemData['variation_id'] ?? null;
                $variation = $variationId
                    ? ProductVariation::query()->where('id', $variationId)->where('product_id', $product->id)->first()
                    : null;
                $qty = max(1, intval($itemData['quantity'] ?? 1));
                $unitPrice = $this->unitPrice($product, $variation, $qty);

                if ($unitPrice <= 0) {
                    $submitted = (float) ($itemData['unit_price'] ?? $itemData['price'] ?? 0);
                    if ($submitted > 0) {
                        $unitPrice = $submitted;
                    }
                }

                $customizationFee = floatval($itemData['customization_fee'] ?? 0);
                $additionalServicesFee = floatval($itemData['additional_services_fee'] ?? 0);
                $perItemServices = 0.0;
                $perOrderServices = 0.0;
                $servicesList = is_array($itemData['additional_services'] ?? null)
                    ? $itemData['additional_services']
                    : [];
                foreach ($servicesList as $svc) {
                    $p = (float) ($svc['price'] ?? 0);
                    if (($svc['pricing_type'] ?? 'per_item') === 'per_order') {
                        $perOrderServices += $p;
                    } else {
                        $perItemServices += $p;
                    }
                }
                if (empty($servicesList)) {
                    $perItemServices = $additionalServicesFee;
                }
                $totalItemPrice = ($unitPrice + $customizationFee + $perItemServices) * $qty + $perOrderServices;
                $subtotal += $totalItemPrice;

                $customizations = is_array($itemData['customizations'] ?? null)
                    ? $itemData['customizations']
                    : [];

                foreach ($request->allFiles() as $fileKey => $uploadedFile) {
                    if (str_starts_with($fileKey, "item_{$index}_file_")) {
                        $fieldLabel = str_replace("item_{$index}_file_", '', $fileKey);
                        $path = $uploadedFile->store('orders', 'public');
                        $customizations[$fieldLabel] = \App\Support\ProductMediaPath::publicUrl('storage/'.ltrim($path, '/'));
                    }
                }

                $lineName = $itemData['product_name'] ?? $product->name;

                $additionalServices = ! empty($servicesList) ? $servicesList : null;
                $additionalServicesFeeTotal = $perItemServices * $qty + $perOrderServices;

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'product_variation_id' => $variationId ?? null,
                    'product_name' => $lineName,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'customization_fee' => $customizationFee,
                    'additional_services_fee' => $additionalServicesFeeTotal,
                    'total_price' => $totalItemPrice,
                    'customizations' => ! empty($customizations) ? $customizations : null,
                    'additional_services' => $additionalServices,
                ]);
            }

            // Resolve shipping cost from district + method
            $shippingCost = 0.0;
            $district = $request->input('customer_district');
            $shippingMethodId = (int) ($request->input('shipping_method_id') ?? 0);

            if ($district && $shippingMethodId) {
                $shippingCost = app(ShippingService::class)
                    ->resolveMethodPrice($shippingMethodId, $district, $subtotal);
            } elseif ($request->input('shipping_cost') !== null) {
                // Fallback: explicit shipping_cost sent from frontend
                $shippingCost = (float) $request->input('shipping_cost');
            }

            $discount = (float) ($request->input('discount_amount') ?? 0);
            $total = $subtotal + $shippingCost - $discount;

            $shippingMethodName = null;
            if ($shippingMethodId) {
                $shippingMethodName = \App\Models\ShippingMethod::find($shippingMethodId)?->name;
            }

            $order->update([
                'subtotal' => $subtotal,
                'shipping_cost' => $shippingCost,
                'shipping_method' => $shippingMethodName ?? $request->input('shipping_method'),
                'shipping_district' => $district,
                'discount_amount' => $discount,
                'total' => $total,
            ]);

            // 6. Update Customer Stats
            $customer->increment('total_orders');
            $customer->total_spent += $total;
            $customer->save();

            // 8. Record the chosen payment method immediately so admin can see COD / OnePay / Payzy / PayHere.
            $paymentMethodCode = strtolower((string) $request->input('payment_method', 'cod'));
            $paymentMethod = \App\Models\PaymentMethod::where('code', $paymentMethodCode)->first();
            $paymentLabels = [
                'cod' => 'Cash on Delivery',
                'onepay' => 'OnePay',
                'payzy' => 'Payzy',
                'payhere' => 'PayHere',
            ];

            \App\Models\Payment::updateOrCreate(
                [
                    'order_id' => $order->id,
                    'payment_method' => $paymentMethodCode,
                ],
                [
                    'payment_method_id' => $paymentMethod?->id,
                    'amount' => $total,
                    'currency' => 'LKR',
                    'status' => 'pending',
                    'payment_details' => $paymentLabels[$paymentMethodCode] ?? strtoupper($paymentMethodCode),
                ]
            );

            // 7. Initial Status History
            $order->statusHistory()->create([
                'status' => 'pending',
                'notes' => 'Order placed via ' . strtoupper($paymentMethodCode) . '.',
                'customer_notified' => false,
            ]);

            return $order;
        });
    }

    /**
     * The price of one item, the same as the product page shows: the sale price, or for a quantity in volume pricing
     * the price of that tier (the tier with the highest minimum the quantity reaches). A variation with its own tiers
     * uses those, else the tiers of the product.
     */
    public function unitPrice(Product $product, ?ProductVariation $variation, int $qty): float
    {
        if ($variation) {
            $sale = (float) $variation->sale_price;
            $base = $sale > 0 ? $sale : (float) $variation->price;
        } else {
            $base = (float) $product->price;
            $compare = (float) $product->compare_price; // the sale price, shown when lower
            if ($compare > 0 && $compare < $base) {
                $base = $compare;
            }
        }

        $tiers = $variation ? $variation->priceTiers()->get() : collect();
        if ($tiers->isEmpty()) {
            $tiers = $product->priceTiers()->whereNull('product_variation_id')->get();
        }
        $tier = $tiers->filter(fn ($t) => $qty >= (int) $t->min_qty && (float) $t->unit_price > 0)
            ->sortByDesc('min_qty')->first();

        return $tier ? (float) $tier->unit_price : $base;
    }
}
