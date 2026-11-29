<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\OrderService;
use App\Services\RazorpayService;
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
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }
}
