<?php

namespace Tests\Unit;

use App\Services\CashfreeService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CashfreeServiceTest extends TestCase
{
    public function test_create_order_uses_cashfree_pg_api_headers_and_returns_payment_session_id(): void
    {
        Config::set('services.cashfree.app_id', 'cf_test_app_123');
        Config::set('services.cashfree.secret_key', 'cfsk_test_secret_456');
        Config::set('services.cashfree.env', 'sandbox');
        Config::set('services.cashfree.api_version', '2025-01-01');

        Http::fake([
            'https://sandbox.cashfree.com/pg/orders' => Http::response([
                'cf_order_id' => 2149460581,
                'order_id' => 'RL-ORD-2026-1001',
                'order_currency' => 'INR',
                'order_amount' => 1499.00,
                'order_status' => 'ACTIVE',
                'payment_session_id' => 'session_live_abc123',
            ], 200),
        ]);

        $svc = app(CashfreeService::class);
        $res = $svc->createOrder(
            1499.00,
            'RL-ORD-2026-1001',
            [
                'id' => 'cust_12',
                'name' => 'Aarav Mehta',
                'email' => 'aarav@example.com',
                'phone' => '+91 9876543210',
            ],
            [
                'return_url' => 'https://riyanshliving.in/cart?cf_order_id={order_id}',
                'notify_url' => 'https://riyanshliving.in/api/v1/webhooks/cashfree',
            ]
        );

        $this->assertSame('session_live_abc123', $res['payment_session_id']);
        $this->assertSame('RL-ORD-2026-1001', $res['order_id']);
        $this->assertSame('sandbox', $res['environment']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://sandbox.cashfree.com/pg/orders'
                && $request->hasHeader('x-client-id', 'cf_test_app_123')
                && $request->hasHeader('x-client-secret', 'cfsk_test_secret_456')
                && $request->hasHeader('x-api-version', '2025-01-01')
                && $request['order_amount'] === 1499.0
                && $request['order_currency'] === 'INR'
                && $request['customer_details']['customer_phone'] === '9876543210';
        });
    }

    public function test_verify_order_payment_with_gateway_confirms_paid_order_and_success_payment(): void
    {
        Config::set('services.cashfree.app_id', 'cf_prod_app_1');
        Config::set('services.cashfree.secret_key', 'cfsk_prod_sec_1');
        Config::set('services.cashfree.env', 'production');
        Config::set('services.cashfree.api_version', '2025-01-01');

        Http::fake([
            'https://api.cashfree.com/pg/orders/RL-ORD-99' => Http::response([
                'cf_order_id' => 99887766,
                'order_id' => 'RL-ORD-99',
                'order_currency' => 'INR',
                'order_amount' => 1900.00,
                'order_status' => 'PAID',
            ], 200),
            'https://api.cashfree.com/pg/orders/RL-ORD-99/payments' => Http::response([
                [
                    'cf_payment_id' => 5544332211,
                    'order_id' => 'RL-ORD-99',
                    'payment_status' => 'FAILED',
                    'payment_amount' => 1900.00,
                ],
                [
                    'cf_payment_id' => 5544332299,
                    'order_id' => 'RL-ORD-99',
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 1900.00,
                ],
            ], 200),
        ]);

        $svc = app(CashfreeService::class);
        $check = $svc->verifyOrderPaymentWithGateway('RL-ORD-99', 1900.00);

        $this->assertTrue($check['verified']);
        $this->assertSame('5544332299', $check['cf_payment_id']);
        $this->assertSame('PAID', $check['order_status']);
    }

    public function test_verify_webhook_signature_validates_base64_hmac_sha256_timestamp_plus_raw_body(): void
    {
        Config::set('services.cashfree.secret_key', 'cfsk_webhook_secret_key_01');
        Config::set('services.cashfree.webhook_secret', '');

        $svc = app(CashfreeService::class);
        $timestamp = '1733112000';
        $rawBody = '{"type":"PAYMENT_SUCCESS_WEBHOOK","data":{"order":{"order_id":"RL-ORD-10"},"payment":{"cf_payment_id":"998877","payment_status":"SUCCESS"}}}';
        $validSignature = base64_encode(hash_hmac('sha256', $timestamp . $rawBody, 'cfsk_webhook_secret_key_01', true));

        $this->assertTrue($svc->verifyWebhookSignature($rawBody, $validSignature, $timestamp));
        $this->assertFalse($svc->verifyWebhookSignature($rawBody, $validSignature, '1733112001'));
        $this->assertFalse($svc->verifyWebhookSignature($rawBody, 'invalid_sig', $timestamp));
    }
}
