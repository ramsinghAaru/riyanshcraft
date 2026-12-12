<?php

namespace App\Services;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class CashfreeService
{
    protected function safeSetting(string $key, string $default = ''): string
    {
        try {
            if (! Schema::hasTable('platform_settings')) {
                return $default;
            }

            return trim((string) PlatformSetting::getValue($key, $default));
        } catch (Throwable) {
            return $default;
        }
    }

    protected function safeEncryptedSetting(string $key): string
    {
        $enc = $this->safeSetting($key, '');
        if ($enc === '') {
            return '';
        }

        try {
            return trim(Crypt::decryptString($enc));
        } catch (Throwable) {
            return '';
        }
    }

    public function appId(): string
    {
        return $this->safeSetting('cashfree_app_id', '')
            ?: trim((string) config('services.cashfree.app_id', ''));
    }

    public function secretKey(): string
    {
        return $this->safeEncryptedSetting('cashfree_secret_key_enc')
            ?: trim((string) config('services.cashfree.secret_key', ''));
    }

    public function webhookSecret(): string
    {
        $configured = $this->safeEncryptedSetting('cashfree_webhook_secret_enc')
            ?: trim((string) config('services.cashfree.webhook_secret', ''));

        return $configured !== '' ? $configured : $this->secretKey();
    }

    public function environment(): string
    {
        $raw = $this->safeSetting('cashfree_env', '') ?: (string) config('services.cashfree.env', 'sandbox');
        $env = strtolower(trim($raw));

        return $env === 'production' ? 'production' : 'sandbox';
    }

    public function apiVersion(): string
    {
        return $this->safeSetting('cashfree_api_version', '')
            ?: (trim((string) config('services.cashfree.api_version', '2025-01-01')) ?: '2025-01-01');
    }

    public function baseUrl(): string
    {
        return $this->environment() === 'production'
            ? 'https://api.cashfree.com/pg'
            : 'https://sandbox.cashfree.com/pg';
    }

    public function isLiveConfigured(): bool
    {
        return $this->appId() !== '' && $this->secretKey() !== '';
    }

    protected function authHeaders(): array
    {
        return [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'x-api-version' => $this->apiVersion(),
            'x-client-id' => $this->appId(),
            'x-client-secret' => $this->secretKey(),
        ];
    }

    protected function httpClient(int $timeout = 20): \Illuminate\Http\Client\PendingRequest
    {
        $client = Http::withHeaders($this->authHeaders())->timeout($timeout);

        $caCandidates = array_filter([
            (string) ini_get('curl.cainfo'),
            (string) ini_get('openssl.cafile'),
            'C:\\xampp\\php\\extras\\ssl\\cacert.pem',
        ]);
        foreach ($caCandidates as $ca) {
            if ($ca !== '' && is_file($ca)) {
                $client = $client->withOptions(['verify' => $ca]);
                break;
            }
        }

        return $client;
    }

    protected function sanitizeMetaUrl(?string $raw): ?string
    {
        $url = trim((string) $raw);
        if ($url === '') {
            return null;
        }

        if ($this->environment() === 'production') {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            if ($host === '' || in_array($host, ['localhost', '127.0.0.1'], true)) {
                return null;
            }
            if (stripos($url, 'http://') === 0) {
                $url = 'https://' . substr($url, 7);
            }
        }

        return $url;
    }

