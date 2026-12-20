<?php

namespace App\Services;

use App\Models\Order;
use Exception;

class OrderService
{
    protected EmailService $emailService;
    protected SMSService $smsService;

    public function __construct(EmailService $emailService, SMSService $smsService)
    {
        $this->emailService = $emailService;
        $this->smsService = $smsService;
    }

    public function updateStatus(Order $order, string $newStatus, ?string $notes = null): Order
    {
        if ($order->status === $newStatus) {
            return $order;
        }

        $order->status = $newStatus;
        $order->save();

        $order->statusHistory()->create([
            'status' => $newStatus,
            'notes' => $notes,
            'customer_notified' => true,
        ]);

        $this->emailService->sendOrderEmail($order, $newStatus);
        
        app(\App\Services\WhatsAppService::class)->sendOrderStatusUpdate($order, $newStatus);

        if ($newStatus === 'shipped') {
            $this->smsService->sendOrderSms($order, 'shipped');
        } elseif ($newStatus === 'completed') {
            $this->smsService->sendOrderSms($order, 'completed');
        }

        return $order;
    }

    /**
     * Save the status and payment chosen by staff, here or in the ERP. The customer is told on WhatsApp.
     *
     * @param  array{status: string, payment_status: string, shipping_method?: ?string, tracking_number?: ?string}  $data
     */
    public function saveFromAdmin(Order $order, array $data): void
    {
        $oldStatus = $order->status;
        $oldPaymentStatus = $order->payment_status;

        $statusChangedToShipped = ($data['status'] === 'shipped' && $oldStatus !== 'shipped');
        $statusChanged = ($data['status'] !== $oldStatus);
        $paymentStatusChanged = ($data['payment_status'] !== $oldPaymentStatus);

        $order->update([
            'status' => $data['status'],
            'payment_status' => $data['payment_status']
        ]);

        if ($data['status'] === 'shipped') {
            $order->shipments()->updateOrCreate(
                ['order_id' => $order->id],
                [
                    'shipping_method' => $data['shipping_method'] ?? 'Courier',
                    'tracking_number' => $data['tracking_number'] ?? null,
                    'shipped_at' => now(),
                ]
            );

            if ($statusChangedToShipped) {
                try {
                    app(\App\Services\WhatsAppService::class)->sendOrderShipped($order);
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error("WhatsApp shipment notification failed: " . $e->getMessage());
                }
            }
        } elseif ($statusChanged) {
            try {
                app(\App\Services\WhatsAppService::class)->sendOrderStatusUpdate($order, $data['status']);
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error("WhatsApp status notification failed: " . $e->getMessage());
            }
        }

        if ($paymentStatusChanged) {
            try {
                app(\App\Services\WhatsAppService::class)->sendPaymentStatusUpdate($order, $data['payment_status']);
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error("WhatsApp payment status notification failed: " . $e->getMessage());
            }
        }
    }

    public function addShipment(Order $order, array $data): Order
    {
        $order->shipments()->create([
            'shipping_method' => $data['shipping_method'] ?? null,
            'tracking_number' => $data['tracking_number'] ?? null,
            'shipping_notes' => $data['shipping_notes'] ?? null,
            'shipped_at' => now(),
        ]);

        return $this->updateStatus($order, 'shipped', "Order shipped via " . ($data['shipping_method'] ?? 'courier'));
    }
}
