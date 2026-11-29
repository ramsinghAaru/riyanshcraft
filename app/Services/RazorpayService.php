<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class RazorpayService
{
    public function keyId(): string
    {
        return (string) config('services.razorpay.key_id', '');
    }

    public function keySecret(): string
    {
        return (string) config('services.razorpay.key_secret', '');
    }

    public function webhookSecret(): string
    {
        return (string) config('services.razorpay.webhook_secret', '');
    }

    public function isLiveConfigured(): bool
    {
        return $this->keyId() !== '' && $this->keySecret() !== '';
    }

    /**
     * Create a Razorpay order via API (or deterministic test order when testing without live credentials).
     */
    public function createOrder(float $amountInInr, string $receipt, array $notes = []): array
    {
        $amountPaise = (int) round($amountInInr * 100);
        if ($amountPaise <= 0) {
            throw new RuntimeException('Payment amount must be greater than zero.');
        }

        if (! $this->isLiveConfigured()) {
            if (app()->environment('local', 'testing')) {
                return [
                    'id' => 'order_test_' . Str::random(14),
                    'entity' => 'order',
                    'amount' => $amountPaise,
                    'amount_paid' => 0,
                    'amount_due' => $amountPaise,
                    'currency' => 'INR',
                    'receipt' => $receipt,
                    'status' => 'created',
                    'notes' => $notes,
                    'mode' => 'test_keys_unset',
                ];
            }

            throw new RuntimeException('Razorpay API credentials are not configured on the server.');
        }

        $response = Http::withBasicAuth($this->keyId(), $this->keySecret())
            ->timeout(15)
            ->post('https://api.razorpay.com/v1/orders', [
                'amount' => $amountPaise,
                'currency' => 'INR',
                'receipt' => substr($receipt, 0, 40),
                'notes' => $notes,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Unable to create Razorpay order: ' . $response->body());
        }

        return $response->json();
    }

    /**
     * Verify Razorpay Checkout signature using HMAC SHA-256.
     */
    public function verifyPaymentSignature(string $orderId, string $paymentId, string $signature): bool
    {
        $secret = $this->keySecret();
        if ($secret === '') {
            if (app()->environment('local', 'testing')) {
                $secret = 'riyansh_local_test_secret';
            } else {
                return false;
            }
        }

        $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $secret);

        return hash_equals($expected, $signature);
    }

    /**
     * Generate signature (useful for automated tests and local verification).
     */
    public function generatePaymentSignature(string $orderId, string $paymentId): string
    {
        $secret = $this->keySecret() !== '' ? $this->keySecret() : 'riyansh_local_test_secret';

        return hash_hmac('sha256', $orderId . '|' . $paymentId, $secret);
    }

    /**
     * Verify Razorpay Webhook X-Razorpay-Signature header.
     */
    public function verifyWebhookSignature(string $rawPayload, string $signature): bool
    {
        $secret = $this->webhookSecret();
        if ($secret === '') {
            if (app()->environment('local', 'testing')) {
                $secret = 'riyansh_local_webhook_secret';
            } else {
                return false;
            }
        }

        $expected = hash_hmac('sha256', $rawPayload, $secret);

        return hash_equals($expected, $signature);
    }
}