    /**
     * Create a Cashfree Payment Gateway order via POST /pg/orders
     * (or deterministic test session when running locally without keys).
     */
    public function createOrder(
        float $amountInInr,
        string $merchantOrderId,
        array $customer = [],
        array $meta = [],
        array $tags = []
    ): array {
        $amount = round($amountInInr, 2);
        if ($amount <= 0) {
            throw new RuntimeException('Payment amount must be greater than zero.');
        }

        $safeOrderId = substr(preg_replace('/[^A-Za-z0-9_-]/', '-', $merchantOrderId) ?: ('RL-' . Str::random(12)), 0, 50);

        if (! $this->isLiveConfigured()) {
            if (app()->environment('local', 'testing')) {
                return [
                    'cf_order_id' => 'cf_test_' . Str::random(12),
                    'order_id' => $safeOrderId,
                    'entity' => 'order',
                    'order_amount' => $amount,
                    'order_currency' => 'INR',
                    'order_status' => 'ACTIVE',
                    'payment_session_id' => 'session_test_' . Str::random(24),
                    'environment' => $this->environment(),
                    'mode' => 'test_keys_unset',
                ];
            }

            throw new RuntimeException('Cashfree Payment Gateway credentials are not configured on the server.');
        }

        $digits = preg_replace('/\D+/', '', (string) ($customer['phone'] ?? ''));
        $phone = strlen($digits) >= 10 ? substr($digits, -10) : '9999999999';
        $customerId = substr(preg_replace('/[^A-Za-z0-9_-]/', '_', (string) ($customer['id'] ?? 'cust_1')) ?: 'cust_1', 0, 48);

        $payload = [
            'order_id' => $safeOrderId,
            'order_amount' => $amount,
            'order_currency' => 'INR',
            'customer_details' => [
                'customer_id' => $customerId,
                'customer_name' => mb_substr(trim((string) ($customer['name'] ?? 'Riyansh Living Customer')) ?: 'Customer', 0, 100),
                'customer_email' => trim((string) ($customer['email'] ?? 'customer@riyanshliving.in')) ?: 'customer@riyanshliving.in',
                'customer_phone' => $phone,
            ],
        ];

        $orderMeta = array_filter([
            'return_url' => $this->sanitizeMetaUrl($meta['return_url'] ?? null),
            'notify_url' => $this->sanitizeMetaUrl($meta['notify_url'] ?? null),
        ], fn ($v) => is_string($v) && trim($v) !== '');

        if (! empty($orderMeta)) {
            $payload['order_meta'] = $orderMeta;
        }

        if (! empty($tags)) {
            $cleanTags = [];
            foreach (array_slice($tags, 0, 10) as $k => $v) {
                $cleanTags[(string) $k] = mb_substr((string) $v, 0, 250);
            }
            $payload['order_tags'] = $cleanTags;
        }

        $response = $this->httpClient(20)
            ->post($this->baseUrl() . '/orders', $payload);

        if (! $response->successful()) {
            $apiMsg = trim((string) ($response->json('message') ?? ''));
            Log::error('Cashfree order creation failed.', [
                'status' => $response->status(),
                'order_id' => $safeOrderId,
                'environment' => $this->environment(),
                'response' => $response->body(),
            ]);

            throw new RuntimeException(
                $apiMsg !== ''
                    ? "Cashfree PG error: {$apiMsg}"
                    : 'Unable to initialize Cashfree online payment right now. Please try again.'
            );
        }

        $data = $response->json() ?: [];
        if (empty($data['payment_session_id']) || empty($data['order_id'])) {
            throw new RuntimeException('Invalid payment session returned by Cashfree.');
        }

        $data['environment'] = $this->environment();
        $data['mode'] = $this->environment();

        return $data;
    }

    /**
     * Query Cashfree Get Order API (GET /pg/orders/{order_id}).
     */
    public function fetchOrder(string $cashfreeOrderId): array
    {
        $response = $this->httpClient(15)
            ->get($this->baseUrl() . '/orders/' . urlencode($cashfreeOrderId));

        if (! $response->successful()) {
            Log::warning('Cashfree Get Order lookup failed.', [
                'order_id' => $cashfreeOrderId,
                'status' => $response->status(),
            ]);

            return [];
        }

        return $response->json() ?: [];
    }

