<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\PlatformSetting;
use App\Models\VendorOrder;
use App\Services\OrderService;
use App\Services\RazorpayService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class WebhookController extends Controller
{
    public function __construct(
        protected RazorpayService $razorpay,
        protected OrderService $orderService
    ) {}

    public function razorpay(Request $request): JsonResponse
    {
        $signature = (string) $request->header('X-Razorpay-Signature', '');
        $rawBody = $request->getContent();

        if (! $this->razorpay->verifyWebhookSignature($rawBody, $signature)) {
            return response()->json(['message' => 'Invalid Razorpay webhook signature.'], 400);
        }

        try {
            $payload = json_decode($rawBody, true) ?: [];
            $event = (string) ($payload['event'] ?? '');
            $entity = $payload['payload']['payment']['entity'] ?? [];

            if ($event === 'payment.captured' && ! empty($entity['order_id']) && ! empty($entity['id'])) {
                return response()->json(['status' => 'captured', 'order_id' => $entity['order_id']]);
            }

            return response()->json(['status' => 'ignored', 'event' => $event]);
        } catch (Throwable $e) {
            return response()->json(['message' => 'Webhook processing error.'], 400);
        }
    }

    public function courier(Request $request): JsonResponse
    {
        $fallbackSecret = app()->environment('local', 'testing') ? 'rl-courier-webhook-secret' : '';
        $configuredSecret = (string) PlatformSetting::getValue(
            'courier_webhook_secret',
            config('marketplace.courier_webhook_secret', $fallbackSecret)
        );
        $incomingSecret = (string) $request->header('X-Courier-Webhook-Secret', '');
        if ($configuredSecret === '' || ! hash_equals($configuredSecret, $incomingSecret)) {
            return response()->json(['message' => 'Unauthorized courier webhook signature.'], 401);
        }

        $validated = $request->validate([
            'tracking_number' => ['nullable', 'string', 'max:120'],
            'sub_order_number' => ['nullable', 'string', 'max:120'],
            'status' => ['required', 'in:picked_up,in_transit,out_for_delivery,delivered,rto,returned'],
            'location' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:500'],
            'reverse_shipping' => ['nullable', 'numeric', 'min:0'],
        ]);

        if (empty($validated['tracking_number']) && empty($validated['sub_order_number'])) {
            return response()->json(['message' => 'tracking_number or sub_order_number is required.'], 422);
        }

        $vo = VendorOrder::with('shipment')
            ->when(! empty($validated['sub_order_number']), fn ($q) => $q->where('sub_order_number', trim($validated['sub_order_number'])))
            ->when(empty($validated['sub_order_number']) && ! empty($validated['tracking_number']), function ($q) use ($validated) {
                $q->whereHas('shipment', fn ($sq) => $sq->where('tracking_number', trim($validated['tracking_number'])));
            })
            ->first();

        if (! $vo) {
            return response()->json(['message' => 'Matching vendor order or tracking AWB not found.'], 404);
        }

        $status = $validated['status'];
        if (in_array($status, ['rto', 'returned'], true)) {
            $updated = $this->orderService->processShippedReturnDeduction(
                $vo,
                isset($validated['reverse_shipping']) ? (float) $validated['reverse_shipping'] : null,
                $validated['notes'] ?? "Courier Webhook reported {$status}",
                [
                    'status' => $status,
                    'return_type' => $status === 'rto' ? 'rto' : 'customer_return',
                    'return_awb' => $validated['tracking_number'] ?? $vo->shipment?->tracking_number,
                    'return_courier_name' => $vo->shipment?->courier_name,
                ]
            );
            ActivityLog::record(null, 'webhook.courier_' . $status, $updated, "Courier webhook marked {$updated->sub_order_number} as {$status}");

            return response()->json([
                'message' => "Courier webhook synced {$status}.",
                'vendor_order' => $updated,
            ]);
        }

        $now = Carbon::now('Asia/Kolkata');
        if ($vo->shipment) {
            $timeline = is_array($vo->shipment->shipping_timeline) ? $vo->shipment->shipping_timeline : [];
            $timeline[] = [
                'status' => $status,
                'label' => strtoupper(str_replace('_', ' ', $status)),
                'location' => $validated['location'] ?? $vo->shipment->location,
                'timestamp' => $now->toIso8601String(),
            ];
            $vo->shipment->update([
                'status' => $status,
                'location' => $validated['location'] ?? $vo->shipment->location,
                'notes' => $validated['notes'] ?? $vo->shipment->notes,
                'shipping_timeline' => $timeline,
            ]);
        }

        $voUpdates = [];
        if ($status === 'delivered') {
            $voUpdates['status'] = 'delivered';
            $voUpdates['delivered_at'] = $vo->delivered_at ?? $now;
        } elseif (in_array($status, ['picked_up', 'in_transit', 'out_for_delivery'], true)) {
            $voUpdates['status'] = 'shipped';
            $voUpdates['shipped_at'] = $vo->shipped_at ?? $now;
        }
        if (! empty($voUpdates)) {
            $vo->update($voUpdates);
        }

        ActivityLog::record(null, 'webhook.courier_' . $status, $vo, "Courier webhook updated {$vo->sub_order_number} shipment to {$status}");

        return response()->json([
            'message' => "Courier tracking updated to {$status}.",
            'vendor_order' => $vo->fresh('shipment'),
        ]);
    }
}
