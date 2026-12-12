<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CustomerAddress;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Models\VendorOrder;
use App\Models\VendorProfile;
use App\Notifications\MarketplaceAlertNotification;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class FullOrderToInvoiceFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlatformSeeder::class);
    }

    public function test_smtp_and_cashfree_credentials_through_order_shipping_and_invoice_generation(): void
    {
        Notification::fake();

        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();

        // 1. Admin configures Cashfree Sandbox + SMTP credentials securely and tests both
        $saveRes = $this->actingAs($admin)->putJson('/api/v1/admin/integration-settings', [
            'cashfree' => [
                'env' => 'sandbox',
                'app_id' => 'CF_SANDBOX_APP_9911',
                'secret_key' => 'cfsk_ma_test_secret_9911',
                'webhook_secret' => 'cf_wh_secret_9911',
                'api_version' => '2025-01-01',
            ],
            'smtp' => [
                'mailer' => 'smtp',
                'host' => 'smtp.riyanshliving.in',
                'port' => 587,
                'username' => 'no-reply@riyanshliving.in',
                'password' => 'SuperSmtpPass!23',
                'encryption' => 'tls',
                'from_address' => 'no-reply@riyanshliving.in',
                'from_name' => 'RIYANSH LIVING',
            ],
        ])->assertOk();

        $this->assertTrue($saveRes->json('integrations.cashfree.has_secret_key'));
        $this->assertTrue($saveRes->json('integrations.smtp.has_password'));
        $this->assertStringNotContainsString('cfsk_ma_test_secret_9911', $saveRes->getContent());
        $this->assertStringNotContainsString('SuperSmtpPass!23', $saveRes->getContent());

        // Test Cashfree live auth endpoint probe + Test SMTP mail dispatch
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders/rl_probe_auth_check' => Http::response(['message' => 'Order not found'], 404),
            'https://sandbox.cashfree.com/pg/orders' => function ($request) {
                $payload = $request->data();

                return Http::response([
                    'cf_order_id' => 88442211,
                    'order_id' => $payload['order_id'],
                    'order_amount' => $payload['order_amount'],
                    'order_currency' => 'INR',
                    'order_status' => 'ACTIVE',
                    'payment_session_id' => 'session_sandbox_full_e2e_token',
                ], 200);
            },
            'https://sandbox.cashfree.com/pg/orders/*' => function ($request) {
                $url = $request->url();
                if (str_ends_with($url, '/payments')) {
                    return Http::response([
                        [
                            'cf_payment_id' => 7766554433,
                            'payment_status' => 'SUCCESS',
                            'payment_amount' => 1900.00,
                        ],
                    ], 200);
                }

                return Http::response([
                    'cf_order_id' => 88442211,
                    'order_currency' => 'INR',
                    'order_amount' => 1900.00,
                    'order_status' => 'PAID',
                ], 200);
            },
        ]);

        $this->actingAs($admin)->postJson('/api/v1/admin/integration-settings/test-cashfree', [])
            ->assertOk()
            ->assertJsonPath('ok', true);

        Mail::fake();
        $this->actingAs($admin)->postJson('/api/v1/admin/integration-settings/test-smtp', [
            'to_email' => 'verify@riyanshliving.in',
            'mailer' => 'log',
            'host' => 'smtp.riyanshliving.in',
            'port' => 587,
        ])->assertOk()->assertJsonPath('ok', true);

        // 2. Create active artisan product + customer shipping address
        $cat = Category::firstOrCreate(
            ['slug' => 'woodcraft-test'],
            ['name' => 'Woodcraft Test', 'is_active' => true]
        );
        $shop = Shop::where('vendor_profile_id', $vendor->id)->firstOrFail();
        $product = Product::create([
            'vendor_profile_id' => $vendor->id,
            'shop_id' => $shop->id,
            'category_id' => $cat->id,
            'name' => 'Sheesham Carved Temple Box',
            'slug' => 'sheesham-carved-temple-box',
            'sku' => 'E2E-SHEESHAM-01',
            'hsn_code' => '4420',
            'regular_price' => 1000.00,
            'prepaid_discount_amount' => 50.00,
            'stock_quantity' => 12,
            'weight_grams' => 800,
            'status' => 'active',
        ]);

        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'recipient_name' => 'Aarav Mehta',
            'phone' => '9876543210',
            'address_line_1' => '21 MG Road',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
            'is_default' => true,
        ]);

        // 3. Customer adds item -> checks shipping quote -> places Cashfree prepaid order (₹2000 - ₹100 fixed discount = ₹1900)
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 2,
        ])->assertOk();

        $this->actingAs($customer)->postJson('/api/v1/customer/shipping-quotes', [
            'address_id' => $address->id,
            'payment_method' => 'cashfree',
        ])->assertOk();

        $checkoutRes = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cashfree',
            'shipping_method' => 'standard',
        ])->assertCreated()
            ->assertJsonPath('cashfree_order.payment_session_id', 'session_sandbox_full_e2e_token')
            ->assertJsonPath('order.payment_method', 'cashfree')
            ->assertJsonPath('order.payment_status', 'pending');

        $orderId = (int) $checkoutRes->json('order.id');
        $cfOrderId = (string) $checkoutRes->json('cashfree_order.order_id');
        $vendorOrderId = (int) $checkoutRes->json('order.vendor_orders.0.id');

        // 4. Customer completes Cashfree verification -> PAID + Invoice Generated + Customer Notification/Email
        $verifyRes = $this->actingAs($customer)->postJson("/api/v1/customer/orders/{$orderId}/verify-payment", [
            'cashfree_order_id' => $cfOrderId,
        ])->assertOk()
            ->assertJsonPath('order.payment_status', 'paid')
            ->assertJsonPath('order.order_status', 'confirmed');

        $invoiceNumber = (string) $verifyRes->json('order.invoices.0.invoice_number');
        $this->assertNotEmpty($invoiceNumber);
        $this->assertDatabaseHas('payment_transactions', [
            'order_id' => $orderId,
            'gateway' => 'cashfree',
            'gateway_order_id' => $cfOrderId,
            'gateway_payment_id' => '7766554433',
            'status' => 'captured',
        ]);
        $this->assertDatabaseHas('invoices', [
            'order_id' => $orderId,
            'invoice_number' => $invoiceNumber,
            'total_amount' => 1900.00,
        ]);

        Notification::assertSentTo($customer, MarketplaceAlertNotification::class);

        // 5. Vendor accepts & packs -> Admin books courier -> Delivered
        $this->actingAs($vendor->user)->patchJson("/api/v1/vendor/orders/{$vendorOrderId}/status", [
            'status' => 'confirmed',
        ])->assertOk();
        $this->actingAs($vendor->user)->patchJson("/api/v1/vendor/orders/{$vendorOrderId}/status", [
            'status' => 'processing',
        ])->assertOk();

        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$vendorOrderId}/book-courier", [
            'courier_partner' => 'shiprocket',
            'force_courier' => true,
        ])->assertOk();

        $vo = VendorOrder::with('shipment')->findOrFail($vendorOrderId);
        $this->assertNotEmpty($vo->shipment->tracking_number);

        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$vendorOrderId}/shipment", [
            'courier_name' => $vo->shipment->courier_name ?: 'Shiprocket',
            'tracking_number' => $vo->shipment->tracking_number,
            'status' => 'delivered',
            'location' => 'Indore Delivery Hub',
        ])->assertOk();

        $this->assertSame('delivered', VendorOrder::findOrFail($vendorOrderId)->status);

        // 6. Customer fetches Invoice API & Order History for Web/App UI
        $this->actingAs($customer)->getJson("/api/v1/customer/orders/{$orderId}/invoice")
            ->assertOk()
            ->assertJsonPath('invoice.invoice_number', $invoiceNumber)
            ->assertJsonPath('invoice.line_items.0.hsn_code', '4420');

        $this->actingAs($customer)->getJson('/api/v1/customer/orders')
            ->assertOk()
            ->assertJsonPath('data.0.invoices.0.invoice_number', $invoiceNumber)
            ->assertJsonPath('data.0.vendor_orders.0.shipment.status', 'delivered');
    }
}