    /**
     * Query Cashfree Get Payments for an Order API (GET /pg/orders/{order_id}/payments).
     */
    public function fetchOrderPayments(string $cashfreeOrderId): array
    {
        $response = $this->httpClient(15)
            ->get($this->baseUrl() . '/orders/' . urlencode($cashfreeOrderId) . '/payments');

        if (! $response->successful()) {
            Log::warning('Cashfree Get Order Payments lookup failed.', [
                'order_id' => $cashfreeOrderId,
                'status' => $response->status(),
            ]);

            return [];
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    /**
     * Verify payment completion and amount directly with Cashfree servers.
     *
     * @return array{verified: bool, cf_payment_id: ?string, cf_order_id: ?string, payment_amount: ?float, order_status: ?string}
     */
    public function verifyOrderPaymentWithGateway(
        string $cashfreeOrderId,
        float $expectedAmountInr,
        ?string $preferredPaymentId = null
    ): array {
        if ($expectedAmountInr <= 0) {
            return [
                'verified' => true,
                'cf_payment_id' => $preferredPaymentId,
                'cf_order_id' => $cashfreeOrderId,
                'payment_amount' => 0.0,
                'order_status' => 'PAID',
            ];
        }

        if (! $this->isLiveConfigured()) {
            return [
                'verified' => false,
                'cf_payment_id' => null,
                'cf_order_id' => null,
                'payment_amount' => null,
                'order_status' => 'UNCONFIGURED',
            ];
        }

        $order = $this->fetchOrder($cashfreeOrderId);
        $orderStatus = strtoupper((string) ($order['order_status'] ?? ''));
        $orderAmount = (float) ($order['order_amount'] ?? 0);
        $orderCurrency = strtoupper((string) ($order['order_currency'] ?? 'INR'));

        if ($orderStatus !== 'PAID' || $orderCurrency !== 'INR' || ($orderAmount + 0.01) < $expectedAmountInr) {
            return [
                'verified' => false,
                'cf_payment_id' => null,
                'cf_order_id' => isset($order['cf_order_id']) ? (string) $order['cf_order_id'] : null,
                'payment_amount' => $orderAmount,
                'order_status' => $orderStatus ?: 'UNKNOWN',
            ];
        }

        $payments = $this->fetchOrderPayments($cashfreeOrderId);
        $matched = null;
        foreach ($payments as $p) {
            if (! is_array($p)) {
                continue;
            }
            $pStatus = strtoupper((string) ($p['payment_status'] ?? ''));
            $pAmount = (float) ($p['payment_amount'] ?? 0);
            $pId = (string) ($p['cf_payment_id'] ?? '');
            if ($pStatus !== 'SUCCESS' || ($pAmount + 0.01) < $expectedAmountInr || $pId === '') {
                continue;
            }
            if ($preferredPaymentId && $preferredPaymentId !== '' && hash_equals($preferredPaymentId, $pId)) {
                $matched = $p;
                break;
            }
            if ($matched === null) {
                $matched = $p;
            }
        }

        if (! $matched) {
            return [
                'verified' => false,
                'cf_payment_id' => null,
                'cf_order_id' => isset($order['cf_order_id']) ? (string) $order['cf_order_id'] : null,
                'payment_amount' => $orderAmount,
                'order_status' => $orderStatus,
            ];
        }

        return [
            'verified' => true,
            'cf_payment_id' => (string) $matched['cf_payment_id'],
            'cf_order_id' => isset($order['cf_order_id']) ? (string) $order['cf_order_id'] : $cashfreeOrderId,
            'payment_amount' => (float) ($matched['payment_amount'] ?? $orderAmount),
            'order_status' => $orderStatus,
        ];
    }

    /**
     * Deterministic HMAC verification token used only in local/testing environments
     * when live Cashfree API keys are not set.
     */
    public function generateTestSignature(string $orderId, string $paymentId): string
    {
        if (! app()->environment('local', 'testing') && $this->secretKey() === '') {
            throw new RuntimeException('Cashfree secret key is not configured.');
        }

        $secret = $this->secretKey() !== '' ? $this->secretKey() : 'riyansh_cashfree_local_test_secret';

        return hash_hmac('sha256', $orderId . '|' . $paymentId, $secret);
    }

    public function verifyTestSignature(string $orderId, string $paymentId, string $signature): bool
    {
        if (! app()->environment('local', 'testing') || $signature === '') {
            return false;
        }

        return hash_equals($this->generateTestSignature($orderId, $paymentId), $signature);
    }

    /**
     * Verify Cashfree Webhook signature:
     * base64(HMAC-SHA256(timestamp + rawBody, secretKey)) against x-webhook-signature.
     */
    public function verifyWebhookSignature(string $rawPayload, string $signature, string $timestamp): bool
    {
        $signature = trim($signature);
        $timestamp = trim($timestamp);
        if ($signature === '' || $timestamp === '') {
            return false;
        }

        $secret = $this->webhookSecret();
        if ($secret === '') {
            if (app()->environment('local', 'testing')) {
                $secret = 'riyansh_cashfree_local_webhook_secret';
            } else {
                return false;
            }
        }

        $expected = base64_encode(hash_hmac('sha256', $timestamp . $rawPayload, $secret, true));

        return hash_equals($expected, $signature);
    }
}
