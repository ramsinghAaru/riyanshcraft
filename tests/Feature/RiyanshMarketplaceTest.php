<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\CrmLead;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\Shop;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\VendorOrder;
use App\Models\VendorProfile;
use App\Notifications\MarketplaceAlertNotification;
use App\Services\CashfreeService;
use Carbon\Carbon;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RiyanshMarketplaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Config::set('services.cashfree.app_id', '');
        Config::set('services.cashfree.secret_key', '');
        Config::set('services.cashfree.webhook_secret', '');
        $this->seed(PlatformSeeder::class);
    }

    private function issueSignupOtpFor(string $email, string $purpose = 'customer_signup', ?string $phone = null): string
    {
        return (string) $this->postJson('/api/v1/auth/signup/send-otp', [
            'email' => $email,
            'phone' => $phone,
            'purpose' => $purpose,
        ])->assertOk()->json('dev_otp');
    }

    private function createActiveProductForVendor(
        VendorProfile $vendor,
        ?Category $category = null,
        string $sku = 'TST-001',
        string $name = 'Handwoven 4mm Macrame Organizer'
    ): Product {
        $cat = $category ?? Category::firstOrFail();

        return Product::create([
            'vendor_profile_id' => $vendor->id,
            'shop_id' => $vendor->shop->id,
            'category_id' => $cat->id,
            'name' => $name,
            'brand_name' => 'RIYANSH LIVING',
            'sku' => $sku,
            'slug' => strtolower(str_replace(' ', '-', $name)) . '-' . strtolower($sku),
            'short_description' => 'Handcrafted 4mm cotton macrame decor',
            'description' => 'Handmade by RIYANSH LIVING studio artisan.',
            'regular_price' => 1499,
            'sale_price' => 1199,
            'stock_quantity' => 25,
            'weight_grams' => 350,
            'status' => 'active',
        ]);
    }

    public function test_admin_details_and_timezone_are_configured_accurately(): void
    {
        $this->assertSame('Asia/Kolkata', config('app.timezone'));
        $this->assertSame('RIYANSH TECH SOLUTIONS', PlatformSetting::getValue('owner_company'));
        $this->assertSame('Riyansh Craft Studio', PlatformSetting::getValue('admin_shop_name'));
        $this->assertSame('Praveen Singh', PlatformSetting::getValue('admin_name'));
        $this->assertSame('14 Ahirkhedi, Hawabangla, Indore', PlatformSetting::getValue('admin_address'));
        $this->assertSame('9203861341', PlatformSetting::getValue('admin_phone'));

        $this->assertSame(1, Shop::count());
        $shop = Shop::firstOrFail();
        $this->assertSame('Riyansh Craft Studio', $shop->name);
        $this->assertSame('RIYANSH TECH SOLUTIONS', $shop->vendorProfile->business_name);

        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $this->assertSame('Praveen Singh', $admin->name);
        $this->assertSame('9203861341', $admin->phone);
        $this->assertTrue($admin->hasRole('super_admin'));
    }

    public function test_multiple_vendors_can_register_and_are_isolated(): void
    {
        $res1 = $this->postJson('/api/v1/auth/register/vendor', [
            'full_name' => 'Karan Verma',
            'business_name' => 'Malwa Woodworks',
            'email' => 'karan@malwawood.in',
            'email_otp' => $this->issueSignupOtpFor('karan@malwawood.in', 'vendor_signup'),
            'mobile_number' => '9111222333',
            'date_of_birth' => '1994-03-10',
            'accept_terms' => true,
            'password' => 'Secret@123',
            'password_confirmation' => 'Secret@123',
            'business_address' => '12 Rajwada Road',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452002',
            'business_type' => 'Proprietorship',
        ]);
        $res1->assertCreated();
        $this->assertNull($res1->json('verification_hint'));
        $this->assertTrue((bool) $res1->json('user.vendor_profile.email_verified'));

        $res2 = $this->postJson('/api/v1/auth/register/vendor', [
            'full_name' => 'Neha Joshi',
            'business_name' => 'Vindhya Macrame Art',
            'email' => 'neha@vindhya.in',
            'email_otp' => $this->issueSignupOtpFor('neha@vindhya.in', 'vendor_signup'),
            'mobile_number' => '9111222444',
            'date_of_birth' => '1995-07-22',
            'accept_terms' => true,
            'password' => 'Secret@123',
            'password_confirmation' => 'Secret@123',
            'business_address' => '45 Palasia',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
            'business_type' => 'Individual Artisan',
        ]);
        $res2->assertCreated();

        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $v1 = VendorProfile::where('email', 'karan@malwawood.in')->firstOrFail();
        $v2 = VendorProfile::where('email', 'neha@vindhya.in')->firstOrFail();

        $this->actingAs($admin)->postJson("/api/v1/admin/vendors/{$v1->id}/approve")->assertOk();
        $this->actingAs($admin)->postJson("/api/v1/admin/vendors/{$v2->id}/approve")->assertOk();

        $cat = Category::firstOrFail();
        $v1User = $v1->user->fresh();
        $v2User = $v2->user->fresh();

        $prodRes = $this->actingAs($v1User)->postJson('/api/v1/vendor/products', [
            'category_id' => $cat->id,
            'name' => 'Malwa Teak Lamp',
            'sku' => 'MW-001',
            'regular_price' => 1200,
            'stock_quantity' => 5,
        ])->assertCreated();

        $productId = $prodRes->json('product.id');

        // Vendor 2 must NOT be able to edit or delete Vendor 1's product
        $this->actingAs($v2User)->postJson("/api/v1/vendor/products/{$productId}", [
            'name' => 'Hijacked Name',
        ])->assertNotFound();

        $this->actingAs($v2User)->deleteJson("/api/v1/vendor/products/{$productId}")->assertNotFound();
    }

    public function test_subscription_removed_approved_vendor_activates_with_platform_charge_only(): void
    {
        $this->assertFalse(Schema::hasTable('subscription_plans'));
        $this->assertFalse(Schema::hasTable('vendor_subscriptions'));
        $this->assertFalse(Schema::hasTable('subscription_payments'));
        $this->assertFalse(Schema::hasTable('subscription_reminders'));

        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $vUser = $vendor->user;

        // Subscription endpoints are removed
        $this->getJson('/api/v1/subscription-plans')->assertNotFound();
        $this->actingAs($vUser)->getJson('/api/v1/vendor/subscription/plans')->assertNotFound();
        $this->actingAs($admin)->getJson('/api/v1/admin/plans')->assertNotFound();

        // Newly approved vendor shop goes active automatically without any subscription
        $vendor->shop->update(['status' => 'inactive']);
        $vendor->update(['approval_status' => 'pending']);

        $this->actingAs($admin)->postJson("/api/v1/admin/vendors/{$vendor->id}/approve")
            ->assertOk();
        $this->assertSame('active', $vendor->shop->fresh()->status);

        // Vendor can add products with unlimited capacity and no subscription plan required
        $cat = Category::firstOrFail();
        for ($i = 1; $i <= 3; $i++) {
            $this->actingAs($vUser)->postJson('/api/v1/vendor/products', [
                'category_id' => $cat->id,
                'name' => "No Sub Item {$i}",
                'sku' => "PLAT-ONLY-{$i}",
                'regular_price' => 500 + ($i * 50),
                'stock_quantity' => 5,
            ])->assertCreated();
        }
    }

    public function test_admin_can_suspend_vendor_shop_with_audit_log(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $shop = Shop::where('slug', 'riyansh-craft-studio')->firstOrFail();

        $this->actingAs($admin)->postJson("/api/v1/admin/shops/{$shop->id}/suspend", [
            'reason' => 'Quality audit hold',
        ])->assertOk();

        $this->assertSame('suspended', $shop->fresh()->status);
        $this->getJson("/api/v1/shops/{$shop->slug}")->assertForbidden();
        $this->assertTrue(ActivityLog::where('action', 'shop.suspended')->where('subject_id', $shop->id)->exists());
    }

    public function test_customer_can_order_from_multiple_vendors_with_split_sub_orders(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();
        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'recipient_name' => 'Aarav Sharma',
            'phone' => '9826011223',
            'address_line_1' => '22 Vijay Nagar',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452010',
            'is_default' => true,
        ]);

        // Register and activate a second vendor inside the test to verify multi-vendor order splitting
        $this->postJson('/api/v1/auth/register/vendor', [
            'full_name' => 'Test Artisan Two',
            'business_name' => 'Second Artisan Studio',
            'email' => 'secondvendor@riyanshliving.com',
            'email_otp' => $this->issueSignupOtpFor('secondvendor@riyanshliving.com', 'vendor_signup'),
            'mobile_number' => '9111333555',
            'date_of_birth' => '1992-01-15',
            'accept_terms' => true,
            'password' => 'Secret@123',
            'password_confirmation' => 'Secret@123',
            'business_address' => '88 Craft Street',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
            'business_type' => 'Proprietorship',
        ])->assertCreated();

        $v2 = VendorProfile::where('email', 'secondvendor@riyanshliving.com')->firstOrFail();
        $this->actingAs($admin)->postJson("/api/v1/admin/vendors/{$v2->id}/approve")->assertOk();

        $cat = Category::firstOrFail();
        $v2ProdRes = $this->actingAs($v2->user->fresh())->postJson('/api/v1/vendor/products', [
            'category_id' => $cat->id,
            'name' => 'Second Vendor Wood Bowl',
            'sku' => 'SEC-001',
            'regular_price' => 800,
            'stock_quantity' => 10,
        ])->assertCreated();

        $v1Vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $v1Product = $this->createActiveProductForVendor($v1Vendor, $cat, 'V1-001');
        $v2Product = Product::findOrFail($v2ProdRes->json('product.id'));
        $this->actingAs($admin)->postJson("/api/v1/admin/products/{$v2Product->id}/approve")->assertOk();

        $this->actingAs($customer)->postJson('/api/v1/customer/cart', ['product_id' => $v1Product->id, 'quantity' => 1])->assertOk();
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', ['product_id' => $v2Product->id, 'quantity' => 2])->assertOk();

        $res = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
        ])->assertCreated();

        $orderId = $res->json('order.id');
        $this->assertSame(2, VendorOrder::where('order_id', $orderId)->count());
        $this->assertDatabaseHas('orders', ['id' => $orderId, 'user_id' => $customer->id]);
    }

    public function test_seeded_database_contains_no_demo_products(): void
    {
        $this->assertSame(0, Product::withTrashed()->count());
        $this->assertSame(0, Product::where('sku', 'like', 'RCM-%')->count());
        $this->assertSame(0, Product::where('sku', 'like', 'RL-%')->count());

        $this->getJson('/api/v1/marketplace/products')
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonCount(0, 'data');
    }

    public function test_admin_and_vendor_crm_panels_with_strict_tenant_isolation(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor1 = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();

        // Admin creates an Admin CRM lead and logs an activity
        $adminLeadRes = $this->actingAs($admin)->postJson('/api/v1/admin/crm/leads', [
            'contact_name' => 'Rohan B2B Lead',
            'company_name' => 'Bhopal Boutique Hotels',
            'phone' => '9826554433',
            'estimated_value' => 25000,
            'stage' => 'qualified',
        ])->assertCreated();

        $adminLeadId = $adminLeadRes->json('lead.id');

        $this->actingAs($admin)->postJson("/api/v1/admin/crm/leads/{$adminLeadId}/activities", [
            'activity_type' => 'whatsapp',
            'summary' => 'Shared catalog PDF',
        ])->assertCreated();

        // Admin CRM filters, conversion_rate analytics, and CSV export
        $adminFiltered = $this->actingAs($admin)->getJson('/api/v1/admin/crm/leads?stage=qualified')->assertOk();
        $this->assertArrayHasKey('conversion_rate', $adminFiltered->json('summary'));

        $csvRes = $this->actingAs($admin)->get('/api/v1/admin/crm/export')->assertOk();
        $this->assertStringContainsString('Rohan B2B Lead', $csvRes->getContent());

        // Register a second vendor to test strict CRM tenant isolation
        $this->postJson('/api/v1/auth/register/vendor', [
            'full_name' => 'Isolated Vendor',
            'business_name' => 'Isolated Craft House',
            'email' => 'isolatedcrm@riyanshliving.com',
            'email_otp' => $this->issueSignupOtpFor('isolatedcrm@riyanshliving.com', 'vendor_signup'),
            'mobile_number' => '9111444666',
            'date_of_birth' => '1991-11-05',
            'accept_terms' => true,
            'password' => 'Secret@123',
            'password_confirmation' => 'Secret@123',
            'business_address' => '10 Craft Lane',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
            'business_type' => 'Proprietorship',
        ])->assertCreated();

        $vendor2 = VendorProfile::where('email', 'isolatedcrm@riyanshliving.com')->firstOrFail();
        $this->actingAs($admin)->postJson("/api/v1/admin/vendors/{$vendor2->id}/approve")->assertOk();

        // Vendor 1 creates a vendor CRM lead
        $v1LeadRes = $this->actingAs($vendor1->user)->postJson('/api/v1/vendor/crm/leads', [
            'contact_name' => 'Custom Macrame Buyer',
            'phone' => '9988776655',
            'estimated_value' => 4200,
        ])->assertCreated();

        $v1LeadId = $v1LeadRes->json('lead.id');

        // Vendor 2 must NOT see or modify Vendor 1's lead OR Admin's lead
        $v2List = $this->actingAs($vendor2->user->fresh())->getJson('/api/v1/vendor/crm/leads')->assertOk();
        $this->assertCount(0, $v2List->json('leads'));

        $this->actingAs($vendor2->user->fresh())->getJson("/api/v1/vendor/crm/leads/{$v1LeadId}")->assertNotFound();
        $this->actingAs($vendor2->user->fresh())->putJson("/api/v1/vendor/crm/leads/{$v1LeadId}", ['stage' => 'won'])->assertNotFound();
        $this->actingAs($vendor2->user->fresh())->getJson("/api/v1/vendor/crm/leads/{$adminLeadId}")->assertNotFound();
        $this->actingAs($vendor2->user->fresh())->getJson('/api/v1/admin/crm/leads')->assertForbidden();
    }

    public function test_cms_admin_panel_can_create_update_publish_and_serve_pages(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();

        $createRes = $this->actingAs($admin)->postJson('/api/v1/admin/cms', [
            'title' => 'Artisan Craft Care Guide',
            'slug' => 'artisan-craft-care-guide',
            'block_type' => 'page',
            'subtitle' => 'Wooden & Macrame Care',
            'content' => 'Keep seasoned Sheesham wood oiled quarterly and 4mm cotton cord dry.',
            'meta_title' => 'Craft Care Guide',
            'show_in_footer' => true,
            'is_active' => true,
        ])->assertCreated();

        $cmsId = $createRes->json('block.id');

        $this->getJson('/api/v1/cms/pages/artisan-craft-care-guide')
            ->assertOk()
            ->assertJsonPath('page.title', 'Artisan Craft Care Guide');

        // Unpublish via admin CMS update -> hidden from public page endpoint
        $this->actingAs($admin)->postJson("/api/v1/admin/cms/{$cmsId}", [
            'is_active' => false,
        ])->assertOk();

        $this->getJson('/api/v1/cms/pages/artisan-craft-care-guide')->assertNotFound();
    }

    public function test_end_to_end_product_shipping_and_tracking_flow(): void
    {
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $product = $this->createActiveProductForVendor($vendor, null, 'SHIP-001');

        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'recipient_name' => 'Aarav Sharma',
            'phone' => '9826011223',
            'address_line_1' => '22 Vijay Nagar',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452010',
            'is_default' => true,
        ]);

        // 1. Customer places express shipping order
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertOk();

        $checkoutRes = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
            'shipping_method' => 'express',
        ])->assertCreated();

        $orderId = $checkoutRes->json('order.id');
        $vendorOrder = VendorOrder::where('order_id', $orderId)->firstOrFail();

        $this->assertSame('express', $checkoutRes->json('order.shipping_method'));
        $this->assertSame(0.0, (float) $checkoutRes->json('order.shipping_total'));

        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();

        // 2. Vendor accepts order & marks Ready to Pick; cannot dispatch shipping statuses directly (403)
        $this->actingAs($vendor->user)->patchJson("/api/v1/vendor/orders/{$vendorOrder->id}/status", [
            'status' => 'confirmed',
        ])->assertOk()
            ->assertJsonPath('vendor_order.status', 'confirmed');

        $this->actingAs($vendor->user)->patchJson("/api/v1/vendor/orders/{$vendorOrder->id}/status", [
            'status' => 'processing',
        ])->assertOk()
            ->assertJsonPath('vendor_order.status', 'processing')
            ->assertJsonPath('vendor_order.shipment.status', 'packed');

        $this->actingAs($vendor->user)->postJson("/api/v1/vendor/orders/{$vendorOrder->id}/shipment", [
            'courier_name' => 'Delhivery',
            'tracking_number' => 'DLV99887766',
            'status' => 'in_transit',
        ])->assertStatus(403);

        // Admin dispatches courier with AWB tracking number
        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$vendorOrder->id}/shipment", [
            'courier_name' => 'Delhivery',
            'tracking_number' => 'DLV99887766',
            'status' => 'in_transit',
            'location' => 'Indore Hub',
        ])->assertOk();

        $this->assertSame('shipped', $vendorOrder->fresh()->status);
        $this->assertSame('DLV99887766', $vendorOrder->shipment->fresh()->tracking_number);
        $this->assertGreaterThanOrEqual(3, count($vendorOrder->shipment->fresh()->shipping_timeline));

        // 3. Admin marks package delivered -> syncs vendorOrder & parent Order
        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$vendorOrder->id}/shipment", [
            'courier_name' => 'Delhivery',
            'tracking_number' => 'DLV99887766',
            'status' => 'delivered',
            'location' => 'Vijay Nagar, Indore',
        ])->assertOk();

        $this->assertSame('delivered', $vendorOrder->fresh()->status);
        $this->assertSame('delivered', Order::findOrFail($orderId)->order_status);
    }

    public function test_vendor_new_product_requires_admin_approval_supports_edit_and_category_bulk_upload(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $category = Category::where('slug', 'macrame-wall-hanging')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();

        // 1. Vendor creates a draft product -> not yet publicly active until published/approved
        $createRes = $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products', [
            'category_id' => $category->id,
            'name' => 'Handwoven 4mm Boho Mirror Frame',
            'sku' => 'MOD-001',
            'regular_price' => 1800,
            'sale_price' => 1499,
            'stock_quantity' => 12,
            'status' => 'draft',
        ])->assertCreated();

        $prodId = $createRes->json('product.id');
        $prodSlug = $createRes->json('product.slug');
        $this->assertSame('draft', $createRes->json('product.status'));

        // Public detail & cart must block unpublished draft product
        $this->getJson("/api/v1/marketplace/products/{$prodSlug}")->assertForbidden();
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', ['product_id' => $prodId, 'quantity' => 1])->assertUnprocessable();

        // 2. Vendor edits the product before publishing
        $this->actingAs($vendor->user)->postJson("/api/v1/vendor/products/{$prodId}", [
            'name' => 'Handwoven 4mm Boho Round Mirror',
            'sale_price' => 1399,
            'stock_quantity' => 20,
        ])->assertOk()->assertJsonPath('product.name', 'Handwoven 4mm Boho Round Mirror');

        // 3. Super Admin approves/activates product -> now publicly active and purchasable
        $this->actingAs($admin)->postJson("/api/v1/admin/products/{$prodId}/approve")->assertOk();
        $this->getJson("/api/v1/marketplace/products/{$prodSlug}")->assertOk();

        // 4. Category-wise Bulk Upload -> passes QC check and goes LIVE (active) directly without waiting for Admin approval
        $bulkRes = $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products/bulk', [
            'category_id' => $category->id,
            'items' => [
                ['sku' => 'BLK-MAC-101', 'name' => 'Bulk Macrame Key Holder', 'regular_price' => 799, 'sale_price' => 599, 'stock_quantity' => 15],
                ['sku' => 'BLK-MAC-102', 'name' => 'Bulk Macrame Shelf Hanger', 'regular_price' => 1199, 'sale_price' => 949, 'stock_quantity' => 10],
            ],
        ])->assertCreated()
            ->assertJsonPath('qc_passed', true);

        $this->assertSame(2, $bulkRes->json('count'));
        $bulkIds = collect($bulkRes->json('products'))->pluck('id')->all();
        foreach ($bulkIds as $bId) {
            $this->assertSame('active', Product::findOrFail($bId)->status);
            $this->assertSame($category->id, Product::findOrFail($bId)->category_id);
        }
    }

    public function test_admin_and_vendor_server_side_datatables_support_search_sort_and_pagination(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $category = Category::where('slug', 'macrame-wall-hanging')->firstOrFail();

        // Seed extra products for multi-page / search / sort checks
        $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products/bulk', [
            'category_id' => $category->id,
            'items' => [
                ['sku' => 'DT-AAA-101', 'name' => 'DataTable Cedar Bowl Alpha', 'regular_price' => 450, 'stock_quantity' => 8],
                ['sku' => 'DT-BBB-102', 'name' => 'DataTable Cedar Bowl Beta', 'regular_price' => 1950, 'stock_quantity' => 5],
                ['sku' => 'DT-CCC-103', 'name' => 'DataTable Cedar Bowl Gamma', 'regular_price' => 950, 'stock_quantity' => 12],
            ],
        ])->assertCreated();

        // 1. Admin server-side product search + ascending sort + page size = 2
        $adminRes = $this->actingAs($admin)
            ->getJson('/api/v1/admin/products?q=DataTable&sort_by=regular_price&sort_dir=asc&per_page=2&page=1')
            ->assertOk()
            ->assertJsonPath('per_page', 2)
            ->assertJsonPath('total', 3)
            ->assertJsonPath('last_page', 2);

        $rows = $adminRes->json('data');
        $this->assertCount(2, $rows);
        $this->assertSame('DT-AAA-101', $rows[0]['client_sku']);
        $this->assertSame('DT-CCC-103', $rows[1]['client_sku']);

        // 2. Admin orders endpoint returns DataTable paginator structure cleanly
        $this->actingAs($admin)
            ->getJson('/api/v1/admin/orders?q=RL&per_page=5&sort_by=id&sort_dir=desc')
            ->assertOk()
            ->assertJsonStructure(['data', 'current_page', 'last_page', 'per_page', 'total']);

        // 3. Vendor server-side search + sort + pagination stays strictly scoped to own vendor_profile_id
        $vendorRes = $this->actingAs($vendor->user)
            ->getJson('/api/v1/vendor/products?q=DataTable&sort_by=regular_price&sort_dir=desc&per_page=2')
            ->assertOk()
            ->assertJsonPath('per_page', 2)
            ->assertJsonPath('total', 3);

        $vendorRows = $vendorRes->json('data');
        $this->assertCount(2, $vendorRows);
        $this->assertSame('DT-BBB-102', $vendorRows[0]['client_sku']);
        $this->assertSame($vendor->id, $vendorRows[0]['vendor_profile_id']);

        // 4. Another vendor must NOT see the first vendor's products
        $this->postJson('/api/v1/auth/register/vendor', [
            'full_name' => 'Isolated Seller',
            'business_name' => 'Isolated Looms',
            'email' => 'isolated.vendor@riyanshliving.com',
            'email_otp' => $this->issueSignupOtpFor('isolated.vendor@riyanshliving.com', 'vendor_signup'),
            'mobile_number' => '9898989898',
            'date_of_birth' => '1993-04-20',
            'accept_terms' => true,
            'password' => 'Secret@123',
            'password_confirmation' => 'Secret@123',
            'business_address' => '18 Freeganj',
            'city' => 'Ujjain',
            'state' => 'Madhya Pradesh',
            'pincode' => '456001',
            'business_type' => 'Proprietorship',
        ])->assertCreated();

        $otherVendor = VendorProfile::where('email', 'isolated.vendor@riyanshliving.com')->firstOrFail();
        $this->actingAs($admin)->postJson("/api/v1/admin/vendors/{$otherVendor->id}/approve")->assertOk();

        $this->actingAs($otherVendor->user->fresh())
            ->getJson('/api/v1/vendor/products?q=DataTable')
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonCount(0, 'data');
    }

    public function test_hierarchical_parent_and_child_categories_work_across_admin_vendor_and_marketplace(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();

        // 1. Seeded marketplace tree includes Parent + Child hierarchy (Meesho/Flipkart/Amazon style)
        $treeRes = $this->getJson('/api/v1/marketplace/categories')
            ->assertOk()
            ->assertJsonStructure(['categories', 'tree']);

        $tree = $treeRes->json('tree');
        $this->assertGreaterThanOrEqual(9, count($tree));

        $macrameParent = Category::where('slug', 'macrame-products')->firstOrFail();
        $macrameWall = Category::where('slug', 'macrame-wall-hanging')->firstOrFail();
        $this->assertSame($macrameParent->id, $macrameWall->parent_id);

        // 2. Filtering public products by PARENT category slug includes active products in its CHILD category
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $created = $this->createActiveProductForVendor($vendor, $macrameWall, 'CAT-TREE-01', 'Child Category Wall Hanging');
        $parentFilterRes = $this->getJson('/api/v1/marketplace/products?category=macrame-products')
            ->assertOk();
        $this->assertGreaterThanOrEqual(1, $parentFilterRes->json('total'));
        $this->assertContains($created->id, collect($parentFilterRes->json('data'))->pluck('id')->all());

        // 3. Verify parent & child categories use real craft images (no synthetic /images/rcm paths)
        $plantCat = Category::where('slug', 'macrame-plant-hangers')->firstOrFail();
        $this->assertSame('/images/real-macrame/wp-macrame-1.jpg', $plantCat->image_path);
        $this->assertSame('/images/products/macrame-4mm-main.jpg', $macrameParent->image_path);

        // 4. Super Admin creates a custom child category under Garden & Planters
        $garden = Category::where('slug', 'garden-planters')->firstOrFail();
        $this->actingAs($admin)->postJson('/api/v1/admin/categories', [
            'parent_id' => $garden->id,
            'name' => 'Macrame Hanging Terrarium Pots',
            'description' => 'Handwoven glass & cotton hanging pots',
        ])->assertCreated()
            ->assertJsonPath('category.parent_id', $garden->id);
    }

    public function test_admin_can_create_edit_upload_image_and_delete_categories_and_children(): void
    {
        Storage::fake('public');
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();

        // 1. Create Parent Category with uploaded image
        $parentRes = $this->actingAs($admin)->post('/api/v1/admin/categories', [
            'name' => 'Bamboo Craft Basketry',
            'description' => 'Handwoven Assam bamboo baskets',
            'sort_order' => 5,
            'is_active' => 1,
            'image' => UploadedFile::fake()->image('bamboo-parent.png', 1600, 1200),
        ])->assertCreated()
            ->assertJsonPath('category.name', 'Bamboo Craft Basketry');

        $parentId = (int) $parentRes->json('category.id');
        $parentImg = (string) $parentRes->json('category.image_path');
        $this->assertStringStartsWith('/storage/categories/', $parentImg);

        // 2. Create Child Category with uploaded image
        $childRes = $this->actingAs($admin)->post('/api/v1/admin/categories', [
            'parent_id' => $parentId,
            'name' => 'Laundry Cane Hampers',
            'description' => 'Lidded woven laundry hampers',
            'sort_order' => 2,
            'image' => UploadedFile::fake()->image('cane-child.jpg', 1200, 900),
        ])->assertCreated()
            ->assertJsonPath('category.parent_id', $parentId);

        $childId = (int) $childRes->json('category.id');
        $this->assertStringStartsWith('/storage/categories/', (string) $childRes->json('category.image_path'));

        // 3. Edit Parent & Child (name, sort_order, active toggle) + standalone image upload
        $this->actingAs($admin)->post("/api/v1/admin/categories/{$parentId}", [
            'name' => 'Bamboo & Cane Decor',
            'sort_order' => 1,
        ])->assertOk()
            ->assertJsonPath('category.name', 'Bamboo & Cane Decor')
            ->assertJsonPath('category.sort_order', 1);

        $this->actingAs($admin)->post("/api/v1/admin/categories/{$childId}", [
            'parent_id' => $parentId,
            'name' => 'Cane Storage Baskets',
            'is_active' => 0,
        ])->assertOk()
            ->assertJsonPath('category.name', 'Cane Storage Baskets')
            ->assertJsonPath('category.is_active', false);

        $imgUploadRes = $this->actingAs($admin)->post("/api/v1/admin/categories/{$childId}/image", [
            'image' => UploadedFile::fake()->image('updated-child.webp', 1000, 1000),
        ])->assertOk();
        $this->assertStringStartsWith('/storage/categories/', (string) $imgUploadRes->json('image_path'));

        // Prevent circular hierarchy (making parent a child of its own child)
        $this->actingAs($admin)->postJson("/api/v1/admin/categories/{$parentId}", [
            'parent_id' => $childId,
        ])->assertStatus(422);

        // 4. Delete guard requires cascade for parent with child categories
        $this->actingAs($admin)->deleteJson("/api/v1/admin/categories/{$parentId}")
            ->assertStatus(422)
            ->assertJsonPath('requires_cascade', true)
            ->assertJsonPath('children_count', 1);

        // Cascade delete cleans parent + child safely
        $this->actingAs($admin)->deleteJson("/api/v1/admin/categories/{$parentId}?cascade=1")
            ->assertOk()
            ->assertJsonPath('deleted_children', 1);

        $this->assertSoftDeleted('categories', ['id' => $parentId]);
        $this->assertSoftDeleted('categories', ['id' => $childId]);
    }

    public function test_admin_can_change_website_logo_and_sync_dynamic_design_theme(): void
    {
        Storage::fake('public');
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();

        $res = $this->actingAs($admin)->post('/api/v1/admin/brand-logo', [
            'image' => UploadedFile::fake()->image('brand-gold-logo.png', 512, 512),
            'design_preset' => 'obsidian_gold',
        ])->assertOk()
            ->assertJsonPath('platform.design_preset', 'obsidian_gold')
            ->assertJsonPath('platform.theme_primary_color', '#18181B')
            ->assertJsonPath('platform.theme_accent_color', '#B45309')
            ->assertJsonPath('platform.theme_header_style', 'dark');

        $logoUrl = (string) $res->json('brand_logo_url');
        $this->assertStringStartsWith('/storage/branding/', $logoUrl);

        $this->getJson('/api/v1/marketplace/home')
            ->assertOk()
            ->assertJsonPath('platform.brand_logo_url', $logoUrl)
            ->assertJsonPath('platform.design_preset', 'obsidian_gold')
            ->assertJsonPath('platform.theme_header_style', 'dark')
            ->assertJsonPath('platform.theme_primary_color', '#18181B');
    }

    public function test_customer_and_vendor_can_change_password_and_delete_own_account(): void
    {
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();
        $vendorUser = User::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $vendorProfile = $vendorUser->vendorProfile()->with('shop')->firstOrFail();

        // 1. Customer updates password and then self-deletes account (with wrong-password guard)
        $this->actingAs($customer, 'sanctum')->postJson('/api/v1/auth/change-password', [
            'current_password' => 'Password@123',
            'password' => 'CustomerNew#99',
            'password_confirmation' => 'CustomerNew#99',
        ])->assertOk();

        $this->actingAs($customer, 'sanctum')->postJson('/api/v1/auth/delete-account', [
            'current_password' => 'WrongPassword',
        ])->assertStatus(422);

        $this->actingAs($customer, 'sanctum')->postJson('/api/v1/auth/delete-account', [
            'current_password' => 'CustomerNew#99',
            'reason' => 'No longer needed',
        ])->assertOk();

        $this->assertSoftDeleted('users', ['id' => $customer->id]);

        // 2. Vendor updates password, updates vendor profile, and self-deletes account & closes shop
        $this->actingAs($vendorUser, 'sanctum')->putJson('/api/v1/vendor/profile', [
            'city' => 'Jaipur',
        ])->assertOk()
            ->assertJsonPath('vendor.city', 'Jaipur');

        $this->actingAs($vendorUser, 'sanctum')->postJson('/api/v1/auth/change-password', [
            'current_password' => 'Password@123',
            'password' => 'VendorNew#88',
            'password_confirmation' => 'VendorNew#88',
        ])->assertOk();

        $this->actingAs($vendorUser, 'sanctum')->postJson('/api/v1/auth/delete-account', [
            'current_password' => 'VendorNew#88',
            'reason' => 'Closing shop permanently',
        ])->assertOk();

        $this->assertSoftDeleted('users', ['id' => $vendorUser->id]);
        $this->assertSoftDeleted('vendor_profiles', ['id' => $vendorProfile->id]);
        if ($vendorProfile->shop) {
            $this->assertSoftDeleted('shops', ['id' => $vendorProfile->shop->id]);
        }
        $this->assertSame(
            0,
            Product::where('vendor_profile_id', $vendorProfile->id)->where('status', 'active')->count()
        );
    }

    public function test_help_desk_works_across_vendor_customer_web_and_admin_panels(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();

        // 1. Public Web Help Desk info & unauthenticated guest submission
        $this->getJson('/api/v1/help-desk')
            ->assertOk()
            ->assertJsonStructure(['faqs', 'platform']);

        $guestRes = $this->postJson('/api/v1/help-desk/tickets', [
            'guest_name' => 'Aarav Guest',
            'guest_email' => 'aarav.guest@example.com',
            'guest_phone' => '9876543210',
            'category' => 'General Inquiry',
            'priority' => 'normal',
            'subject' => 'Custom bulk gifting inquiry',
            'message' => 'Can ateliers fulfill 50 corporate macrame gift sets?',
        ])->assertCreated()
            ->assertJsonPath('ticket.role_context', 'web_guest');

        // 2. Vendor Help Desk endpoint
        $vendorTicketRes = $this->actingAs($vendor->user)->postJson('/api/v1/vendor/support', [
            'category' => 'NimbusPost Shipping & AWB',
            'priority' => 'high',
            'subject' => 'Pickup slot rescheduled',
            'message' => 'Need courier pickup moved to afternoon slot.',
        ])->assertCreated()
            ->assertJsonPath('ticket.role_context', 'vendor')
            ->assertJsonPath('ticket.priority', 'high');

        $this->actingAs($vendor->user)->getJson('/api/v1/vendor/support')
            ->assertOk()
            ->assertJsonCount(1, 'tickets');

        // 3. Customer Help Desk endpoint
        $this->actingAs($customer)->postJson('/api/v1/customer/support', [
            'category' => 'Order & Delivery Tracking',
            'priority' => 'urgent',
            'subject' => 'Track wooden planter delivery',
            'message' => 'Awaiting courier AWB milestone update.',
        ])->assertCreated()
            ->assertJsonPath('ticket.role_context', 'customer')
            ->assertJsonPath('ticket.priority', 'urgent');

        // 4. Super Admin sees all 3 tickets & replies to Vendor ticket
        $adminList = $this->actingAs($admin)->getJson('/api/v1/admin/support')
            ->assertOk();
        $this->assertGreaterThanOrEqual(3, count($adminList->json('tickets')));

        $vendorTicketId = $vendorTicketRes->json('ticket.id');
        $this->actingAs($admin)->postJson("/api/v1/admin/support/{$vendorTicketId}/reply", [
            'admin_reply' => 'Pickup slot updated to 4 PM IST with NimbusPost.',
            'status' => 'resolved',
        ])->assertOk()
            ->assertJsonPath('ticket.status', 'resolved');

        $this->assertDatabaseHas('support_tickets', [
            'id' => $guestRes->json('ticket.id'),
            'guest_email' => 'aarav.guest@example.com',
        ]);
    }

    public function test_security_headers_auth_failure_logging_seo_meta_sitemap_and_govt_compliance(): void
    {
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $product = $this->createActiveProductForVendor($vendor, null, 'SEO-TEST-01', 'Handcrafted Carved Sheesham Lamp');
        $product->update([
            'meta_title' => 'Buy Handcrafted Carved Sheesham Lamp Online',
            'meta_description' => 'Solid wood artisanal lamp crafted in India with GST invoice.',
            'country_of_origin' => 'India',
        ]);

        // 1. Verify anti-hacking security headers & SSR Home SEO
        $homeRes = $this->get('/')->assertOk();
        $homeRes->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $homeRes->assertHeader('X-Content-Type-Options', 'nosniff');
        $homeRes->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $homeRes->assertHeader('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');
        $this->assertNotNull($homeRes->headers->get('Content-Security-Policy'));
        $homeRes->assertSee('application/ld+json', false);
        $homeRes->assertSee('og:title', false);

        // 2. Verify Product SSR SEO + Open Graph + JSON-LD + Country of Origin
        $prodRes = $this->get("/products/{$product->slug}")->assertOk();
        $prodRes->assertSee('Buy Handcrafted Carved Sheesham Lamp Online', false);
        $prodRes->assertSee('Solid wood artisanal lamp crafted in India with GST invoice.', false);
        $prodRes->assertSee('property="og:type" content="product"', false);
        $prodRes->assertSee('product:price:amount', false);
        $prodRes->assertSee('"@type":"Product"', false);

        // 3. Verify private portals emit noindex, nofollow
        $this->get('/admin')->assertOk()->assertSee('content="noindex, nofollow"', false);
        $this->get('/vendor/dashboard')->assertOk()->assertSee('content="noindex, nofollow"', false);

        // 4. Verify live /sitemap.xml includes product & shop URLs
        $sitemapRes = $this->get('/sitemap.xml')->assertOk();
        $this->assertStringContainsString('application/xml', (string) $sitemapRes->headers->get('Content-Type'));
        $sitemapRes->assertSee("/products/{$product->slug}", false);
        $sitemapRes->assertSee("/shop/{$vendor->shop->slug}", false);

        // 5. Verify failed login is recorded in ActivityLog
        $this->postJson('/api/v1/auth/login', [
            'email' => 'vendor@riyanshliving.com',
            'password' => 'WrongPassword#99',
        ])->assertUnauthorized();
        $this->assertTrue(ActivityLog::where('action', 'auth.login_failed')->exists());

        // 6. Verify statutory Indian Govt compliance pages, How It Works, FAQs & clean routes are seeded & served
        $this->getJson('/api/v1/cms/pages/grievance-compliance')
            ->assertOk()
            ->assertJsonPath('page.slug', 'grievance-compliance');

        $privacyRes = $this->getJson('/api/v1/cms/pages/privacy-policy')
            ->assertOk()
            ->assertJsonPath('page.slug', 'privacy-policy');
        $privacyContent = (string) $privacyRes->json('page.content');
        $this->assertStringContainsString('riyanshliving.in', $privacyContent);
        $this->assertStringNotContainsStringIgnoringCase('razorpay', $privacyContent);

        $this->getJson('/api/v1/cms/pages/terms-conditions')->assertNotFound();
        $this->getJson('/api/v1/cms/pages/shipping-returns')->assertNotFound();
        $this->getJson('/api/v1/cms/pages/contact-us')->assertNotFound();

        $homeAppRes = $this->getJson('/api/v1/marketplace/home')->assertOk();
        $this->assertNotEmpty($homeAppRes->json('platform.android_app_url'));
        $this->assertNotEmpty($homeAppRes->json('platform.ios_app_url'));

        $howRes = $this->getJson('/api/v1/cms/pages/how-it-works')
            ->assertOk()
            ->assertJsonPath('page.slug', 'how-it-works');
        $howContent = (string) $howRes->json('page.content');
        $this->assertStringContainsString('/register/customer', $howContent);
        $this->assertStringContainsString('/register/vendor', $howContent);
        $this->assertStringContainsString('157', $howContent);

        $helpRes = $this->getJson('/api/v1/help-desk')->assertOk();
        $faqSlugs = collect($helpRes->json('faqs'))->pluck('slug')->all();
        $this->assertContains('faq-free-shipping-pricing', $faqSlugs);
        $this->assertContains('faq-customer-registration', $faqSlugs);
        $this->assertContains('faq-vendor-registration', $faqSlugs);
        $this->assertContains('faq-vendor-weight-limit', $faqSlugs);
        $this->assertContains('faq-vendor-payout-and-returns', $faqSlugs);

        $this->get('/how-it-works')->assertOk()->assertSee('How It Works', false);
        $this->get('/faq')->assertOk()->assertSee('FAQs', false);
        $sitemapRes->assertSee('/how-it-works', false);
        $sitemapRes->assertSee('/faq', false);

        // 7. Verify live /api/v1/health, CORS for www/apex, and /storage fallback file serving
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('database', 'ok');

        $corsRes = $this->getJson('/api/v1/marketplace/home', [
            'Origin' => 'https://www.riyanshliving.in',
        ])->assertOk();
        $this->assertSame('https://www.riyanshliving.in', $corsRes->headers->get('Access-Control-Allow-Origin'));

        \Illuminate\Support\Facades\Storage::disk('public')->put('test-live-check.txt', 'riyanshliving');
        try {
            $this->get('/storage/test-live-check.txt')->assertOk();
            $this->get('/storage/../.env')->assertStatus(403);
        } finally {
            \Illuminate\Support\Facades\Storage::disk('public')->delete('test-live-check.txt');
        }
    }

    public function test_full_category_catalog_seeder_populates_all_categories_with_flipkart_amazon_details(): void
    {
        $this->seed(\Database\Seeders\FullCategoryCatalogSeeder::class);

        $totalCategories = Category::count();
        $this->assertGreaterThanOrEqual(63, $totalCategories);
        $this->assertSame($totalCategories, Product::where('status', 'active')->count());

        // Every category has at least 1 active handcrafted product with rich highlights, specs & verified local image
        $sample = Product::with(['images', 'variants', 'category'])
            ->where('sku', 'RL-CAT-001')
            ->firstOrFail();

        $this->assertGreaterThanOrEqual(5, count($sample->highlights ?? []));
        $this->assertArrayHasKey('Primary Material', $sample->specifications ?? []);
        $this->assertArrayHasKey('Country of Origin', $sample->specifications ?? []);
        $this->assertSame('India', $sample->country_of_origin);
        $this->assertNotEmpty($sample->meta_title);
        $this->assertGreaterThanOrEqual(1, $sample->images->count());
        $this->assertGreaterThanOrEqual(1, $sample->variants->count());

        // Public product detail returns related_products alongside product details
        $this->getJson("/api/v1/marketplace/products/{$sample->slug}")
            ->assertOk()
            ->assertJsonStructure(['product', 'shop_access', 'related_products']);
    }

    public function test_admin_controls_all_website_content_settings_and_cms_blocks(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();

        // 1. Admin gets complete grouped website content schema
        $settingsRes = $this->actingAs($admin)->getJson('/api/v1/admin/settings')
            ->assertOk()
            ->assertJsonStructure(['settings']);
        $keys = collect($settingsRes->json('settings'))->pluck('key')->all();
        $this->assertContains('home_hero_heading', $keys);
        $this->assertContains('footer_about', $keys);
        $this->assertContains('standard_shipping_fee', $keys);
        $this->assertContains('seo_default_title', $keys);

        // 2. Admin updates homepage text, footer copy, shipping fee, and global SEO title
        $this->actingAs($admin)->putJson('/api/v1/admin/settings', [
            'settings' => [
                'home_hero_heading' => 'Crafted by Living Indian Studios',
                'footer_about' => 'Edited directly from Admin Studio Control Center.',
                'standard_shipping_fee' => '75',
                'seo_default_title' => 'Custom Admin Brand Title — RIYANSH LIVING',
            ],
        ])->assertOk();

        // 3. Marketplace home API and SSR HTML immediately reflect Admin changes
        $this->getJson('/api/v1/marketplace/home')
            ->assertOk()
            ->assertJsonPath('platform.home_hero_heading', 'Crafted by Living Indian Studios')
            ->assertJsonPath('platform.footer_about', 'Edited directly from Admin Studio Control Center.')
            ->assertJsonPath('platform.standard_shipping_fee', 75);

        $this->get('/')
            ->assertOk()
            ->assertSee('Custom Admin Brand Title — RIYANSH LIVING', false)
            ->assertSee('<meta name="p:domain_verify" content="3bc2b8e21b4605559fff6f1d5d70e7a0"/>', false);

        // 3b. Admin configures social links with per-platform toggles, custom links & master footer toggle
        $this->actingAs($admin)->putJson('/api/v1/admin/settings', [
            'settings' => [
                'footer_social_enabled' => '1',
                'social_instagram_enabled' => '1',
                'social_instagram_url' => 'https://instagram.com/riyanshliving',
                'social_pinterest_enabled' => '1',
                'social_pinterest_url' => 'https://pinterest.com/riyanshliving',
                'social_facebook_enabled' => '0',
                'social_facebook_url' => 'https://facebook.com/riyanshliving',
                'social_x_enabled' => '1',
                'social_x_url' => 'javascript:alert(1)',
                'social_custom_links' => [
                    ['label' => 'WhatsApp Channel', 'url' => 'https://whatsapp.com/channel/test', 'icon' => 'social-whatsapp', 'enabled' => true],
                    ['label' => 'Hidden Moj', 'url' => 'https://mojapp.in/@riyansh', 'icon' => 'social-website', 'enabled' => false],
                ],
            ],
        ])->assertOk();

        $homeSocialRes = $this->getJson('/api/v1/marketplace/home')->assertOk();
        $socialKeys = collect($homeSocialRes->json('platform.social_links'))->pluck('key')->all();
        $this->assertSame(['instagram', 'pinterest', 'custom_1'], $socialKeys);

        // Disabling master toggle hides all footer social links cleanly
        $this->actingAs($admin)->putJson('/api/v1/admin/settings', [
            'settings' => ['footer_social_enabled' => '0'],
        ])->assertOk();
        $this->assertSame([], $this->getJson('/api/v1/marketplace/home')->assertOk()->json('platform.social_links'));

        // 4. Admin can create a header-visible CMS page and a promo_card block
        $this->actingAs($admin)->postJson('/api/v1/admin/cms', [
            'title' => 'Artisan Charter',
            'slug' => 'artisan-charter',
            'block_type' => 'page',
            'content' => 'Managed completely by Super Admin.',
            'show_in_header' => true,
            'show_in_footer' => true,
            'is_active' => true,
        ])->assertCreated()
            ->assertJsonPath('block.show_in_header', true);

        $this->actingAs($admin)->postJson('/api/v1/admin/cms', [
            'title' => 'Festive Woodwork Spotlight',
            'block_type' => 'promo_card',
            'content' => 'Curated seasonal teak releases.',
            'cta_label' => 'Shop Now',
            'cta_url' => '/marketplace',
            'is_active' => true,
        ])->assertCreated()
            ->assertJsonPath('block.block_type', 'promo_card');

        // 5. Admin creates & edits a Page Builder page using Puck JSON schema
        $puckData = [
            'content' => [
                [
                    'type' => 'HeroBanner',
                    'props' => [
                        'id' => 'hero-test-1',
                        'heading' => 'Monsoon Craft Lookbook',
                        'theme' => 'dark',
                    ],
                ],
            ],
            'root' => ['props' => []],
        ];

        $builderCreate = $this->actingAs($admin)->postJson('/api/v1/admin/cms', [
            'title' => 'Monsoon Craft Lookbook',
            'slug' => 'monsoon-lookbook',
            'block_type' => 'page',
            'content' => 'Visual Page Builder Lookbook',
            'builder_data' => $puckData,
            'is_active' => true,
        ])->assertCreated()
            ->assertJsonPath('block.builder_data.content.0.type', 'HeroBanner');

        $builderId = $builderCreate->json('block.id');

        $puckData['content'][] = [
            'type' => 'RichTextSection',
            'props' => ['id' => 'rich-test-2', 'heading' => 'Hand-Turned Timber Story', 'body' => 'Edited visually.'],
        ];

        $this->actingAs($admin)->postJson("/api/v1/admin/cms/{$builderId}", [
            'builder_data' => $puckData,
        ])->assertOk()
            ->assertJsonCount(2, 'block.builder_data.content');

        $this->getJson('/api/v1/cms/pages/monsoon-lookbook')
            ->assertOk()
            ->assertJsonPath('page.builder_data.content.1.props.heading', 'Hand-Turned Timber Story');
    }

    public function test_vendor_and_admin_can_pause_resume_sale_and_paused_or_zero_stock_products_block_cart(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();

        $product = $this->createActiveProductForVendor($vendor, null, 'PAUSE-TEST-01', 'Pauseable Rosewood Stand');

        // 1. Vendor pauses product sale -> still visible publicly on detail page & catalog so "Out of Stock" shows, but add-to-cart blocked
        $this->actingAs($vendor->user)->patchJson("/api/v1/vendor/products/{$product->id}/status", [
            'status' => 'paused',
        ])->assertOk()
            ->assertJsonPath('product.status', 'paused');

        $this->getJson("/api/v1/marketplace/products/{$product->slug}")
            ->assertOk()
            ->assertJsonPath('product.status', 'paused');

        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertStatus(422);

        // 2. Vendor resumes sale -> active again
        $this->actingAs($vendor->user)->patchJson("/api/v1/vendor/products/{$product->id}/status", [
            'status' => 'active',
        ])->assertOk()
            ->assertJsonPath('product.status', 'active');

        // 3. Admin pauses sale via admin status endpoint -> blocks cart again
        $this->actingAs($admin)->patchJson("/api/v1/admin/products/{$product->id}/status", [
            'status' => 'paused',
        ])->assertOk()
            ->assertJsonPath('product.status', 'paused');

        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertStatus(422);

        // 4. Zero-stock product also remains viewable publicly while blocking cart/checkout
        $product->update(['status' => 'active', 'stock_quantity' => 0]);
        $this->getJson("/api/v1/marketplace/products/{$product->slug}")->assertOk();
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertStatus(422);
    }

    public function test_admin_can_configure_and_encrypt_third_party_s3_storage_settings(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();

        // 1. Enabling S3 without required credentials returns 422
        $this->actingAs($admin)->putJson('/api/v1/admin/storage-settings', [
            'storage_driver' => 's3',
            'aws_access_key_id' => '',
            'aws_bucket' => '',
        ])->assertStatus(422);

        // 2. Saving valid AWS S3 config encrypts secret & never exposes raw secret on GET
        $this->actingAs($admin)->putJson('/api/v1/admin/storage-settings', [
            'storage_driver' => 's3',
            'aws_access_key_id' => 'AKIATESTKEY123456',
            'aws_secret_access_key' => 'super-secret-s3-value-9988',
            'aws_default_region' => 'ap-south-1',
            'aws_bucket' => 'riyansh-craft-media',
            'aws_url' => 'https://cdn.riyanshliving.com',
            'aws_use_path_style_endpoint' => false,
        ])->assertOk()
            ->assertJsonPath('storage.storage_driver', 's3')
            ->assertJsonPath('storage.has_secret', true)
            ->assertJsonPath('storage.aws_bucket', 'riyansh-craft-media');

        $getRes = $this->actingAs($admin)->getJson('/api/v1/admin/storage-settings')
            ->assertOk()
            ->assertJsonPath('storage.has_secret', true)
            ->assertJsonPath('storage.secret_preview', '••••••••••9988');

        $this->assertStringNotContainsString('super-secret-s3-value-9988', $getRes->getContent());

        // 3. Build dynamic S3 config cleanly without breaking
        $s3Cfg = app(\App\Services\MediaStorageService::class)->buildS3DiskConfig();
        $this->assertNotNull($s3Cfg);
        $this->assertSame('riyansh-craft-media', $s3Cfg['bucket']);
        $this->assertSame('super-secret-s3-value-9988', $s3Cfg['secret']);
    }

    public function test_online_payment_applies_prepaid_discount_only_on_cashfree_and_respects_admin_settings(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();

        $product = $this->createActiveProductForVendor($vendor, null, 'PREPAID-DISC-01', 'Hand-Turned Teak Urli');
        $product->update([
            'regular_price' => 1000.00,
            'sale_price' => null,
            'stock_quantity' => 20,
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

        // 1. Product WITHOUT vendor fixed prepaid_discount_amount exposes 0 and gets NO online discount on COD or Cashfree
        $this->getJson("/api/v1/marketplace/products/{$product->slug}")
            ->assertOk()
            ->assertJsonPath('product.effective_prepaid_discount_amount', 0);

        // 2. COD order gets NO online payment discount (2 * 1000 + Free ₹0 shipping = 2000)
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 2,
        ])->assertOk();

        $codRes = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
            'shipping_method' => 'standard',
        ])->assertCreated();

        $this->assertSame(0.0, (float) $codRes->json('order.online_payment_discount'));
        $this->assertSame(0.0, (float) $codRes->json('order.discount_total'));
        $this->assertSame(2000.0, (float) $codRes->json('order.grand_total'));

        // 3. Cashfree order on product without vendor fixed ₹ amount also gets ₹0 online payment discount (no platform % fallback)
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 2,
        ])->assertOk();

        $noDiscountOnlineRes = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cashfree',
            'shipping_method' => 'standard',
        ])->assertCreated();

        $this->assertSame(0.0, (float) $noDiscountOnlineRes->json('order.online_payment_discount'));
        $this->assertSame(0.0, (float) $noDiscountOnlineRes->json('order.discount_total'));
        $this->assertSame(2000.0, (float) $noDiscountOnlineRes->json('order.grand_total'));
        $this->assertSame(2000.0, (float) $noDiscountOnlineRes->json('cashfree_order.order_amount'));
        $this->assertNotEmpty($noDiscountOnlineRes->json('cashfree_order.payment_session_id'));

        // 4. Vendor sets fixed prepaid_discount_amount (₹50/unit) on product -> applies strictly on Cashfree only (2 * ₹50 = ₹100)
        $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products', [
            'category_id' => $product->category_id,
            'name' => 'Invalid Excessive Discount Urli',
            'sku' => 'VENDOR-FIXED-ERR',
            'regular_price' => 500.0,
            'prepaid_discount_amount' => 500.0,
            'stock_quantity' => 5,
            'weight_grams' => 500,
        ])->assertStatus(422);

        $customRes = $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products', [
            'category_id' => $product->category_id,
            'name' => 'Custom Fixed Prepaid Brass Urli',
            'sku' => 'VENDOR-FIXED-50',
            'regular_price' => 1000.0,
            'prepaid_discount_amount' => 50,
            'stock_quantity' => 10,
            'weight_grams' => 500,
        ])->assertCreated()
            ->assertJsonPath('product.prepaid_discount_amount', 50)
            ->assertJsonPath('product.effective_prepaid_discount_amount', 50);

        $customId = (int) $customRes->json('product.id');
        $this->actingAs($admin)->postJson("/api/v1/admin/products/{$customId}/approve")->assertOk();

        // COD on custom fixed-discount product still gets ₹0
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $customId,
            'quantity' => 2,
        ])->assertOk();

        $codCustomOrd = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
            'shipping_method' => 'standard',
        ])->assertCreated();
        $this->assertSame(0.0, (float) $codCustomOrd->json('order.online_payment_discount'));

        // Cashfree on custom fixed-discount product (qty 2 * ₹50 = ₹100 off)
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $customId,
            'quantity' => 2,
        ])->assertOk();

        $vendorPrepaidOrd = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cashfree',
            'shipping_method' => 'standard',
        ])->assertCreated();

        $this->assertSame(100.0, (float) $vendorPrepaidOrd->json('order.online_payment_discount'));
        $this->assertSame(1900.0, (float) $vendorPrepaidOrd->json('order.grand_total'));

        // 5. Super Admin cap (online_payment_discount_max = ₹80) caps total fixed order discount when lower than sum
        $this->actingAs($admin)->putJson('/api/v1/admin/settings', [
            'settings' => [
                'online_payment_discount_max' => '80',
            ],
        ])->assertOk();

        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $customId,
            'quantity' => 2,
        ])->assertOk();

        $cappedRes = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cashfree',
            'shipping_method' => 'standard',
        ])->assertCreated();

        $this->assertSame(80.0, (float) $cappedRes->json('order.online_payment_discount'));
        $this->assertSame(1920.0, (float) $cappedRes->json('order.grand_total'));

        // 6. Vendor clearing / setting 0 removes online payment discount
        $this->actingAs($vendor->user)->postJson("/api/v1/vendor/products/{$customId}", [
            'prepaid_discount_amount' => 0,
        ])->assertOk()
            ->assertJsonPath('product.effective_prepaid_discount_amount', 0);

        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $customId,
            'quantity' => 1,
        ])->assertOk();

        $zeroPrepaidOrd = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cashfree',
            'shipping_method' => 'standard',
        ])->assertCreated();

        $this->assertSame(0.0, (float) $zeroPrepaidOrd->json('order.online_payment_discount'));
    }

    public function test_admin_courier_apis_pincode_weight_rates_checkout_and_vendor_admin_booking(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();

        // 1. Super Admin configures Shiprocket & XpressBees Surface + Shipping Service Charge in Testing mode with encrypted credentials
        $saveRes = $this->actingAs($admin)->putJson('/api/v1/admin/courier-settings', [
            'shiprocket' => [
                'enabled' => true,
                'mode' => 'testing',
                'email' => 'shiprocket@riyanshliving.com',
                'password' => 'sr-pass-1122',
                'pickup_location' => 'Indore Studio',
                'pickup_pincode' => '452001',
            ],
            'xpressbees_surface' => [
                'enabled' => true,
                'mode' => 'testing',
                'email' => 'ops@riyanshliving.com',
                'password' => 'xbs-pass-7788',
                'pickup_pincode' => '452001',
            ],
            'shadowfax' => [
                'enabled' => false,
                'mode' => 'testing',
            ],
            'service_charge' => [
                'flat_fee' => 10,
                'percent' => 0,
            ],
            'courier_rules' => [
                'include_shipping_in_website_price' => false,
            ],
        ])->assertOk()
            ->assertJsonPath('couriers.shiprocket.enabled', true)
            ->assertJsonPath('couriers.shiprocket.has_password', true)
            ->assertJsonPath('couriers.xpressbees_surface.enabled', true)
            ->assertJsonPath('couriers.xpressbees_surface.has_password', true)
            ->assertJsonPath('couriers.service_charge.flat_fee', 10);

        $this->assertStringNotContainsString('sr-pass-1122', $saveRes->getContent());
        $this->assertStringNotContainsString('xbs-pass-7788', $saveRes->getContent());

        // Connection test works cleanly for both Shiprocket and XpressBees in testing mode
        $this->actingAs($admin)->postJson('/api/v1/admin/courier-settings/test', [
            'provider' => 'shiprocket',
        ])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('mode', 'testing');

        $this->actingAs($admin)->postJson('/api/v1/admin/courier-settings/test', [
            'provider' => 'xpressbees_surface',
        ])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('mode', 'testing');

        // 2. Vendor & Admin set product weight & courier_enabled / courier_note
        $heavyProduct = $this->createActiveProductForVendor($vendor, null, 'COURIER-HEAVY-01', 'Solid Sheesham Chest');
        $heavyProduct->update([
            'regular_price' => 1500.00,
            'sale_price' => null,
            'stock_quantity' => 10,
            'weight_grams' => 1500,
            'courier_enabled' => true,
            'courier_note' => 'Bubble wrap & wooden corner guards required',
        ]);

        // Admin toggles courier_enabled & note on another product
        $directProduct = $this->createActiveProductForVendor($vendor, null, 'COURIER-DIRECT-01', 'Giant Heritage Swing');
        $directProduct->update(['regular_price' => 4000.00, 'sale_price' => null, 'stock_quantity' => 5]);
        $this->actingAs($admin)->postJson("/api/v1/admin/products/{$directProduct->id}", [
            'courier_enabled' => false,
            'courier_note' => 'Studio Direct Truck Only — No External Courier',
            'weight_grams' => 12000,
        ])->assertOk()
            ->assertJsonPath('product.courier_enabled', false);

        // 3. Public Product Detail pincode & weight estimator picks lowest rate + includes ₹10 service charge
        $estLocal = $this->postJson('/api/v1/marketplace/shipping-estimate', [
            'product_id' => $heavyProduct->id,
            'pincode' => '452010',
            'quantity' => 1,
        ])->assertOk()
            ->assertJsonPath('courier_enabled', true)
            ->assertJsonPath('lowest_provider', 'xpressbees_surface');

        $estFar = $this->postJson('/api/v1/marketplace/shipping-estimate', [
            'product_id' => $heavyProduct->id,
            'pincode' => '795001',
            'quantity' => 2,
        ])->assertOk();

        $localXbsRate = collect($estLocal->json('rates'))->firstWhere('provider', 'xpressbees_surface');
        $this->assertSame(10.0, (float) $localXbsRate['service_charge']);
        $farXbsCost = collect($estFar->json('rates'))->firstWhere('provider', 'xpressbees_surface')['cost'];
        $this->assertGreaterThan($localXbsRate['cost'], $farXbsCost);

        // 4. Customer Cart selects lowest-charge courier automatically; disabling XpressBees switches recommended to Shiprocket
        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Studio',
            'recipient_name' => 'Rohan Joshi',
            'phone' => '9826012345',
            'address_line_1' => '12 Vijay Nagar',
            'city' => 'New Delhi',
            'state' => 'Delhi',
            'pincode' => '110001',
            'is_default' => true,
        ]);

        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $heavyProduct->id,
            'quantity' => 1,
        ])->assertOk();

        $bothQuote = $this->actingAs($customer)->postJson('/api/v1/customer/shipping-quotes', [
            'address_id' => $address->id,
            'payment_method' => 'cashfree',
        ])->assertOk()
            ->assertJsonPath('pincode', '110001')
            ->assertJsonPath('recommended_courier', 'xpressbees_surface');

        $srCost = (float) collect($bothQuote->json('options'))->firstWhere('code', 'shiprocket')['shipping_cost'];
        $xbsCost = (float) collect($bothQuote->json('options'))->firstWhere('code', 'xpressbees_surface')['shipping_cost'];
        $this->assertLessThan($srCost, $xbsCost);

        // Selecting Shiprocket instead of XpressBees changes shipping cost at checkout cleanly
        $srOrderRes = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cashfree',
            'courier_partner' => 'shiprocket',
        ])->assertCreated();

        $this->assertSame('shiprocket', $srOrderRes->json('order.courier_partner'));
        $this->assertSame($srCost, (float) $srOrderRes->json('order.shipping_total'));

        // Vendor cannot book courier AWB directly (403); Admin handles courier booking & switching cleanly
        $vendorOrderId = $srOrderRes->json('order.vendor_orders.0.id');

        $this->actingAs($vendor->user)->postJson("/api/v1/vendor/orders/{$vendorOrderId}/book-courier", [
            'courier_partner' => 'xpressbees_surface',
            'notes' => 'Packed in corrugated box',
        ])->assertStatus(403);

        $adminBookXbs = $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$vendorOrderId}/book-courier", [
            'courier_partner' => 'xpressbees_surface',
            'notes' => 'Admin booked XpressBees Surface',
        ])->assertOk()
            ->assertJsonPath('shipment.courier_partner', 'xpressbees_surface')
            ->assertJsonPath('shipment.api_mode', 'testing');
        $this->assertStringStartsWith('XBS-', $adminBookXbs->json('shipment.tracking_number'));

        $adminBookRes = $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$vendorOrderId}/book-courier", [
            'courier_partner' => 'shiprocket',
            'notes' => 'Admin booked via Shiprocket API',
        ])->assertOk()
            ->assertJsonPath('shipment.courier_partner', 'shiprocket');
        $this->assertStringStartsWith('SR-', $adminBookRes->json('shipment.tracking_number'));
    }

    public function test_single_and_bulk_product_upload_persist_all_courier_parameters_and_volumetric_weight(): void
    {
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $cat = Category::firstOrFail();

        // 1. Single Product Add persists dead weight, dimensions (L/B/H cm), HSN, dispatch SLA, courier_enabled & note + sanitizes rich HTML description
        $singleRes = $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products', [
            'category_id' => $cat->id,
            'name' => 'Volumetric Macrame Mirror',
            'sku' => 'SINGLE-COUR-01',
            'short_description' => '<p><strong>Handcrafted</strong> 4mm cord mirror</p>',
            'description' => '<p>Authentic handmade piece</p><ul><li>Pure cotton</li></ul><script>alert("xss")</script>',
            'regular_price' => 1800,
            'stock_quantity' => 8,
            'weight_grams' => 600,
            'length_cm' => 50,
            'breadth_cm' => 40,
            'height_cm' => 10,
            'hsn_code' => '7009',
            'estimated_dispatch_days' => 2,
            'shipping_info' => 'Ships pan-India in cushioned box',
            'courier_enabled' => true,
            'courier_note' => 'Fragile mirror — keep upright',
        ])->assertCreated()
            ->assertJsonPath('product.dimensions.length_cm', 50)
            ->assertJsonPath('product.dimensions.breadth_cm', 40)
            ->assertJsonPath('product.dimensions.height_cm', 10)
            ->assertJsonPath('product.hsn_code', '7009')
            ->assertJsonPath('product.courier_enabled', true)
            ->assertJsonPath('product.courier_note', 'Fragile mirror — keep upright');

        $singleProduct = Product::findOrFail($singleRes->json('product.id'));
        $this->assertStringContainsString('<ul><li>Pure cotton</li></ul>', (string) $singleProduct->description);
        $this->assertStringNotContainsString('<script>', (string) $singleProduct->description);
        // Volumetric = (50 * 40 * 10) / 5000 * 1000 = 4000g (> 600g dead weight)
        $this->assertSame(4000.0, app(\App\Services\CourierService::class)->billableProductWeightGrams($singleProduct));

        // 2. Bulk Template Excel (.xlsx) exposes full courier headers
        $tplRes = $this->actingAs($vendor->user)->get('/api/v1/vendor/products/bulk-template?category_id=' . $cat->id)
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $tmpTpl = tempnam(sys_get_temp_dir(), 'tpl_chk_') . '.xlsx';
        file_put_contents($tmpTpl, $tplRes->getContent());
        $parsedTpl = app(\App\Services\ExcelXlsxService::class)->parseWorkbookRows($tmpTpl);
        @unlink($tmpTpl);
        foreach (['length_cm', 'breadth_cm', 'height_cm', 'hsn_code', 'estimated_dispatch_days', 'courier_enabled', 'courier_note', 'shipping_info'] as $expectedCol) {
            $this->assertContains($expectedCol, $parsedTpl['headers']);
        }

        // 3. Bulk Multi-Row Upload persists all courier parameters including courier_enabled yes/no
        $bulkRes = $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products/bulk', [
            'category_id' => $cat->id,
            'items' => [
                [
                    'sku' => 'BULK-COUR-01',
                    'name' => 'Carved Teak Lamp',
                    'regular_price' => 1299,
                    'stock_quantity' => 15,
                    'weight_grams' => 850,
                    'length_cm' => 30,
                    'breadth_cm' => 20,
                    'height_cm' => 15,
                    'hsn_code' => '9405',
                    'estimated_dispatch_days' => 2,
                    'courier_enabled' => 'yes',
                    'courier_note' => 'Shadowfax/XpressBees standard',
                    'shipping_info' => 'Surface & Air Ready',
                ],
                [
                    'sku' => 'BULK-COUR-02',
                    'name' => 'Heritage Standing Jhula',
                    'regular_price' => 14500,
                    'stock_quantity' => 2,
                    'weight_grams' => 5800,
                    'length_cm' => 150,
                    'breadth_cm' => 80,
                    'height_cm' => 90,
                    'hsn_code' => '9403',
                    'estimated_dispatch_days' => 5,
                    'courier_enabled' => 'no',
                    'courier_note' => 'Oversized item — Studio Direct Van Only',
                    'shipping_info' => 'Direct Studio Delivery',
                ],
            ],
        ])->assertCreated()
            ->assertJsonPath('count', 2);

        $p1 = Product::where('client_sku', 'BULK-COUR-01')->firstOrFail();
        $p2 = Product::where('client_sku', 'BULK-COUR-02')->firstOrFail();
        $this->assertTrue($p1->courier_enabled);
        $this->assertSame(30, (int) $p1->dimensions['length_cm']);
        $this->assertSame('9405', $p1->hsn_code);
        $this->assertFalse($p2->courier_enabled);
        $this->assertSame('Oversized item — Studio Direct Van Only', $p2->courier_note);
    }

    public function test_customer_signup_with_address_cancel_order_password_change_and_newsletter(): void
    {
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $product = $this->createActiveProductForVendor($vendor, null, 'SIGNUP-CANCEL-01', 'Turned Rosewood Lamp');
        $product->update(['regular_price' => 1200.0, 'sale_price' => null, 'stock_quantity' => 5]);

        // 0. Underage (<18) is blocked (422) on customer signup without requiring accept_terms
        $minorDob = Carbon::now('Asia/Kolkata')->subYears(17)->toDateString();
        $this->postJson('/api/v1/auth/register/customer', [
            'name' => 'Young Buyer',
            'email' => 'minor@example.com',
            'phone' => '9893011000',
            'date_of_birth' => $minorDob,
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['date_of_birth']);

        $this->postJson('/api/v1/auth/register/vendor', [
            'full_name' => 'Young Vendor',
            'business_name' => 'Young Craft',
            'email' => 'minor.vendor@example.com',
            'mobile_number' => '9893011001',
            'date_of_birth' => $minorDob,
            'accept_terms' => false,
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'business_address' => '1 Road',
            'city' => 'Indore',
            'state' => 'MP',
            'pincode' => '452001',
            'business_type' => 'Proprietorship',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['date_of_birth', 'accept_terms']);

        // 1. Customer Sign Up with 18+ DOB, accepted T&C, delivery address & pincode auto-creates default CustomerAddress
        $regRes = $this->postJson('/api/v1/auth/register/customer', [
            'name' => 'Meera Nair',
            'email' => 'meera.signup@example.com',
            'email_otp' => $this->issueSignupOtpFor('meera.signup@example.com', 'customer_signup'),
            'phone' => '9893011223',
            'date_of_birth' => '1997-08-19',
            'accept_terms' => true,
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'address_line_1' => '45 Palasia Square',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
        ])->assertCreated()
            ->assertJsonPath('user.primary_role', 'customer')
            ->assertJsonPath('user.pincode', '452001')
            ->assertJsonPath('user.date_of_birth', '1997-08-19');

        $token = $regRes->json('token');
        $headers = ['Authorization' => "Bearer {$token}"];

        $addrRes = $this->withHeaders($headers)->getJson('/api/v1/customer/addresses')
            ->assertOk()
            ->assertJsonCount(1, 'addresses')
            ->assertJsonPath('addresses.0.pincode', '452001');

        $addressId = $addrRes->json('addresses.0.id');

        // 2. Customer places COD order using auto-saved signup address, then cancels before dispatch -> stock restored
        $this->withHeaders($headers)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 2,
        ])->assertOk();

        $ordRes = $this->withHeaders($headers)->postJson('/api/v1/customer/checkout', [
            'address_id' => $addressId,
            'payment_method' => 'cod',
            'courier_partner' => 'xpressbees_surface',
        ])->assertCreated();

        $this->assertSame(3, $product->fresh()->stock_quantity);
        $orderId = $ordRes->json('order.id');

        $this->withHeaders($headers)->postJson("/api/v1/customer/orders/{$orderId}/cancel", [
            'reason' => 'Ordered by mistake',
        ])->assertOk()
            ->assertJsonPath('order.order_status', 'cancelled');

        $this->assertSame(5, $product->fresh()->stock_quantity);

        // 3. Change password works cleanly
        $this->withHeaders($headers)->postJson('/api/v1/auth/change-password', [
            'current_password' => 'StrongPass123!',
            'password' => 'UpdatedPass999!',
            'password_confirmation' => 'UpdatedPass999!',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'meera.signup@example.com',
            'password' => 'UpdatedPass999!',
        ])->assertOk();

        // 4. Footer Newsletter Gazette saves CRM lead cleanly
        $this->postJson('/api/v1/marketplace/newsletter', [
            'email' => 'gazette.reader@example.com',
        ])->assertCreated();

        $this->assertDatabaseHas('crm_leads', [
            'owner_scope' => 'admin',
            'source' => 'newsletter',
            'email' => 'gazette.reader@example.com',
        ]);
    }

    public function test_product_single_and_bulk_validation_and_clean_csv_template(): void
    {
        $vendorUser = User::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $cat = Category::firstOrFail();

        // Single add rejects sale_price >= regular_price
        $this->actingAs($vendorUser)->postJson('/api/v1/vendor/products', [
            'category_id' => $cat->id,
            'sku' => 'VAL-SINGLE-01',
            'name' => 'Handwoven Terracotta Planter',
            'regular_price' => 500,
            'sale_price' => 600,
            'stock_quantity' => 10,
            'weight_grams' => 450,
            'length_cm' => 20,
            'breadth_cm' => 20,
            'height_cm' => 15,
        ])->assertStatus(422);

        // Bulk upload rejects sale_price >= regular_price
        $this->actingAs($vendorUser)->postJson('/api/v1/vendor/products/bulk', [
            'category_id' => $cat->id,
            'items' => [
                [
                    'sku' => 'VAL-BULK-01',
                    'name' => 'Carved Rosewood Tray',
                    'regular_price' => 800,
                    'sale_price' => 800,
                    'stock_quantity' => 5,
                    'weight_grams' => 500,
                    'length_cm' => 25,
                    'breadth_cm' => 15,
                    'height_cm' => 8,
                ],
            ],
        ])->assertStatus(422);

        // Excel (.xlsx) template contains clean product packaging notes instead of third-party courier names
        $tplRes = $this->actingAs($vendorUser)->get('/api/v1/vendor/products/bulk-template?category_id=' . $cat->id)
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $tmpTpl2 = tempnam(sys_get_temp_dir(), 'tpl_chk2_') . '.xlsx';
        file_put_contents($tmpTpl2, $tplRes->getContent());
        $parsedTpl2 = app(\App\Services\ExcelXlsxService::class)->parseWorkbookRows($tmpTpl2);
        @unlink($tmpTpl2);
        $notesJoined = implode(' | ', array_map(fn ($r) => (string) ($r['data']['courier_note'] ?? ''), $parsedTpl2['rows']));
        $this->assertStringNotContainsString('Shadowfax', $notesJoined);
        $this->assertStringNotContainsString('XpressBees', $notesJoined);
        $this->assertStringContainsString('Rigid box with foam & corner protection', $notesJoined);
    }

    public function test_platform_price_markup_and_custom_product_platform_price_show_on_website_sale(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();

        $product = $this->createActiveProductForVendor($vendor, null, 'PLAT-PRICE-01', 'Hand-Turned Teak Vase');
        $product->update([
            'regular_price' => 1000.00,
            'sale_price' => 800.00,
            'stock_quantity' => 10,
            'platform_price' => null,
        ]);

        // 1. Admin configures global Platform Price: ₹50 flat + 10% markup
        $this->actingAs($admin)->putJson('/api/v1/admin/settings', [
            'settings' => [
                'platform_price_flat' => '50',
                'platform_price_percent' => '10',
            ],
        ])->assertOk();

        // Storefront detail exposes Platform Sale Price = ₹800 (no inflation above sale_price) and total deductions = ₹70 ship + (₹80 + ₹50) = ₹200
        $this->getJson("/api/v1/marketplace/products/{$product->slug}")
            ->assertOk()
            ->assertJsonPath('product.platform_price_amount', 200)
            ->assertJsonPath('product.vendor_bank_transfer_amount', 600)
            ->assertJsonPath('product.website_sale_price', 800)
            ->assertJsonPath('product.website_regular_price', 1000);

        // Price filter uses platform sale price (₹800)
        $this->getJson('/api/v1/marketplace/products?q=PLAT-PRICE-01&min_price=750&max_price=850')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // 2. Admin overrides platform_price deduction directly on this product to ₹75 -> Bank Transfer = ₹800 - ₹75 = ₹725
        $this->actingAs($admin)->postJson("/api/v1/admin/products/{$product->id}", [
            'platform_price' => 75,
        ])->assertOk()
            ->assertJsonPath('product.website_sale_price', 800)
            ->assertJsonPath('product.vendor_bank_transfer_amount', 725);

        // 3. Cart & COD order use website_sale_price (₹800), deducting ₹75 in VendorOrder.platform_fee -> Bank Transfer = ₹725
        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'recipient_name' => 'Aarav Patel',
            'phone' => '9893012345',
            'address_line_1' => '12 MG Road',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
            'is_default' => true,
        ]);

        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertOk()
            ->assertJsonPath('subtotal', 800);

        $ordRes = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
            'shipping_method' => 'standard',
        ])->assertCreated();

        $this->assertEquals(800.0, (float) $ordRes->json('order.subtotal'));
        $vendorOrder = $ordRes->json('order.vendor_orders.0');
        $this->assertEquals(75.0, (float) $vendorOrder['platform_fee']);
        $this->assertEquals(round((float) $vendorOrder['grand_total'] - 75.0, 2), (float) $vendorOrder['vendor_net_amount']);
    }

    public function test_admin_event_notifies_vendor_and_applies_website_banner_products_and_percent_discount(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendorUser = User::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();

        $product = $this->createActiveProductForVendor($vendor, null, 'DIWALI-EVENT-01', 'Hand-Carved Brass Diya Stand');
        $product->update([
            'regular_price' => 1000.00,
            'sale_price' => null,
            'platform_price' => null,
            'stock_quantity' => 15,
        ]);

        // 1. Admin creates "Diwali Celebration" event with wide banner, poster, description & 20% discount
        $evRes = $this->actingAs($admin)->postJson('/api/v1/admin/events', [
            'title' => 'Diwali Celebration',
            'badge_label' => 'Diwali Celebration',
            'discount_percent' => 20,
            'banner_image_url' => '/images/craft-placeholder.svg',
            'poster_image_url' => '/images/riyansh-logo.png',
            'description' => '<p>Join our <strong>Diwali Celebration</strong> craft showcase!</p>',
            'is_active' => true,
            'notify_vendors' => true,
        ])->assertCreated()
            ->assertJsonPath('event.title', 'Diwali Celebration')
            ->assertJsonPath('event.poster_image', '/images/riyansh-logo.png')
            ->assertJsonPath('event.discount_percent', 20);

        $eventId = $evRes->json('event.id');
        $eventSlug = $evRes->json('event.slug');
        $this->assertGreaterThanOrEqual(1, (int) $evRes->json('notified_vendors'));

        // 2. Vendor receives notification post with event metadata, poster & banner
        Notification::assertSentTo(
            $vendorUser,
            MarketplaceAlertNotification::class,
            fn ($notif) => $notif->category === 'event'
                && ($notif->meta['event_id'] ?? null) === $eventId
                && ($notif->meta['poster_image'] ?? null) === '/images/riyansh-logo.png'
                && (int) ($notif->meta['discount_percent'] ?? 0) === 20
        );

        // 3. Vendor loads events & enrolls product into Diwali Celebration
        $this->actingAs($vendorUser)->getJson('/api/v1/vendor/events')
            ->assertOk()
            ->assertJsonPath('events.0.id', $eventId)
            ->assertJsonPath('events.0.poster_image', '/images/riyansh-logo.png');

        $this->actingAs($vendorUser)->postJson("/api/v1/vendor/events/{$eventId}/join", [
            'product_ids' => [$product->id],
        ])->assertOk()
            ->assertJsonPath('my_product_ids.0', $product->id);

        // 4. Website storefront shows banner, enrolled product & 20% discounted sale price (1000 -> 800)
        $this->getJson('/api/v1/marketplace/home')
            ->assertOk()
            ->assertJsonPath('events.0.slug', $eventSlug)
            ->assertJsonPath('events.0.products_count', 1);

        $this->getJson("/api/v1/marketplace/events/{$eventSlug}")
            ->assertOk()
            ->assertJsonPath('event.title', 'Diwali Celebration')
            ->assertJsonCount(1, 'products.data')
            ->assertJsonPath('products.data.0.sku', 'DIWALI-EVENT-01')
            ->assertJsonPath('products.data.0.website_sale_price', 800)
            ->assertJsonPath('products.data.0.website_regular_price', 1000)
            ->assertJsonPath('products.data.0.active_event.discount_percent', 20);

        // 5. Customer Cart & Checkout honor the 20% event sale price
        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Festive Home',
            'recipient_name' => 'Riya Gupta',
            'phone' => '9893099887',
            'address_line_1' => '18 Vijay Nagar',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452010',
            'is_default' => true,
        ]);

        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertOk()
            ->assertJsonPath('subtotal', 800);

        $ordRes = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
            'shipping_method' => 'standard',
        ])->assertCreated();

        $this->assertEquals(800.0, (float) $ordRes->json('order.subtotal'));
    }

    public function test_admin_only_social_marketing_gemini_ai_poster_and_analytics_flow(): void
    {
        Storage::fake('public');

        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();

        $activeProduct = $this->createActiveProductForVendor($vendor, null, 'SOC-ACTIVE-01', 'Hand-Carved Acacia Bowl');
        $draftProduct = Product::create([
            'vendor_profile_id' => $vendor->id,
            'shop_id' => $vendor->shop->id,
            'category_id' => $activeProduct->category_id,
            'name' => 'Pending Approval Vase',
            'brand_name' => 'RIYANSH LIVING',
            'slug' => 'pending-approval-vase-' . uniqid(),
            'sku' => 'SOC-PENDING-02',
            'regular_price' => 1500,
            'stock_quantity' => 5,
            'weight_grams' => 500,
            'status' => 'pending_approval',
        ]);

        // 1. Vendor and Customer are blocked (403) from Admin Social endpoints; vendor routes removed (404)
        $this->actingAs($vendor->user)->getJson('/api/v1/admin/social/products')->assertStatus(403);
        $this->actingAs($customer)->getJson('/api/v1/admin/social/products')->assertStatus(403);
        $this->actingAs($vendor->user)->getJson('/api/v1/vendor/social/products')->assertStatus(404);

        // 2. Admin sees only published active products & cannot promote pending products
        $this->actingAs($admin)->getJson('/api/v1/admin/social/products')
            ->assertOk()
            ->assertJsonMissing(['sku' => 'SOC-PENDING-02'])
            ->assertJsonFragment(['sku' => 'SOC-ACTIVE-01']);

        $this->actingAs($admin)->postJson('/api/v1/admin/social/ai/generate', [
            'product_id' => $draftProduct->id,
        ])->assertStatus(422);

        // 3. Admin configures Gemini API key & tests Gemini AI + Ollama + fallback
        $this->actingAs($admin)->putJson('/api/v1/admin/social/ai-settings', [
            'preferred_provider' => 'gemini',
            'gemini_enabled' => true,
            'gemini_api_key' => 'AIzaFakeGeminiSecretKey1234',
            'gemini_model' => 'gemini-2.5-flash',
            'ollama_enabled' => false,
        ])->assertOk()
            ->assertJsonPath('ai_settings.has_gemini_key', true)
            ->assertJsonPath('ai_settings.gemini_key_preview', '••••••••1234');

        // Raw Gemini API key must never leak in GET response
        $getCfg = $this->actingAs($admin)->getJson('/api/v1/admin/social/ai-settings')->assertOk();
        $this->assertStringNotContainsString('AIzaFakeGeminiSecretKey1234', $getCfg->getContent());

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'title' => 'Gemini Bowl Showcase',
                                'caption_en' => 'Curated by Admin: Hand-Carved Acacia Bowl now live.',
                                'caption_hi' => 'हाथ से तराशा हुआ अकेशिया बाउल अब RIYANSH LIVING पर।',
                                'description' => 'Handcrafted Acacia bowl.',
                                'hashtags' => '#RiyanshLiving #GeminiAI',
                                'video_script' => '[0-5s] Close up hardwood finish.',
                                'cta_text' => 'Buy Now',
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
            '127.0.0.1:11434/api/generate' => Http::response([
                'response' => json_encode([
                    'title' => 'Ollama Bowl Showcase',
                    'caption_en' => 'Ollama caption.',
                    'caption_hi' => 'हिंदी कैप्शन',
                    'description' => 'Desc',
                    'hashtags' => '#RiyanshLiving',
                    'video_script' => 'Script',
                    'cta_text' => 'Shop Now',
                ]),
            ], 200),
        ]);

        // Test Gemini connection & generation
        $this->actingAs($admin)->postJson('/api/v1/admin/social/ai-settings/test', [])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->actingAs($admin)->postJson('/api/v1/admin/social/ai/generate', [
            'product_id' => $activeProduct->id,
            'tone' => 'warm',
            'platform_focus' => 'instagram',
            'ai_provider' => 'gemini',
        ])->assertOk()
            ->assertJsonPath('ai_provider', 'gemini')
            ->assertJsonPath('title', 'Gemini Bowl Showcase');

        // Local Ollama override + Template fallback also work cleanly
        $this->actingAs($admin)->putJson('/api/v1/admin/social/ai-settings', [
            'ollama_enabled' => true,
            'ollama_url' => 'http://127.0.0.1:11434',
        ])->assertOk();

        $this->actingAs($admin)->postJson('/api/v1/admin/social/ai/generate', [
            'product_id' => $activeProduct->id,
            'ai_provider' => 'ollama',
        ])->assertOk()
            ->assertJsonPath('ai_provider', 'ollama');

        $this->actingAs($admin)->postJson('/api/v1/admin/social/ai/generate', [
            'product_id' => $activeProduct->id,
            'ai_provider' => 'template',
        ])->assertOk()
            ->assertJsonPath('ai_provider', 'template')
            ->assertJsonStructure(['title', 'caption_en', 'caption_hi', 'hashtags', 'video_script']);

        // 4. Upload generated PNG promotional poster
        $posterFile = UploadedFile::fake()->image('poster.png', 1080, 1080);
        $mediaRes = $this->actingAs($admin)->post('/api/v1/admin/social/media', [
            'product_id' => $activeProduct->id,
            'media_type' => 'poster_image',
            'template_key' => 'royal_heritage',
            'format' => '1080x1080',
            'file' => $posterFile,
        ])->assertCreated()
            ->assertJsonPath('media.media_type', 'poster_image');

        $mediaId = $mediaRes->json('media.id');

        // 5. Admin publishes promotional post across free channels
        $postRes = $this->actingAs($admin)->postJson('/api/v1/admin/social/posts', [
            'product_id' => $activeProduct->id,
            'title' => 'Showcase: Acacia Bowl',
            'caption_en' => 'Handcrafted wood decor.',
            'caption_hi' => 'हस्तनिर्मित सजावट।',
            'hashtags' => '#RiyanshLiving',
            'platforms' => ['facebook', 'whatsapp', 'x'],
            'publish_mode' => 'publish_now',
            'media_id' => $mediaId,
        ])->assertCreated()
            ->assertJsonPath('post.status', 'published');

        $shareToken = $postRes->json('post.share_token');
        $this->assertNotEmpty($shareToken);

        // 6. Tracked share link click logs click analytics & redirects to actual product page
        $clickRes = $this->get("/s/{$shareToken}?p=whatsapp");
        $clickRes->assertStatus(302);
        $location = (string) $clickRes->headers->get('Location');
        $this->assertStringContainsString("/products/{$activeProduct->slug}", $location);
        $this->assertStringContainsString('utm_medium=whatsapp', $location);

        // 7. Admin analytics counts shares (3), clicks (1), and keeps ecommerce orders separate
        $this->actingAs($admin)->getJson('/api/v1/admin/social/analytics')
            ->assertOk()
            ->assertJsonPath('summary.total_shares', 3)
            ->assertJsonPath('summary.total_clicks', 1)
            ->assertJsonPath('summary.total_posts', 1)
            ->assertJsonStructure([
                'platform_breakdown',
                'most_shared_products',
                'ecommerce_orders_separate' => ['paid_orders_count', 'paid_gross_sales', 'disclaimer'],
            ]);
    }

    public function test_admin_social_oauth_encrypted_tokens_publish_and_disconnect(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $product = $this->createActiveProductForVendor($vendor, null, 'SOC-OAUTH-01', 'Brass Mandala Lamp');

        config()->set('services.meta.client_id', '');
        config()->set('services.meta.client_secret', '');
        $this->actingAs($admin)->getJson('/api/v1/admin/social/oauth/meta/authorize')
            ->assertStatus(422);

        config()->set('services.meta.client_id', 'meta-test-app-id');
        config()->set('services.meta.client_secret', 'meta-test-secret');

        $authRes = $this->actingAs($admin)->getJson('/api/v1/admin/social/oauth/meta/authorize')
            ->assertOk();
        $authUrl = (string) $authRes->json('url');
        $this->assertStringContainsString('facebook.com', $authUrl);

        parse_str((string) parse_url($authUrl, PHP_URL_QUERY), $queryParams);
        $state = $queryParams['state'] ?? '';
        $this->assertNotEmpty($state);

        Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => Http::response([
                'access_token' => 'user-meta-token-123',
                'expires_in' => 5184000,
            ], 200),
            'graph.facebook.com/*/me/accounts*' => Http::response([
                'data' => [
                    [
                        'id' => '9988776655',
                        'name' => 'Riyansh Living Official Page',
                        'access_token' => 'super-secret-page-token-xyz',
                        'instagram_business_account' => [
                            'id' => '17841400001',
                            'username' => 'riyanshlivingofficial',
                            'name' => 'Riyansh Official IG',
                        ],
                    ],
                ],
            ], 200),
            'graph.facebook.com/*/9988776655/feed' => Http::response([
                'id' => '9988776655_100200300',
            ], 200),
        ]);

        $this->getJson('/api/v1/admin/social/oauth/meta/callback?' . http_build_query([
            'code' => 'mock-oauth-code',
            'state' => $state,
        ]))->assertOk()
            ->assertJsonPath('ok', true);

        $fbAcc = SocialAccount::where('user_id', $admin->id)
            ->where('platform', 'facebook')
            ->firstOrFail();

        $rawEncrypted = DB::table('social_accounts')->where('id', $fbAcc->id)->value('access_token');
        $this->assertNotSame('super-secret-page-token-xyz', $rawEncrypted);
        $this->assertSame('super-secret-page-token-xyz', $fbAcc->access_token);

        $accListRes = $this->actingAs($admin)->getJson('/api/v1/admin/social/accounts')->assertOk();
        $this->assertStringNotContainsString('super-secret-page-token-xyz', $accListRes->getContent());

        $pubRes = $this->actingAs($admin)->postJson('/api/v1/admin/social/posts', [
            'product_id' => $product->id,
            'title' => 'Mandala Lamp Launch',
            'caption_en' => 'Warm brass craft now live!',
            'platforms' => ['facebook'],
            'publish_mode' => 'publish_now',
        ])->assertCreated()
            ->assertJsonPath('platform_results.0.publish_mode', 'oauth_api')
            ->assertJsonPath('platform_results.0.publish_status', 'published')
            ->assertJsonPath('platform_results.0.external_post_id', '9988776655_100200300');

        $this->assertStringContainsString('facebook.com/9988776655_100200300', (string) $pubRes->json('platform_results.0.external_post_url'));

        $this->actingAs($admin)->deleteJson("/api/v1/admin/social/accounts/{$fbAcc->id}")
            ->assertOk()
            ->assertJsonPath('account.status', 'disconnected');

        $this->assertNull(DB::table('social_accounts')->where('id', $fbAcc->id)->value('access_token'));
    }

    public function test_admin_social_video_upload_and_ffmpeg_graceful_handling(): void
    {
        Storage::fake('public');

        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $product = $this->createActiveProductForVendor($vendor, null, 'SOC-VID-01', 'Macrame Swing Chair');

        $videoFile = UploadedFile::fake()->create('reel.mp4', 256, 'video/mp4');
        $this->actingAs($admin)->post('/api/v1/admin/social/media', [
            'product_id' => $product->id,
            'media_type' => 'promo_video',
            'format' => '9:16',
            'file' => $videoFile,
        ])->assertCreated()
            ->assertJsonPath('media.media_type', 'promo_video');

        config()->set('services.social_media.ffmpeg_binary', 'nonexistent-ffmpeg-binary-check');
        $this->actingAs($admin)->postJson('/api/v1/admin/social/video/synthesize', [
            'product_id' => $product->id,
            'aspect' => '9:16',
        ])->assertStatus(422)
            ->assertJsonPath('reason', 'ffmpeg_unavailable');
    }

    public function test_returned_shipped_order_deducts_forward_return_shipping_with_gst_code_from_vendor_payout(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();

        $product = $this->createActiveProductForVendor($vendor, null, 'RET-GST-01', 'Hand-Turned Brass Thali');
        $product->update([
            'regular_price' => 1000.0,
            'sale_price' => null,
            'stock_quantity' => 10,
        ]);

        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'recipient_name' => 'Dev Sharma',
            'phone' => '9876543210',
            'address_line_1' => '22 Rajwada',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
            'is_default' => true,
        ]);

        // Order 1: Delivered order (shipping 60 => vendor_net_amount = 1060.00)
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertOk();

        $ord1Res = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
            'shipping_method' => 'standard',
        ])->assertCreated();
        $vo1Id = (int) $ord1Res->json('order.vendor_orders.0.id');

        $this->actingAs($vendor->user)->patchJson("/api/v1/vendor/orders/{$vo1Id}/status", [
            'status' => 'processing',
        ])->assertOk();
        $this->actingAs($admin)->postJson('/api/v1/admin/orders/bulk-action', [
            'vendor_order_ids' => [$vo1Id],
            'action' => 'delivered',
        ])->assertOk();

        // Order 2: Shipped then customer requests return & Admin marks returned
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertOk();

        $ord2Res = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
            'shipping_method' => 'standard',
        ])->assertCreated();
        $vo2Id = (int) $ord2Res->json('order.vendor_orders.0.id');

        $this->actingAs($admin)->postJson('/api/v1/admin/orders/bulk-action', [
            'vendor_order_ids' => [$vo2Id],
            'action' => 'shipped',
        ])->assertOk();

        $this->actingAs($customer)->postJson("/api/v1/customer/orders/{$vo2Id}/return-request", [
            'reason' => 'Damaged in transit',
        ])->assertOk();

        $retRes = $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$vo2Id}/mark-returned", [
            'reason' => 'Returned after dispatch',
        ])->assertOk()
            ->assertJsonPath('vendor_order.status', 'returned')
            ->assertJsonPath('vendor_order.return_gst_sac_code', '996511');

        // Fixed Return Deduction ₹157.00 (Forward ₹70.00 + Reverse ₹63.05 + 18% GST ₹23.95) deducted from vendor payout
        $this->assertEquals(70.0, (float) $retRes->json('vendor_order.return_forward_shipping'));
        $this->assertEquals(63.05, (float) $retRes->json('vendor_order.return_reverse_shipping'));
        $this->assertEquals(23.95, (float) $retRes->json('vendor_order.return_gst_amount'));
        $this->assertEquals(157.0, (float) $retRes->json('vendor_order.return_payout_deduction'));

        // Vendor payout balance reflects delivered ₹930.00 (1000 minus 70 shipping) minus fixed ₹157.00 = ₹773.00
        $payoutRes = $this->actingAs($vendor->user)->getJson('/api/v1/vendor/payouts')
            ->assertOk();
        $this->assertEquals(930.0, (float) $payoutRes->json('delivered_earned'));
        $this->assertEquals(157.0, (float) $payoutRes->json('return_deductions'));
        $this->assertEquals(773.0, (float) $payoutRes->json('available_balance'));

        // Requesting more than net available ₹773.00 fails with 422; exact ₹773.00 succeeds
        $this->actingAs($vendor->user)->postJson('/api/v1/vendor/payouts', [
            'amount' => 800,
            'payout_method' => 'bank_transfer',
        ])->assertStatus(422);

        $this->actingAs($vendor->user)->postJson('/api/v1/vendor/payouts', [
            'amount' => 773.0,
            'payout_method' => 'bank_transfer',
        ])->assertCreated();
    }

    public function test_vendor_inventory_returns_and_admin_rto_management_workflow(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();

        $product = $this->createActiveProductForVendor($vendor, null, 'INV-RTO-01', 'Hand-Carved Teak Lamp');
        $product->update([
            'regular_price' => 1200.0,
            'sale_price' => null,
            'stock_quantity' => 3,
        ]);

        // 1. Vendor Inventory shows low stock & updates stock cleanly (0 => out_of_stock, 10 => active)
        $this->actingAs($vendor->user)->getJson('/api/v1/vendor/inventory?stock_filter=low_stock')
            ->assertOk()
            ->assertJsonPath('summary.low_stock', 1)
            ->assertJsonFragment(['sku' => 'INV-RTO-01']);

        $this->actingAs($vendor->user)->patchJson("/api/v1/vendor/inventory/{$product->id}", [
            'stock_quantity' => 0,
        ])->assertOk()
            ->assertJsonPath('product.status', 'out_of_stock');

        $this->actingAs($vendor->user)->patchJson("/api/v1/vendor/inventory/{$product->id}", [
            'stock_quantity' => 10,
        ])->assertOk()
            ->assertJsonPath('product.status', 'active')
            ->assertJsonPath('product.stock_quantity', 10);

        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'recipient_name' => 'Karan Malhotra',
            'phone' => '9876500111',
            'address_line_1' => '15 Race Course Road',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
            'is_default' => true,
        ]);

        // 2. Place shipped order (stock becomes 9), mark RTO with custom reverse ₹80 + restock_inventory = true
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertOk();

        $ordRes = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
            'shipping_method' => 'standard',
        ])->assertCreated();
        $voId = (int) $ordRes->json('order.vendor_orders.0.id');
        $this->assertSame(9, (int) $product->fresh()->stock_quantity);

        $this->actingAs($vendor->user)->patchJson("/api/v1/vendor/orders/{$voId}/status", [
            'status' => 'processing',
        ])->assertOk();
        $this->actingAs($admin)->postJson('/api/v1/admin/orders/bulk-action', [
            'vendor_order_ids' => [$voId],
            'action' => 'shipped',
        ])->assertOk();

        // Admin marks order as RTO with ₹80 reverse shipping, AWB & restock
        $rtoRes = $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$voId}/mark-rto", [
            'status' => 'rto',
            'return_type' => 'rto',
            'return_reverse_shipping' => 80,
            'return_courier_name' => 'XpressBees Surface',
            'return_awb' => 'RTO-AWB-999',
            'reason' => 'Customer unavailable after 3 attempts',
            'restock_inventory' => true,
        ])->assertOk()
            ->assertJsonPath('vendor_order.status', 'rto')
            ->assertJsonPath('vendor_order.return_type', 'rto')
            ->assertJsonPath('vendor_order.return_awb', 'RTO-AWB-999')
            ->assertJsonPath('vendor_order.restock_inventory', true);

        // Custom reverse ₹80 override: Forward 70 + Reverse 80 = 150 + 18% GST (27.00) = 177.00
        $this->assertEquals(177.0, (float) $rtoRes->json('vendor_order.return_payout_deduction'));
        // Restocked back to 10!
        $this->assertSame(10, (int) $product->fresh()->stock_quantity);

        // 3. Admin & Vendor Returns tabs both reflect RTO count & deduction
        $this->actingAs($admin)->getJson('/api/v1/admin/returns?scope=rto')
            ->assertOk()
            ->assertJsonPath('summary.rto_count', 1)
            ->assertJsonPath('summary.total_payout_deductions', 177);

        $this->actingAs($vendor->user)->getJson('/api/v1/vendor/returns?status=rto')
            ->assertOk()
            ->assertJsonPath('summary.rto', 1)
            ->assertJsonPath('summary.total_deductions', 177);

        // 4. Customer Return request can also be rejected cleanly by Admin
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertOk();
        $ord2Res = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
            'shipping_method' => 'standard',
        ])->assertCreated();
        $vo2Id = (int) $ord2Res->json('order.vendor_orders.0.id');

        $this->actingAs($admin)->postJson('/api/v1/admin/orders/bulk-action', [
            'vendor_order_ids' => [$vo2Id],
            'action' => 'delivered',
        ])->assertOk();
        $this->actingAs($customer)->postJson("/api/v1/customer/orders/{$vo2Id}/return-request", ['reason' => 'Changed mind'])->assertOk();
        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$vo2Id}/reject-return", [
            'admin_return_notes' => 'Delivered sealed and intact as ordered.',
        ])->assertOk()
            ->assertJsonPath('vendor_order.status', 'delivered');
    }

    public function test_checkbox_bulk_operations_for_products_and_orders_work_with_vendor_isolation(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();

        // Create a second isolated vendor to prove Vendor A cannot bulk-edit Vendor B's records
        $otherUser = User::create([
            'name' => 'Other Maker',
            'email' => 'othermaker@riyanshliving.com',
            'password' => bcrypt('Secret@123'),
            'status' => 'active',
        ]);
        $vendorRoleId = DB::table('roles')->where('name', 'vendor')->value('id');
        $otherUser->roles()->sync([$vendorRoleId]);

        $otherVendor = VendorProfile::create([
            'user_id' => $otherUser->id,
            'vendor_code' => 'RL-VND-9999',
            'full_name' => 'Other Maker',
            'email' => 'othermaker@riyanshliving.com',
            'mobile_number' => '9811112222',
            'business_name' => 'Other Craft Studio',
            'business_type' => 'Proprietorship',
            'business_address' => '99 Heritage Lane, Bhopal',
            'city' => 'Bhopal',
            'state' => 'Madhya Pradesh',
            'pincode' => '462001',
            'approval_status' => 'approved',
        ]);
        Shop::create([
            'vendor_profile_id' => $otherVendor->id,
            'name' => 'Other Craft Studio Shop',
            'slug' => 'other-craft-studio-shop',
            'city' => 'Bhopal',
            'state' => 'Madhya Pradesh',
            'pincode' => '462001',
            'status' => 'active',
        ]);

        $p1 = $this->createActiveProductForVendor($vendor, null, 'BULK-PRD-01', 'Bulk Brass Lantern');
        $p2 = $this->createActiveProductForVendor($vendor, null, 'BULK-PRD-02', 'Bulk Terracotta Planter');
        $pPending = $this->createActiveProductForVendor($vendor, null, 'BULK-PRD-03', 'Bulk Unapproved Bowl');
        $pPending->update(['status' => 'pending_approval']);

        $otherProd = $this->createActiveProductForVendor($otherVendor, null, 'OTHER-VND-01', 'Other Vendor Vase');

        // 1. Vendor Bulk Products: pause, resume (skips pending_approval!), set_stock, and vendor isolation
        $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products/bulk-action', [
            'product_ids' => [$p1->id, $p2->id, $otherProd->id],
            'action' => 'pause',
        ])->assertOk()
            ->assertJsonPath('updated_count', 2);

        $this->assertSame('paused', $p1->fresh()->status);
        $this->assertSame('paused', $p2->fresh()->status);
        $this->assertSame('active', $otherProd->fresh()->status); // untouched by Vendor A

        // Vendor trying to bulk-action ONLY another vendor's product gets 404
        $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products/bulk-action', [
            'product_ids' => [$otherProd->id],
            'action' => 'delete',
        ])->assertStatus(404);

        // Resume: p1 & p2 resume to active, pPending is skipped cleanly
        $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products/bulk-action', [
            'product_ids' => [$p1->id, $p2->id, $pPending->id],
            'action' => 'resume',
        ])->assertOk()
            ->assertJsonPath('updated_count', 2)
            ->assertJsonPath('skipped_count', 1);

        // Bulk set_stock to 0 sets out_of_stock, then set_stock to 12 restores active
        $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products/bulk-action', [
            'product_ids' => [$p1->id, $p2->id],
            'action' => 'set_stock',
            'stock_quantity' => 0,
        ])->assertOk();
        $this->assertSame('out_of_stock', $p1->fresh()->status);

        $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products/bulk-action', [
            'product_ids' => [$p1->id, $p2->id],
            'action' => 'set_stock',
            'stock_quantity' => 12,
        ])->assertOk();
        $this->assertSame('active', $p1->fresh()->status);
        $this->assertSame(12, (int) $p2->fresh()->stock_quantity);

        // 2. Admin Bulk Products: approve pending, pause, delete
        $this->actingAs($admin)->postJson('/api/v1/admin/products/bulk-action', [
            'product_ids' => [$pPending->id],
            'action' => 'approve',
        ])->assertOk()
            ->assertJsonPath('updated_count', 1);
        $this->assertSame('active', $pPending->fresh()->status);

        // 3. Checkout 2 separate orders & test Vendor + Admin Bulk Order Checkbox Actions
        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Studio',
            'recipient_name' => 'Meera Verma',
            'phone' => '9876500222',
            'address_line_1' => '22 Vijay Nagar',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452010',
            'is_default' => true,
        ]);

        $this->actingAs($customer)->postJson('/api/v1/customer/cart', ['product_id' => $p1->id, 'quantity' => 1])->assertOk();
        $o1Res = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
            'shipping_method' => 'standard',
        ])->assertCreated();
        $order1Id = (int) $o1Res->json('order.id');
        $vo1Id = (int) $o1Res->json('order.vendor_orders.0.id');

        $this->actingAs($customer)->postJson('/api/v1/customer/cart', ['product_id' => $p2->id, 'quantity' => 1])->assertOk();
        $o2Res = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
            'shipping_method' => 'standard',
        ])->assertCreated();
        $order2Id = (int) $o2Res->json('order.id');
        $vo2Id = (int) $o2Res->json('order.vendor_orders.0.id');

        // Vendor bulk accepts and marks both sub-orders Ready to Pick; vendor bulk shipping fails (403)
        $this->actingAs($vendor->user)->postJson('/api/v1/vendor/orders/bulk-action', [
            'vendor_order_ids' => [$vo1Id, $vo2Id],
            'status' => 'confirmed',
        ])->assertOk()
            ->assertJsonPath('updated_count', 2);

        $this->actingAs($vendor->user)->postJson('/api/v1/vendor/orders/bulk-action', [
            'vendor_order_ids' => [$vo1Id, $vo2Id],
            'status' => 'processing',
        ])->assertOk()
            ->assertJsonPath('updated_count', 2);

        $this->assertSame('processing', VendorOrder::findOrFail($vo1Id)->status);
        $this->assertSame('packed', VendorOrder::findOrFail($vo2Id)->shipment->status);

        $this->actingAs($vendor->user)->postJson('/api/v1/vendor/orders/bulk-action', [
            'vendor_order_ids' => [$vo1Id, $vo2Id],
            'status' => 'shipped',
        ])->assertStatus(403);

        // Vendor isolation on bulk orders: otherVendor cannot bulk modify Vendor A's orders
        $this->actingAs($otherUser)->postJson('/api/v1/vendor/orders/bulk-action', [
            'vendor_order_ids' => [$vo1Id],
            'status' => 'confirmed',
        ])->assertStatus(404);

        // Admin bulk marks both main orders RTO via order_ids & verifies payout deductions + restock
        $adminBulkRes = $this->actingAs($admin)->postJson('/api/v1/admin/orders/bulk-action', [
            'order_ids' => [$order1Id, $order2Id],
            'action' => 'rto',
            'restock_inventory' => true,
        ])->assertOk()
            ->assertJsonPath('updated_count', 2);

        $this->assertGreaterThan(0, (float) $adminBulkRes->json('total_deduction'));
        $this->assertSame('rto', VendorOrder::findOrFail($vo1Id)->status);
        $this->assertSame('996511', VendorOrder::findOrFail($vo2Id)->return_gst_sac_code);
        $this->assertSame(12, (int) $p1->fresh()->stock_quantity);
        $this->assertSame(12, (int) $p2->fresh()->stock_quantity);

        // Admin bulk delete selected products
        $this->actingAs($admin)->postJson('/api/v1/admin/products/bulk-action', [
            'product_ids' => [$pPending->id],
            'action' => 'delete',
        ])->assertOk()
            ->assertJsonPath('updated_count', 1);
        $this->assertNull(Product::find($pPending->id));
    }

    public function test_phase_one_forgot_password_variants_and_public_track_order(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();
        $category = Category::firstOrFail();

        // 1. Forgot Password & Reset Password Flow
        $forgotRes = $this->postJson('/api/v1/auth/forgot-password', [
            'identifier' => $customer->email,
        ])->assertOk();
        $resetCode = (string) $forgotRes->json('dev_reset_code');
        $this->assertNotEmpty($resetCode);

        // Wrong code fails
        $this->postJson('/api/v1/auth/reset-password', [
            'identifier' => $customer->email,
            'token' => '000000',
            'password' => 'NewSecret@123',
            'password_confirmation' => 'NewSecret@123',
        ])->assertStatus(422);

        // Correct code succeeds
        $this->postJson('/api/v1/auth/reset-password', [
            'identifier' => $customer->email,
            'token' => $resetCode,
            'password' => 'NewSecret@123',
            'password_confirmation' => 'NewSecret@123',
        ])->assertOk();

        // Old password fails, new password signs in
        $this->postJson('/api/v1/auth/login', [
            'email' => $customer->email,
            'password' => 'Password@123',
        ])->assertStatus(401);

        $this->postJson('/api/v1/auth/login', [
            'email' => $customer->email,
            'password' => 'NewSecret@123',
        ])->assertOk();

        // 2. Vendor Product Variant Builder Create + Sync Update
        $createRes = $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products', [
            'category_id' => $category->id,
            'name' => 'Handcrafted Macrame Curtain',
            'sku' => 'VAR-MAC-01',
            'regular_price' => 1800,
            'sale_price' => 1499,
            'stock_quantity' => 20,
            'weight_grams' => 600,
            'length_cm' => 30,
            'breadth_cm' => 25,
            'height_cm' => 12,
            'variants' => [
                ['name' => '12-inch Natural', 'sku_suffix' => '-12NAT', 'price_adjustment' => 0, 'stock_quantity' => 10, 'is_active' => true],
                ['name' => '18-inch Walnut', 'sku_suffix' => '-18WAL', 'price_adjustment' => 250, 'stock_quantity' => 8, 'is_active' => true],
            ],
        ])->assertCreated();

        $prodId = (int) $createRes->json('product.id');
        $variants = $createRes->json('product.variants');
        $this->assertCount(2, $variants);
        $firstVarId = (int) $variants[0]['id'];

        // Approve product
        $this->actingAs($admin)->postJson("/api/v1/admin/products/{$prodId}/approve")->assertOk();

        // Sync variants: keep & edit first, drop second, add Pack of 2
        $updateRes = $this->actingAs($vendor->user)->postJson("/api/v1/vendor/products/{$prodId}", [
            'sync_variants' => true,
            'variants' => [
                ['id' => $firstVarId, 'name' => '12-inch Ivory', 'sku_suffix' => '-12IVR', 'price_adjustment' => 50, 'stock_quantity' => 15, 'is_active' => true],
                ['name' => 'Pack of 2', 'sku_suffix' => '-PK2', 'price_adjustment' => 700, 'stock_quantity' => 5, 'is_active' => true],
            ],
        ])->assertOk();

        $updatedVars = $updateRes->json('product.variants');
        $this->assertCount(2, $updatedVars);
        $this->assertSame('12-inch Ivory', $updatedVars[0]['name']);
        $this->assertSame('Pack of 2', $updatedVars[1]['name']);

        // 3. Public Track Order by Order # + Pincode and by AWB + Phone
        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'recipient_name' => 'Riya Singh',
            'phone' => '9826099887',
            'address_line_1' => '112 Palasia',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
            'is_default' => true,
        ]);

        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $prodId,
            'product_variant_id' => $updatedVars[1]['id'],
            'quantity' => 1,
        ])->assertOk();

        $chk = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
            'shipping_method' => 'standard',
        ])->assertCreated();

        $orderNo = (string) $chk->json('order.order_number');
        $voId = (int) $chk->json('order.vendor_orders.0.id');

        $this->actingAs($vendor->user)->patchJson("/api/v1/vendor/orders/{$voId}/status", [
            'status' => 'confirmed',
        ])->assertOk();
        $this->actingAs($vendor->user)->patchJson("/api/v1/vendor/orders/{$voId}/status", [
            'status' => 'processing',
        ])->assertOk();

        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$voId}/shipment", [
            'courier_name' => 'Delhivery',
            'tracking_number' => 'DLV-TRACK-8899',
            'status' => 'in_transit',
            'location' => 'Indore Hub',
        ])->assertOk();

        // Wrong verification fails cleanly with 403
        $this->postJson('/api/v1/marketplace/track-order', [
            'order_number' => $orderNo,
            'verify' => '110001',
        ])->assertStatus(403);

        // Verify by Order # + Pincode works publicly without auth
        $this->postJson('/api/v1/marketplace/track-order', [
            'order_number' => $orderNo,
            'verify' => '452001',
        ])->assertOk()
            ->assertJsonPath('order.order_number', $orderNo)
            ->assertJsonPath('order.shipments.0.courier_name', 'Delhivery')
            ->assertJsonPath('order.shipments.0.tracking_number', 'DLV-TRACK-8899')
            ->assertJsonPath('order.shipments.0.items.0.variant_name', 'Pack of 2');

        // Verify by Tracking AWB + Phone works cleanly too
        $this->postJson('/api/v1/marketplace/track-order', [
            'order_number' => 'DLV-TRACK-8899',
            'verify' => '9826099887',
        ])->assertOk()
            ->assertJsonPath('order.order_number', $orderNo);
    }

    public function test_phase_two_guest_checkout_cod_risk_guard_otp_and_combo_bundle(): void
    {
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();

        $p1 = $this->createActiveProductForVendor($vendor, null, 'PH2-MAIN-01', 'Handwoven Jute Rug');
        $p1->update(['regular_price' => 1400, 'sale_price' => 1200, 'stock_quantity' => 20]);

        $p2 = $this->createActiveProductForVendor($vendor, null, 'PH2-COMP-02', 'Teak Wooden Coaster Set');
        $p2->update(['regular_price' => 800, 'sale_price' => 600, 'stock_quantity' => 20]);

        // 1. Product detail includes curated combo bundle_suggestions
        $detail = $this->getJson("/api/v1/marketplace/products/{$p1->slug}")->assertOk();
        $this->assertNotEmpty($detail->json('bundle_suggestions.items'));

        // 2. Guest shipping quote works publicly without authentication
        $this->postJson('/api/v1/marketplace/guest-shipping-quotes', [
            'items' => [['product_id' => $p1->id, 'quantity' => 1]],
            'pincode' => '452001',
            'payment_method' => 'cod',
        ])->assertOk()
            ->assertJsonPath('pincode', '452001')
            ->assertJsonPath('cod_risk.cod_allowed', true);

        // 3. Guest checkout rejects underage & existing registered user (409)
        $this->postJson('/api/v1/marketplace/guest-checkout', [
            'name' => 'Young Buyer',
            'email' => 'youngguest@example.com',
            'phone' => '9876511100',
            'dob' => Carbon::now('Asia/Kolkata')->subYears(15)->toDateString(),
            'accepted_terms' => true,
            'address_line_1' => '10 MG Road',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
            'payment_method' => 'cod',
            'items' => [['product_id' => $p1->id, 'quantity' => 1]],
        ])->assertStatus(422);

        $this->postJson('/api/v1/marketplace/guest-checkout', [
            'name' => 'Duplicate Customer',
            'email' => $customer->email,
            'phone' => '9876511101',
            'dob' => '1992-05-10',
            'accepted_terms' => true,
            'address_line_1' => '10 MG Road',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
            'payment_method' => 'cod',
            'items' => [['product_id' => $p1->id, 'quantity' => 1]],
        ])->assertStatus(409)
            ->assertJsonPath('requires_login', true);

        // 4. Valid guest checkout under COD OTP threshold succeeds and returns token
        $guestRes = $this->postJson('/api/v1/marketplace/guest-checkout', [
            'name' => 'Guest Patron',
            'email' => 'guestpatron@example.com',
            'phone' => '9876544332',
            'dob' => '1990-04-15',
            'accepted_terms' => true,
            'address_line_1' => '45 Sapna Sangeeta',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
            'payment_method' => 'cod',
            'items' => [['product_id' => $p1->id, 'quantity' => 1]],
        ])->assertCreated()
            ->assertJsonPath('auto_created', true);

        $this->assertNotEmpty($guestRes->json('token'));
        $this->assertSame(19, (int) $p1->fresh()->stock_quantity);

        // 5. High-value COD (>= ₹3000) requires 6-digit COD OTP
        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'recipient_name' => 'Aarav Sharma',
            'phone' => '9826011223',
            'address_line_1' => '22 Vijay Nagar',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452010',
            'is_default' => true,
        ]);

        // Bulk add combo bundle items (qty 3 * 1200 + 600 = ₹4200 >= ₹3000 threshold)
        $this->actingAs($customer)->postJson('/api/v1/customer/cart/bulk', [
            'items' => [
                ['product_id' => $p1->id, 'quantity' => 3],
                ['product_id' => $p2->id, 'quantity' => 1],
            ],
        ])->assertOk();

        // Missing COD OTP fails cleanly with 422
        $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
        ])->assertStatus(422);

        $otpRes = $this->actingAs($customer)->postJson('/api/v1/marketplace/cod-otp', [
            'identifier' => $customer->email,
        ])->assertOk();
        $codOtp = (string) $otpRes->json('dev_cod_otp');

        $ordHigh = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
            'cod_otp' => $codOtp,
        ])->assertCreated();

        // 6. RTO Risk Guard blocks COD after >= 2 RTO orders on account, while Prepaid still works
        $voHighId = (int) $ordHigh->json('order.vendor_orders.0.id');
        VendorOrder::findOrFail($voHighId)->update(['status' => 'rto']);

        // Second order & second RTO
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', ['product_id' => $p2->id, 'quantity' => 1])->assertOk();
        $ord2 = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
        ])->assertCreated();
        VendorOrder::findOrFail((int) $ord2->json('order.vendor_orders.0.id'))->update(['status' => 'rto']);

        $this->actingAs($customer)->postJson('/api/v1/marketplace/cod-risk-check', [
            'pincode' => '452010',
            'subtotal' => 600,
        ])->assertOk()
            ->assertJsonPath('cod_allowed', false)
            ->assertJsonPath('rto_count', 2);

        $this->actingAs($customer)->postJson('/api/v1/customer/cart', ['product_id' => $p2->id, 'quantity' => 1])->assertOk();
        $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
        ])->assertStatus(422);

        // Online Cashfree prepaid still succeeds even when COD is blocked!
        $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cashfree',
        ])->assertCreated();
    }

    public function test_phase_three_wallet_referral_gst_csv_and_courier_webhook(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();

        $product = $this->createActiveProductForVendor($vendor, null, 'PH3-WAL-01', 'Hand-Carved Teak Urli');
        $product->update([
            'regular_price' => 1000,
            'sale_price' => 800,
            'hsn_code' => '4420',
            'stock_quantity' => 25,
        ]);

        // 1. Customer signup works without accept_terms/referral_code and does NOT auto-credit signup referral wallet bonus; Store Wallet credits apply on checkout
        $walletInfo = $this->actingAs($customer)->getJson('/api/v1/customer/wallet')->assertOk();
        $refCode = (string) $walletInfo->json('referral_code');
        $this->assertNotEmpty($refCode);

        $this->postJson('/api/v1/auth/register/customer', [
            'name' => 'Referred Buyer',
            'email' => 'referredbuyer@example.com',
            'email_otp' => $this->issueSignupOtpFor('referredbuyer@example.com', 'customer_signup'),
            'phone' => '9876598765',
            'date_of_birth' => '1993-08-20',
            'password' => 'Secret@123',
            'password_confirmation' => 'Secret@123',
            'referral_code' => $refCode,
        ])->assertCreated();

        $newBuyer = User::where('email', 'referredbuyer@example.com')->firstOrFail();
        $this->assertEquals(0.0, (float) $newBuyer->wallet_balance);
        $this->assertEquals(0.0, (float) $customer->fresh()->wallet_balance);

        // Credit ₹100 Store Wallet directly (e.g., return refund / admin store credit) for checkout test
        app(\App\Services\OrderService::class)->creditWallet($newBuyer, 100.0, 'store_credit', 'Store credit for checkout test');

        // 2. Customer uses wallet credit during checkout + GST Invoice contains HSN & wallet amount
        $address = CustomerAddress::create([
            'user_id' => $newBuyer->id,
            'label' => 'Home',
            'recipient_name' => 'Referred Buyer',
            'phone' => '9876598765',
            'address_line_1' => '88 Palasia',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
            'is_default' => true,
        ]);

        $this->actingAs($newBuyer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertOk();

        $ordRes = $this->actingAs($newBuyer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
            'use_wallet' => true,
        ])->assertCreated()
            ->assertJsonPath('order.wallet_amount_used', 100);

        $this->assertEquals(0.0, (float) $newBuyer->fresh()->wallet_balance);
        $voId = (int) $ordRes->json('order.vendor_orders.0.id');
        $subOrderNo = (string) $ordRes->json('order.vendor_orders.0.sub_order_number');

        // 3. Automated Courier Webhook updates tracking to delivered and rejects bad secret
        $this->postJson('/api/v1/webhooks/courier', [
            'sub_order_number' => $subOrderNo,
            'status' => 'in_transit',
        ])->assertStatus(401);

        $this->withHeaders(['X-Courier-Webhook-Secret' => 'rl-courier-webhook-secret'])
            ->postJson('/api/v1/webhooks/courier', [
                'sub_order_number' => $subOrderNo,
                'status' => 'in_transit',
                'location' => 'Bhopal Hub',
            ])->assertOk()
            ->assertJsonPath('vendor_order.status', 'shipped');

        // Webhook reporting RTO auto-triggers shipped return payout deduction (SAC 996511)
        $rtoWebhook = $this->withHeaders(['X-Courier-Webhook-Secret' => 'rl-courier-webhook-secret'])
            ->postJson('/api/v1/webhooks/courier', [
                'sub_order_number' => $subOrderNo,
                'status' => 'rto',
                'reverse_shipping' => 60,
                'notes' => 'Door locked after 3 delivery attempts',
            ])->assertOk()
            ->assertJsonPath('vendor_order.status', 'rto');
        $this->assertGreaterThan(0, (float) $rtoWebhook->json('vendor_order.return_payout_deduction'));

        // 4. Admin refund_to_wallet credits returned item value directly to buyer's wallet
        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$voId}/mark-returned", [
            'refund_to_wallet' => true,
            'restock_inventory' => true,
        ])->assertOk();
        $this->assertGreaterThan(0, (float) $newBuyer->fresh()->wallet_balance);

        // 5. Vendor Scorecard + GST/Settlement CSV Exports (Vendor & Admin)
        $this->actingAs($vendor->user)->getJson('/api/v1/vendor/dashboard')
            ->assertOk()
            ->assertJsonStructure(['scorecard' => ['tier_badge', 'delivered_count', 'rto_return_count', 'dispatch_sla_percent', 'return_rate_percent', 'low_stock_skus']]);

        $vendorCsv = $this->actingAs($vendor->user)->get('/api/v1/vendor/reports/gst-csv')->assertOk();
        $this->assertStringContainsString('return_gst_sac_code', $vendorCsv->getContent());
        $this->assertStringContainsString($subOrderNo, $vendorCsv->getContent());

        $adminCsv = $this->actingAs($admin)->get('/api/v1/admin/reports/gst-csv')->assertOk();
        $this->assertStringContainsString('net_vendor_earning_inr', $adminCsv->getContent());
    }

    public function test_shadowfax_token_only_auth_forward_v3_and_reverse_v1_pickup(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();
        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'recipient_name' => 'Aarav Shadowfax',
            'phone' => '9876543210',
            'address_line_1' => '42 MG Road, Koramangala',
            'city' => 'Bengaluru',
            'state' => 'Karnataka',
            'pincode' => '560034',
            'is_default' => true,
        ]);

        // 1. Admin configures Shadowfax 360 with Testing & Production tokens (NO Client ID or Secret Key needed)
        $saveRes = $this->actingAs($admin)->putJson('/api/v1/admin/courier-settings', [
            'shadowfax' => [
                'enabled' => true,
                'mode' => 'testing',
                'testing_token' => 'sfx-staging-token-1234',
                'live_token' => 'sfx-prod-token-9876',
                'pickup_pincode' => '452001',
                'service_type' => 'Regular',
            ],
        ])->assertOk()
            ->assertJsonPath('couriers.shadowfax.enabled', true)
            ->assertJsonPath('couriers.shadowfax.has_testing_token', true)
            ->assertJsonPath('couriers.shadowfax.has_live_token', true)
            ->assertJsonPath('couriers.shadowfax.live_url', 'https://dale.shadowfax.in');

        $this->assertStringNotContainsString('sfx-staging-token-1234', $saveRes->getContent());
        $this->assertStringNotContainsString('sfx-prod-token-9876', $saveRes->getContent());

        // 2. Fake Shadowfax Staging endpoints (Serviceability + Forward v3 + Reverse v1)
        Http::fake([
            'https://dale.staging.shadowfax.in/api/v1/clients/serviceability/*' => Http::response([
                'message' => 'Success',
                'serviceability' => [['pincode' => 110001, 'serviceable' => true]],
            ], 200),
            'https://dale.staging.shadowfax.in/api/v3/clients/orders/' => Http::response([
                'message' => 'Success',
                'data' => [
                    'awb_number' => 'SFX360FWD001',
                    'sfx_order_id' => 'SFX-ORD-881',
                    'client_order_id' => 'SUB-SFX-001',
                ],
            ], 200),
            'https://dale.staging.shadowfax.in/api/client/generate_label/' => Http::response([
                'message' => 'Success',
                'data' => [
                    'label_url' => 'https://storage.googleapis.com/shadowfax-labels/SFX360FWD001.pdf',
                ],
            ], 200),
            'https://dale.staging.shadowfax.in/api/v1/clients/pickup/orders/' => Http::sequence()
                ->push([
                    'message' => 'Success',
                    'data' => [
                        'awb_number' => 'SFX360REV001',
                        'sfx_order_id' => 'SFX-REV-992',
                    ],
                ], 200)
                ->push([
                    'message' => 'Failure',
                    'errors' => 'Invalid pickup pincode',
                ], 200),
        ]);

        // Connection test verifies Testing Token against https://dale.staging.shadowfax.in
        $this->actingAs($admin)->postJson('/api/v1/admin/courier-settings/test', [
            'provider' => 'shadowfax',
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('mode', 'testing');

        // 3. Create product & place customer order, then Vendor marks Confirmed -> Processing (Ready to Pick)
        $product = $this->createActiveProductForVendor($vendor, null, 'SFX-SKU-01', 'Handwoven Rug');
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertOk();

        $ordRes = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
        ])->assertCreated();

        $voId = (int) $ordRes->json('order.vendor_orders.0.id');
        $this->actingAs($vendor->user)->patchJson("/api/v1/vendor/orders/{$voId}/status", ['status' => 'confirmed'])->assertOk();
        $this->actingAs($vendor->user)->patchJson("/api/v1/vendor/orders/{$voId}/status", ['status' => 'processing'])->assertOk();

        // 4. Admin books Shadowfax Forward Operations (v3) AWB + Vendor fetches Real Shipping Label (PDF + 4x6 details)
        $fwdRes = $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$voId}/book-courier", [
            'courier_partner' => 'shadowfax',
            'status' => 'picked_up',
        ])->assertOk()
            ->assertJsonPath('shipment.courier_partner', 'shadowfax')
            ->assertJsonPath('shipment.tracking_number', 'SFX360FWD001')
            ->assertJsonPath('shipment.label_url', 'https://storage.googleapis.com/shadowfax-labels/SFX360FWD001.pdf');

        $this->actingAs($vendor->user)->getJson("/api/v1/vendor/orders/{$voId}/shipping-label")
            ->assertOk()
            ->assertJsonPath('label.awb_number', 'SFX360FWD001')
            ->assertJsonPath('label.courier_partner', 'shadowfax')
            ->assertJsonPath('label.payment_mode', 'COD')
            ->assertJsonPath('label.is_official_courier_pdf', true)
            ->assertJsonPath('label.courier_label_url', 'https://storage.googleapis.com/shadowfax-labels/SFX360FWD001.pdf')
            ->assertJsonPath('label.ship_to.pincode', '560034')
            ->assertJsonPath('label.items.0.sku', 'SFX-SKU-01');

        // 5. Admin books Shadowfax Reverse Operations (v1) Customer Pickup AWB
        $revRes = $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$voId}/book-reverse-courier", [
            'return_type' => 'seller',
            'reason' => 'Size mismatch return pickup',
        ])->assertOk()
            ->assertJsonPath('awb', 'SFX360REV001')
            ->assertJsonPath('courier_name', 'Shadowfax')
            ->assertJsonPath('vendor_order.return_awb', 'SFX360REV001');

        Http::assertSent(function ($req) {
            return str_contains($req->url(), 'https://dale.staging.shadowfax.in/api/v3/clients/orders/')
                && $req->hasHeader('Authorization', 'Token sfx-staging-token-1234')
                && ($req['order_details']['payment_mode'] ?? null) === 'cod'
                && isset($req['customer_details']['address_line_1'])
                && isset($req['pickup_details']['pickup_type'])
                && isset($req['product_details'][0]['sku_id']);
        });

        Http::assertSent(function ($req) {
            return str_contains($req->url(), 'https://dale.staging.shadowfax.in/api/v1/clients/pickup/orders/')
                && $req->hasHeader('Authorization', 'Token sfx-staging-token-1234')
                && ($req['return_details']['return_type'] ?? null) === 'seller'
                && isset($req['customer_details']['address'])
                && ($req['sku_details'][0]['return_reason'] ?? null) === 'Size mismatch return pickup';
        });

        // 6. Verify HTTP 200 {"message": "Failure"} from Shadowfax surfaces cleanly as 422
        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$voId}/book-reverse-courier", [
            'return_type' => 'seller',
        ])->assertStatus(422)
            ->assertJsonFragment(['message' => 'Shadowfax Reverse Pickup booking failed: HTTP 200 — Invalid pickup pincode']);

        // 7. Verify Admin & Vendor deep-link SPA sub-routes return HTTP 200 on direct page load/refresh
        $this->get('/admin/orders')->assertOk();
        $this->get('/admin/returns')->assertOk();
        $this->get('/admin/courier')->assertOk();
        $this->get('/vendor/orders')->assertOk();
        $this->get('/vendor/products')->assertOk();
        $this->get('/vendor/returns')->assertOk();
    }

    public function test_admin_courier_enable_disable_and_long_token_credentials_persist(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $longJwtToken = str_repeat('eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.', 20) . 'tail9999';

        // 1. Save enabled/disabled toggles + long token (>600 chars) + credentials
        $this->actingAs($admin)->putJson('/api/v1/admin/courier-settings', [
            'shiprocket' => [
                'enabled' => false,
                'mode' => 'testing',
                'email' => 'ops-sr@riyanshliving.com',
                'api_token' => $longJwtToken,
                'pickup_location' => 'Warehouse 2',
                'pickup_pincode' => '452001',
            ],
            'xpressbees_surface' => [
                'enabled' => false,
                'mode' => 'testing',
                'email' => 'ops-xbs@riyanshliving.com',
                'api_token' => $longJwtToken,
                'pickup_pincode' => '452001',
            ],
            'shadowfax' => [
                'enabled' => true,
                'mode' => 'live',
                'live_token' => $longJwtToken,
                'pickup_pincode' => '452010',
            ],
        ])->assertOk()
            ->assertJsonPath('couriers.shiprocket.enabled', false)
            ->assertJsonPath('couriers.shiprocket.has_api_token', true)
            ->assertJsonPath('couriers.xpressbees_surface.enabled', false)
            ->assertJsonPath('couriers.xpressbees_surface.has_api_token', true)
            ->assertJsonPath('couriers.shadowfax.enabled', true)
            ->assertJsonPath('couriers.shadowfax.mode', 'live')
            ->assertJsonPath('couriers.shadowfax.has_live_token', true);

        // 2. Subsequent GET /courier-settings (e.g. after browser reload) retains exact booleans & saved flags
        $this->actingAs($admin)->getJson('/api/v1/admin/courier-settings')
            ->assertOk()
            ->assertJsonPath('couriers.shiprocket.enabled', false)
            ->assertJsonPath('couriers.shiprocket.email', 'ops-sr@riyanshliving.com')
            ->assertJsonPath('couriers.shiprocket.has_api_token', true)
            ->assertJsonPath('couriers.xpressbees_surface.enabled', false)
            ->assertJsonPath('couriers.shadowfax.enabled', true)
            ->assertJsonPath('couriers.shadowfax.pickup_pincode', '452010')
            ->assertJsonPath('couriers.shadowfax.has_live_token', true);

        // 3. Re-enabling Shiprocket & disabling Shadowfax persists cleanly
        $this->actingAs($admin)->putJson('/api/v1/admin/courier-settings', [
            'shiprocket' => ['enabled' => true, 'mode' => 'testing'],
            'shadowfax' => ['enabled' => false, 'mode' => 'live'],
        ])->assertOk()
            ->assertJsonPath('couriers.shiprocket.enabled', true)
            ->assertJsonPath('couriers.shadowfax.enabled', false);
    }

    public function test_vendor_bulk_shipping_labels_and_multipage_pdf_download(): void
    {
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $this->postJson('/api/v1/auth/register/vendor', [
            'full_name' => 'Second Artisan',
            'business_name' => 'Second Craft Studio',
            'email' => 'second-vendor@riyanshliving.com',
            'email_otp' => $this->issueSignupOtpFor('second-vendor@riyanshliving.com', 'vendor_signup'),
            'mobile_number' => '9111333444',
            'date_of_birth' => '1993-05-12',
            'accept_terms' => true,
            'shop_name' => 'Second Craft House',
            'business_address' => '12 Lake Palace Road, Udaipur',
            'business_type' => 'Proprietorship',
            'city' => 'Udaipur',
            'state' => 'Rajasthan',
            'pincode' => '313001',
            'password' => 'Secret#1234',
            'password_confirmation' => 'Secret#1234',
        ])->assertCreated();
        $otherVendor = VendorProfile::where('email', 'second-vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();

        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Studio Drop',
            'recipient_name' => 'Bulk Label Buyer',
            'phone' => '9898989898',
            'address_line_1' => '21 Residency Road',
            'city' => 'Bengaluru',
            'state' => 'Karnataka',
            'pincode' => '560025',
            'is_default' => true,
        ]);

        $p1 = $this->createActiveProductForVendor($vendor, null, 'BULK-LBL-1', 'Hand-Turned Vase');
        $p2 = $this->createActiveProductForVendor($vendor, null, 'BULK-LBL-2', 'Cotton Macrame Wallpiece');

        // Order 1 contains 10 distinct SKUs to verify 1-page auto-fit scaling (no overflow to Page 2)
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', ['product_id' => $p1->id, 'quantity' => 1])->assertOk();
        for ($k = 2; $k <= 10; $k++) {
            $extraProd = $this->createActiveProductForVendor($vendor, null, "BULK-ITEM-{$k}", "Craft Item {$k}");
            $extraProd->update(['regular_price' => 199, 'sale_price' => 109]);
            $this->actingAs($customer)->postJson('/api/v1/customer/cart', ['product_id' => $extraProd->id, 'quantity' => 1])->assertOk();
        }
        $ord1 = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', ['address_id' => $address->id, 'payment_method' => 'cashfree'])->assertCreated();
        $voId1 = (int) $ord1->json('order.vendor_orders.0.id');

        $this->actingAs($customer)->postJson('/api/v1/customer/cart', ['product_id' => $p2->id, 'quantity' => 1])->assertOk();
        $ord2 = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', ['address_id' => $address->id, 'payment_method' => 'cod'])->assertCreated();
        $voId2 = (int) $ord2->json('order.vendor_orders.0.id');

        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$voId1}/book-courier", ['courier_partner' => 'shiprocket'])->assertOk();
        $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$voId2}/book-courier", ['courier_partner' => 'xpressbees_surface'])->assertOk();

        // 1. Single-order PDF download returns valid 4x6 PDF on strictly 1 page even with 10 products (auto-scaled)
        $singlePdfRes = $this->actingAs($vendor->user)->get("/api/v1/vendor/orders/{$voId1}/shipping-label?format=pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $singleBytes = $singlePdfRes->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $singleBytes);
        $this->assertStringContainsString('/Count 1', $singleBytes);
        $this->assertStringContainsString('BULK-LBL-1', $singleBytes);
        $this->assertStringContainsString('BULK-ITEM-10', $singleBytes);
        $this->assertStringContainsString('q 0.', $singleBytes);
        $this->assertStringContainsString('BILL OF SUPPLY / COMMERCIAL INVOICE', $singleBytes);

        // 2. Bulk shipping labels JSON returns both orders
        $bulkJsonRes = $this->actingAs($vendor->user)->postJson('/api/v1/vendor/orders/bulk-shipping-labels', [
            'vendor_order_ids' => [$voId1, $voId2],
        ])->assertOk()
            ->assertJsonPath('count', 2);
        $this->assertCount(2, $bulkJsonRes->json('labels'));

        // 3. Bulk multi-page 4x6 PDF download returns valid 2-page PDF with both AWBs/SKUs
        $bulkPdfRes = $this->actingAs($vendor->user)->post('/api/v1/vendor/orders/bulk-shipping-labels-pdf', [
            'vendor_order_ids' => [$voId1, $voId2],
        ])->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $bulkBytes = $bulkPdfRes->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $bulkBytes);
        $this->assertStringContainsString('/Count 2', $bulkBytes);
        $this->assertStringContainsString('/MediaBox [0 0 288 432]', $bulkBytes);
        $this->assertStringContainsString('Hand-Turned Vase', $bulkBytes);
        $this->assertStringContainsString('Cotton Macrame Wallpiece', $bulkBytes);
        $this->assertStringContainsString('Shiprocket', $bulkBytes);
        $this->assertStringContainsString('XpressBees Surface', $bulkBytes);
        $this->assertStringContainsString('%%EOF', $bulkBytes);

        // 4. Another approved vendor cannot access bulk labels for someone else's orders
        $this->actingAs($admin)->postJson("/api/v1/admin/vendors/{$otherVendor->id}/approve")->assertOk();
        $this->actingAs($otherVendor->user)->postJson('/api/v1/vendor/orders/bulk-shipping-labels-pdf', [
            'vendor_order_ids' => [$voId1, $voId2],
        ])->assertNotFound();
    }

    public function test_web_vendor_user_admin_page_seo_and_product_title_short_description_auto_seo(): void
    {
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $cat = Category::firstOrFail();

        // 1. SSR Page Titles, Descriptions & Keywords across Web, User (/account/*), Vendor (/vendor/*), Admin (/admin/*)
        $this->get('/track-order')
            ->assertOk()
            ->assertSee('Track Your Order Live', false)
            ->assertSee('courier AWB tracking', false);

        $this->get('/account/wallet')
            ->assertOk()
            ->assertSee('Store Wallet', false)
            ->assertSee('instant refund history', false);

        $this->get('/account/wishlist')
            ->assertOk()
            ->assertSee('Saved Wishlist Heirlooms', false);

        $this->get('/vendor/orders')
            ->assertOk()
            ->assertSee('Orders &amp; 4×6 Shipping Labels', false);

        $this->get('/admin/courier')
            ->assertOk()
            ->assertSee('Courier APIs (Shadowfax, Shiprocket, XpressBees)', false);

        // 2. Vendor Create Product without explicit SEO fields auto-fills meta_title, meta_description & meta_keywords
        $createRes = $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products', [
            'category_id' => $cat->id,
            'sku' => 'AUTO-SEO-001',
            'name' => 'Carved Rosewood Jewelry Box',
            'brand_name' => 'Malwa Heritage',
            'short_description' => '<p>Handcrafted <strong>rosewood trinket organizer</strong> with brass inlay for bedroom dresser.</p>',
            'regular_price' => 1899,
            'stock_quantity' => 15,
            'weight_grams' => 650,
        ])->assertCreated();

        $createdId = (int) $createRes->json('product.id');
        $metaTitle = (string) $createRes->json('product.meta_title');
        $metaDesc = (string) $createRes->json('product.meta_description');
        $metaKw = (string) $createRes->json('product.meta_keywords');

        $this->assertStringContainsString('Carved Rosewood Jewelry Box', $metaTitle);
        $this->assertStringContainsString('Malwa Heritage', $metaTitle);
        $this->assertSame('Handcrafted rosewood trinket organizer with brass inlay for bedroom dresser.', $metaDesc);
        $this->assertStringContainsString('Carved Rosewood Jewelry Box', $metaKw);
        $this->assertStringContainsString('rosewood', strtolower($metaKw));
        $this->assertStringContainsString('organizer', strtolower($metaKw));

        // 3. Clearing SEO fields during Vendor edit regenerates them cleanly from new Title & Short Summary
        $updRes = $this->actingAs($vendor->user)->postJson("/api/v1/vendor/products/{$createdId}", [
            'name' => 'Handwoven Natural Jute Runner',
            'short_description' => '<p>Eco-friendly braided table runner for rustic dining tables.</p>',
            'meta_title' => '',
            'meta_description' => '',
            'meta_keywords' => '',
        ])->assertOk();

        $this->assertStringContainsString('Handwoven Natural Jute Runner', (string) $updRes->json('product.meta_title'));
        $this->assertSame('Eco-friendly braided table runner for rustic dining tables.', (string) $updRes->json('product.meta_description'));
        $this->assertStringContainsString('jute', strtolower((string) $updRes->json('product.meta_keywords')));

        // 4. Bulk upload without SEO columns also auto-populates product SEO metadata
        $bulkRes = $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products/bulk', [
            'category_id' => $cat->id,
            'items' => [[
                'sku' => 'AUTO-BULK-SEO-1',
                'name' => 'Macrame Boho Plant Hanger',
                'regular_price' => 699,
                'stock_quantity' => 20,
                'short_description' => 'Hand-knotted cotton cord planter holder for indoor balconies.',
            ]],
        ])->assertCreated();

        $bulkProduct = Product::where('client_sku', 'AUTO-BULK-SEO-1')->firstOrFail();
        $this->assertStringContainsString('Macrame Boho Plant Hanger', (string) $bulkProduct->meta_title);
        $this->assertSame('Hand-knotted cotton cord planter holder for indoor balconies.', (string) $bulkProduct->meta_description);
        $this->assertStringContainsString('macrame', strtolower((string) $bulkProduct->meta_keywords));

        // 5. Public product page SSR renders the auto-filled meta title, description & keywords
        $this->get("/products/{$bulkProduct->slug}")
            ->assertOk()
            ->assertSee('Macrame Boho Plant Hanger', false)
            ->assertSee('Hand-knotted cotton cord planter holder for indoor balconies.', false);
    }

    public function test_user_vendor_admin_security_probe_blocking_hit_limits_lockout_and_session_revocation(): void
    {
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();

        // 1. Exploit scanner probes & traversal patterns are blocked early with 403
        $this->get('/.env')->assertStatus(403);
        $this->get('/wp-login.php')->assertStatus(403);
        $this->getJson('/api/v1/marketplace/products?q=../../etc/passwd')->assertStatus(403);

        // 2. Security headers & anti-cache on private auth/portal APIs
        $meLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@riyanshliving.com',
            'password' => 'Password@123',
        ])->assertOk();
        $adminToken = (string) $meLogin->json('token');

        $meRes = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->getJson('/api/v1/auth/me')
            ->assertOk();
        $meRes->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $meRes->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', strtolower((string) $meRes->headers->get('Cache-Control')));

        // 3. Admin token has short role-scoped expiration (<= 13 hours)
        $latestToken = $admin->tokens()->latest('id')->firstOrFail();
        $this->assertNotNull($latestToken->expires_at);
        $this->assertTrue($latestToken->expires_at->lessThanOrEqualTo(now()->addHours(13)));

        // 4. Logout-all revokes all active tokens on every device cleanly
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson('/api/v1/auth/logout-all')
            ->assertOk();
        $this->assertSame(0, $admin->tokens()->count());

        // 5. Brute-force failed logins trigger account lockout (HTTP 429) on 6th attempt
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'bruteforce@riyanshliving.com',
                'password' => 'WrongPass123!',
            ])->assertStatus(401);
        }
        $lockedRes = $this->postJson('/api/v1/auth/login', [
            'email' => 'bruteforce@riyanshliving.com',
            'password' => 'WrongPass123!',
        ])->assertStatus(429);
        $this->assertNotNull($lockedRes->json('retry_after'));

        // 6. OTP endpoint enforces strict hit limit (api-auth-otp -> 6/min)
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/v1/marketplace/cod-otp', [
                'identifier' => '9999988888',
            ])->assertOk();
        }
        $this->postJson('/api/v1/marketplace/cod-otp', [
            'identifier' => '9999988888',
        ])->assertStatus(429);

        // 7. Vendor heavy endpoint hit limit (api-vendor-heavy -> 15/min)
        $cat = Category::firstOrFail();
        for ($i = 0; $i < 15; $i++) {
            $this->actingAs($vendor->user)
                ->postJson('/api/v1/vendor/products/bulk-action', [
                    'product_ids' => [],
                    'action' => 'activate',
                ])->assertStatus(422);
        }
        $this->actingAs($vendor->user)
            ->postJson('/api/v1/vendor/products/bulk-action', [
                'product_ids' => [],
                'action' => 'activate',
            ])->assertStatus(429);

        // 8. CSV formula injection & server HTML XSS sanitization checks
        $this->assertSame("\"'=CMD|'/C calc'!A0\"", \App\Support\SecurityHelper::escapeCsvCell("=CMD|'/C calc'!A0"));
        $this->assertSame('"-42.50"', \App\Support\SecurityHelper::escapeCsvCell('-42.50'));
        $cleanHtml = \App\Support\SecurityHelper::sanitizeRichHtml('<p onclick="alert(1)">Craft</p><script>evil()</script><a href="javascript:steal()">Buy</a>');
        $this->assertStringNotContainsString('<script', (string) $cleanHtml);
        $this->assertStringNotContainsString('onclick', (string) $cleanHtml);
        $this->assertStringNotContainsString('javascript:', (string) $cleanHtml);
    }

    public function test_seller_500_product_adds_70_shipping_admin_commission_and_157_fixed_return_deduction(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();
        $cat = Category::firstOrFail();

        // 1. Verify default ₹70 shipping included in price, Free ₹0 checkout shipping & ₹157 return deduction
        $this->getJson('/api/v1/marketplace/home')
            ->assertOk()
            ->assertJsonPath('platform.standard_shipping_fee', 70)
            ->assertJsonPath('platform.include_shipping_in_website_price', true)
            ->assertJsonPath('platform.return_fixed_payout_deduction', 157);

        // 2. Admin sets 10% Admin Commission on orders & keeps ₹70 shipping (deducted from Platform Sale Price -> Bank Transfer Amount; Checkout shipping = ₹0)
        $this->actingAs($admin)->putJson('/api/v1/admin/settings', [
            'settings' => [
                'platform_commission_percent' => '10',
                'standard_shipping_fee' => '70',
                'include_shipping_in_website_price' => '1',
                'return_fixed_payout_deduction' => '157',
            ],
        ])->assertOk();

        // 3. Sale Price must exceed Commission + Shipping deduction & be strictly below MRP: ₹75 <= ₹70 + ₹7.50 => rejected (422)
        $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products', [
            'category_id' => $cat->id,
            'sku' => 'DEDUCT-EXCEED-75',
            'name' => 'Test Below Deduction Craft',
            'regular_price' => 600.0,
            'sale_price' => 75.0,
            'stock_quantity' => 5,
            'weight_grams' => 500,
        ])->assertStatus(422);

        // 4. With MRP ₹799 & Sale Price ₹500: Website Sale Price = ₹500; Commission (₹50) + Shipping (₹70) = ₹120 deducted => Bank Transfer = ₹380
        $prodRes = $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products', [
            'category_id' => $cat->id,
            'sku' => 'SELL-500-COMM',
            'name' => 'Hand-Turned Teak Spice Bowl',
            'regular_price' => 799.0,
            'sale_price' => 500.0,
            'stock_quantity' => 10,
            'weight_grams' => 500,
        ])->assertCreated()
            ->assertJsonPath('product.website_sale_price', 500)
            ->assertJsonPath('product.website_regular_price', 799)
            ->assertJsonPath('product.platform_price_amount', 120)
            ->assertJsonPath('product.vendor_bank_transfer_amount', 380);

        $product = Product::findOrFail((int) $prodRes->json('product.id'));
        $this->actingAs($admin)->postJson("/api/v1/admin/products/{$product->id}/approve")->assertOk();

        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'recipient_name' => 'Aarti Verma',
            'phone' => '9826098765',
            'address_line_1' => '22 Palasia Square',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
            'is_default' => true,
        ]);

        // 5. Customer shipping quote shows FREE (₹0) & NO courier company name (generic standard)
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertOk();

        $quoteRes = $this->actingAs($customer)->postJson('/api/v1/customer/shipping-quotes', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
        ])->assertOk();
        $this->assertEquals(0.0, (float) $quoteRes->json('lowest_shipping_cost'));
        $this->assertSame('standard', $quoteRes->json('recommended_courier'));

        // 6. Checkout charges ₹500 subtotal (Platform Sale Price) + ₹0 shipping = ₹500; Commission (₹50) + Shipping (₹70) = ₹120 deducted => Seller Bank Transfer = ₹380
        $orderRes = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
            'shipping_method' => 'standard',
        ])->assertCreated();

        $this->assertEquals(500.0, (float) $orderRes->json('order.subtotal'));
        $this->assertEquals(0.0, (float) $orderRes->json('order.shipping_total'));
        $this->assertEquals(500.0, (float) $orderRes->json('order.grand_total'));

        $vo = $orderRes->json('order.vendor_orders.0');
        $this->assertEquals(120.0, (float) $vo['platform_fee']);
        $this->assertEquals(380.0, (float) $vo['vendor_net_amount']);

        // 7. When customer returns this shipped order, exact fixed ₹157.00 is deducted from vendor payout
        $voId = (int) $vo['id'];
        $this->actingAs($admin)->postJson('/api/v1/admin/orders/bulk-action', [
            'vendor_order_ids' => [$voId],
            'action' => 'shipped',
        ])->assertOk();

        $retRes = $this->actingAs($admin)->postJson("/api/v1/admin/orders/{$voId}/mark-returned", [
            'reason' => 'Customer returned product after delivery',
        ])->assertOk()
            ->assertJsonPath('vendor_order.status', 'returned');

        $this->assertEquals(157.0, (float) $retRes->json('vendor_order.return_payout_deduction'));
    }

    public function test_vendor_6kg_product_weight_limit_and_admin_fixed_courier_and_return_settings(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();
        $cat = Category::firstOrFail();

        // 1. Vendor cannot add a product > 6 kg (6000g)
        $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products', [
            'category_id' => $cat->id,
            'sku' => 'WT-OVER-6KG',
            'name' => 'Oversized Heavy Wooden Almirah',
            'regular_price' => 2500,
            'stock_quantity' => 5,
            'weight_grams' => 6500,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['weight_grams']);

        // Bulk upload also blocks > 6000g products
        $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products/bulk', [
            'category_id' => $cat->id,
            'items' => [[
                'sku' => 'WT-BULK-OVER-6KG',
                'name' => 'Heavy Bulk Craft Crate',
                'regular_price' => 1500,
                'stock_quantity' => 4,
                'weight_grams' => 6001,
            ]],
        ])->assertStatus(422);

        // 2. Vendor CAN add product right at 6 kg (6000g), and Admin can approve it
        $okRes = $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products', [
            'category_id' => $cat->id,
            'sku' => 'WT-EXACT-6KG',
            'name' => '6kg Sheesham Craft Chest',
            'regular_price' => 999,
            'sale_price' => 500,
            'stock_quantity' => 8,
            'weight_grams' => 6000,
        ])->assertCreated();
        $prodId = (int) $okRes->json('product.id');

        // Updating weight > 6000g is also rejected for Vendor
        $this->actingAs($vendor->user)->postJson("/api/v1/vendor/products/{$prodId}", [
            'weight_grams' => 6200,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['weight_grams']);

        $this->actingAs($admin)->postJson("/api/v1/admin/products/{$prodId}/approve")->assertOk();

        // 3. Admin configures Separate Fixed Courier Shipping Charge (₹70), Fixed Return Deduction (₹157), and Weight Limit (6 kg)
        $this->actingAs($admin)->putJson('/api/v1/admin/courier-settings', [
            'shiprocket' => ['enabled' => true, 'mode' => 'testing'],
            'courier_rules' => [
                'include_shipping_in_website_price' => false,
                'fixed_courier_charge_enabled' => true,
                'standard_shipping_fee' => 70,
                'express_shipping_fee' => 120,
                'return_fixed_payout_deduction' => 157,
                'max_vendor_product_weight_kg' => 6,
            ],
        ])->assertOk()
            ->assertJsonPath('couriers.courier_rules.fixed_courier_charge_enabled', true)
            ->assertJsonPath('couriers.courier_rules.standard_shipping_fee', 70)
            ->assertJsonPath('couriers.courier_rules.return_fixed_payout_deduction', 157)
            ->assertJsonPath('couriers.courier_rules.max_vendor_product_weight_kg', 6);

        // 4. Even with Shiprocket enabled & valid pincode, Fixed Courier Mode charges fixed ₹70 instead of dynamic freight
        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'recipient_name' => 'Meera Nair',
            'phone' => '9826011122',
            'address_line_1' => '18 MG Road',
            'city' => 'Mumbai',
            'state' => 'Maharashtra',
            'pincode' => '400001',
            'is_default' => true,
        ]);

        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $prodId,
            'quantity' => 1,
        ])->assertOk();

        $quoteRes = $this->actingAs($customer)->postJson('/api/v1/customer/shipping-quotes', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
        ])->assertOk();
        $this->assertEquals(70.0, (float) $quoteRes->json('lowest_shipping_cost'));

        $orderRes = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
            'courier_partner' => 'shiprocket',
        ])->assertCreated();
        $this->assertEquals(70.0, (float) $orderRes->json('order.shipping_total'));
        $this->assertEquals(570.0, (float) $orderRes->json('order.grand_total'));

        // 5. Raising Admin max weight limit to 8 kg dynamically allows 7500g vendor products
        $this->actingAs($admin)->putJson('/api/v1/admin/courier-settings', [
            'courier_rules' => ['max_vendor_product_weight_kg' => 8],
        ])->assertOk();

        $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products', [
            'category_id' => $cat->id,
            'sku' => 'WT-UNDER-8KG',
            'name' => '7.5kg Artisan Bench',
            'regular_price' => 3500,
            'stock_quantity' => 3,
            'weight_grams' => 7500,
        ])->assertCreated();
    }

    public function test_public_endpoints_never_leak_secrets_or_trigger_live_courier_apis(): void
    {
        Http::fake();

        PlatformSetting::setValue('shiprocket_enabled', 'true');
        PlatformSetting::setValue('shiprocket_mode', 'live');
        PlatformSetting::setValue('shiprocket_api_token', 'SR_LIVE_TOKEN_SECRET_9911');
        PlatformSetting::setValue('shiprocket_password', 'SR_LIVE_PASS_SECRET_9911');
        PlatformSetting::setValue('storage_s3_secret', 'AWS_S3_SECRET_9911');
        PlatformSetting::setValue('social_gemini_api_key', 'AIza_FAKE_GEMINI_SECRET_9911');
        PlatformSetting::setValue('courier_webhook_secret', 'WEBHOOK_SECRET_9911');
        PlatformSetting::setValue('admin_phone', '9999988888');

        $homeRes = $this->getJson('/api/v1/marketplace/home')->assertOk();
        $helpRes = $this->getJson('/api/v1/help-desk')->assertOk();

        foreach ([$homeRes, $helpRes] as $res) {
            $body = (string) $res->getContent();
            $this->assertStringNotContainsString('SR_LIVE_TOKEN_SECRET_9911', $body);
            $this->assertStringNotContainsString('SR_LIVE_PASS_SECRET_9911', $body);
            $this->assertStringNotContainsString('AWS_S3_SECRET_9911', $body);
            $this->assertStringNotContainsString('AIza_FAKE_GEMINI_SECRET_9911', $body);
            $this->assertStringNotContainsString('WEBHOOK_SECRET_9911', $body);
            $this->assertStringNotContainsString('9999988888', $body);
            $res->assertJsonMissingPath('platform.shiprocket_api_token');
            $res->assertJsonMissingPath('platform.admin_phone');
        }

        // Generic admin settings endpoint must also ignore sensitive keys
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $this->actingAs($admin)->putJson('/api/v1/admin/settings', [
            'settings' => [
                'shiprocket_api_token' => 'OVERWRITTEN_VIA_GENERIC_ENDPOINT',
                'social_gemini_api_key' => 'OVERWRITTEN_GEMINI_KEY',
            ],
        ])->assertOk();
        $this->assertSame('SR_LIVE_TOKEN_SECRET_9911', PlatformSetting::getValue('shiprocket_api_token'));
        $this->assertSame('AIza_FAKE_GEMINI_SECRET_9911', PlatformSetting::getValue('social_gemini_api_key'));

        // Public shipping estimate and guest shipping quotes must NEVER call external live courier endpoints
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $product = $this->createActiveProductForVendor($vendor, null, 'SEC-SHIP-01', 'Handwoven Rug');

        $this->postJson('/api/v1/marketplace/shipping-estimate', [
            'product_id' => $product->id,
            'pincode' => '400001',
            'quantity' => 1,
        ])->assertOk();

        $this->postJson('/api/v1/marketplace/guest-shipping-quotes', [
            'pincode' => '400001',
            'payment_method' => 'cashfree',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertOk();

        Http::assertNothingSent();
    }

    public function test_price_tampering_payment_replay_and_invalid_order_transitions_are_blocked(): void
    {
        $vendorUser = User::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();
        $otherCustomer = User::create([
            'name' => 'Other Customer',
            'email' => 'othercustomer@riyanshliving.com',
            'password' => bcrypt('Secret@123'),
            'status' => 'active',
        ]);
        $custRoleId = DB::table('roles')->where('name', 'customer')->value('id');
        $otherCustomer->roles()->sync([$custRoleId]);
        $cat = Category::firstOrFail();

        // 1. Vendor cannot assign a negative variant adjustment that drops unit price below ₹1
        $this->actingAs($vendorUser)->postJson('/api/v1/vendor/products', [
            'category_id' => $cat->id,
            'sku' => 'SEC-VAR-NEG',
            'name' => 'Brass Lantern',
            'regular_price' => 1000,
            'stock_quantity' => 5,
            'variants' => [
                ['name' => 'Tampered Discount Variant', 'price_adjustment' => -1200, 'stock_quantity' => 2],
            ],
        ])->assertStatus(422);

        $product = $this->createActiveProductForVendor($vendor, $cat, 'SEC-ORD-01', 'Terracotta Vase');
        $product->update(['regular_price' => 1200, 'sale_price' => 1000, 'platform_price' => 0, 'stock_quantity' => 10]);

        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'recipient_name' => 'Aarav',
            'phone' => '9893099999',
            'address_line_1' => '10 Residency Road',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
            'is_default' => true,
        ]);

        // 2. Client price / discount / wallet tampering during cart & checkout is ignored server-side
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 1,
            'price' => 1,
        ])->assertOk()
            ->assertJsonPath('subtotal', 1000);

        $ord1Res = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cashfree',
            'shipping_method' => 'standard',
            'subtotal' => 1,
            'grand_total' => 1,
            'discount_total' => 999,
            'wallet_amount' => 999,
        ])->assertCreated();

        $order1Id = (int) $ord1Res->json('order.id');
        $cfOrder1Id = (string) $ord1Res->json('order.cashfree_order_id');
        $this->assertEquals(1000.0, (float) $ord1Res->json('order.subtotal'));
        $this->assertEquals(0.0, (float) $ord1Res->json('order.wallet_amount_used'));
        $this->assertNotEquals(999.0, (float) $ord1Res->json('order.discount_total'));
        $this->assertGreaterThanOrEqual(900.0, (float) $ord1Res->json('order.grand_total'));

        // Forged payment signature fails
        $this->actingAs($customer)->postJson("/api/v1/customer/orders/{$order1Id}/verify-payment", [
            'cashfree_order_id' => $cfOrder1Id,
            'cashfree_payment_id' => 'cf_pay_forged_123',
            'cashfree_signature' => 'invalid_sig_abc',
        ])->assertStatus(422);

        // Valid verification settles Order 1 via Cashfree
        $cashfreeSvc = app(CashfreeService::class);
        $sharedPaymentId = 'cf_pay_real_shared_001';
        $sig1 = $cashfreeSvc->generateTestSignature($cfOrder1Id, $sharedPaymentId);
        $this->actingAs($customer)->postJson("/api/v1/customer/orders/{$order1Id}/verify-payment", [
            'cashfree_order_id' => $cfOrder1Id,
            'cashfree_payment_id' => $sharedPaymentId,
            'cashfree_signature' => $sig1,
        ])->assertOk()
            ->assertJsonPath('order.payment_status', 'paid');

        // 3. Replaying the same gateway_payment_id on Order 2 must fail even with valid signature
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertOk();

        $ord2Res = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cashfree',
        ])->assertCreated();

        $order2Id = (int) $ord2Res->json('order.id');
        $cfOrder2Id = (string) $ord2Res->json('order.cashfree_order_id');
        $sig2 = $cashfreeSvc->generateTestSignature($cfOrder2Id, $sharedPaymentId);

        $this->actingAs($customer)->postJson("/api/v1/customer/orders/{$order2Id}/verify-payment", [
            'cashfree_order_id' => $cfOrder2Id,
            'cashfree_payment_id' => $sharedPaymentId,
            'cashfree_signature' => $sig2,
        ])->assertStatus(422);

        // 4. Another customer cannot cancel Customer 1's order; Customer 1 cannot double-cancel to inflate stock
        $this->actingAs($otherCustomer)->postJson("/api/v1/customer/orders/{$order2Id}/cancel")
            ->assertStatus(404);

        $stockBeforeCancel = $product->fresh()->stock_quantity;
        $this->actingAs($customer)->postJson("/api/v1/customer/orders/{$order2Id}/cancel")->assertOk();
        $stockAfterCancel = $product->fresh()->stock_quantity;
        $this->assertSame($stockBeforeCancel + 1, $stockAfterCancel);

        // Second cancel attempt returns 422 and never increments stock twice
        $this->actingAs($customer)->postJson("/api/v1/customer/orders/{$order2Id}/cancel")->assertStatus(422);
        $this->assertSame($stockAfterCancel, $product->fresh()->stock_quantity);

        // Payment verification on a cancelled order is rejected
        $this->actingAs($customer)->postJson("/api/v1/customer/orders/{$order2Id}/verify-payment", [
            'cashfree_order_id' => $cfOrder2Id,
            'cashfree_payment_id' => 'cf_pay_fresh_after_cancel',
            'cashfree_signature' => $cashfreeSvc->generateTestSignature($cfOrder2Id, 'cf_pay_fresh_after_cancel'),
        ])->assertStatus(422);

        // 5. Vendor cannot revert delivered or cancelled vendor orders back to confirmed/processing
        $vo1 = VendorOrder::where('order_id', $order1Id)->firstOrFail();
        $vo1->update(['status' => 'delivered']);
        $this->actingAs($vendorUser)->patchJson("/api/v1/vendor/orders/{$vo1->id}/status", [
            'status' => 'confirmed',
        ])->assertStatus(422);

        $vo2 = VendorOrder::where('order_id', $order2Id)->firstOrFail();
        $this->actingAs($vendorUser)->patchJson("/api/v1/vendor/orders/{$vo2->id}/status", [
            'status' => 'processing',
        ])->assertStatus(422);
    }

    public function test_order_reorder_flow_and_product_detail_related_products(): void
    {
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();
        $cat = Category::firstOrFail();

        $pMain = $this->createActiveProductForVendor($vendor, $cat, 'REL-MAIN-01', 'Carved Mango Wood Tray');
        $pRel1 = $this->createActiveProductForVendor($vendor, $cat, 'REL-SUB-01', 'Brass Inlay Coaster Set');
        $pRel2 = $this->createActiveProductForVendor($vendor, $cat, 'REL-SUB-02', 'Macrame Hanging Mirror');
        $pOutLater = $this->createActiveProductForVendor($vendor, $cat, 'REORD-OUT-01', 'Limited Brass Urli');
        $pMain->update(['stock_quantity' => 8]);
        $pOutLater->update(['stock_quantity' => 2]);

        // 1. Product detail returns related_products excluding current product
        $detailRes = $this->getJson("/api/v1/marketplace/products/{$pMain->slug}")
            ->assertOk();
        $relatedIds = collect($detailRes->json('related_products'))->pluck('id')->all();
        $this->assertNotContains($pMain->id, $relatedIds);
        $this->assertContains($pRel1->id, $relatedIds);
        $this->assertContains($pRel2->id, $relatedIds);

        // 2. Customer creates an order with 2 products, then one goes out of stock later
        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'recipient_name' => 'Karan Mehta',
            'phone' => '9893044556',
            'address_line_1' => '45 Palasia Square',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
            'is_default' => true,
        ]);

        $this->actingAs($customer)->postJson('/api/v1/customer/cart/bulk', [
            'items' => [
                ['product_id' => $pMain->id, 'quantity' => 2],
                ['product_id' => $pOutLater->id, 'quantity' => 1],
            ],
        ])->assertOk();

        $ordRes = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cashfree',
            'shipping_method' => 'standard',
        ])->assertCreated();
        $orderId = (int) $ordRes->json('order.id');

        // Orders API exposes product slug for linking back from order history
        $this->actingAs($customer)->getJson('/api/v1/customer/orders')
            ->assertOk()
            ->assertJsonPath('data.0.vendor_orders.0.items.0.product.slug', $pMain->slug);

        // Mark second item out of stock after original purchase
        $pOutLater->update(['stock_quantity' => 0]);

        // 3. Reorder adds available item cleanly & reports skipped out-of-stock item
        $reorderRes = $this->actingAs($customer)->postJson("/api/v1/customer/orders/{$orderId}/reorder")
            ->assertOk()
            ->assertJsonPath('added_count', 1)
            ->assertJsonPath('item_count', 2);

        $this->assertCount(1, $reorderRes->json('skipped_items'));
        $this->assertSame($pMain->id, (int) $reorderRes->json('items.0.product_id'));

        // If ALL ordered items become unavailable, reorder returns 422 cleanly
        $pMain->update(['status' => 'paused']);
        $this->actingAs($customer)->postJson("/api/v1/customer/orders/{$orderId}/reorder")
            ->assertStatus(422)
            ->assertJsonPath('added_count', 0);
    }

    public function test_product_and_vendor_views_likes_reviews_analytics_and_admin_moderation_flow(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $shop = $vendor->shop()->firstOrFail();
        $category = Category::whereNull('parent_id')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();

        $product = Product::create([
            'vendor_profile_id' => $vendor->id,
            'shop_id' => $shop->id,
            'category_id' => $category->id,
            'name' => 'Handcrafted Brass Diya Set',
            'slug' => 'handcrafted-brass-diya-set-' . uniqid(),
            'sku' => 'RL-BRS-' . uniqid(),
            'short_description' => 'Pure solid brass lamps.',
            'regular_price' => 1499,
            'sale_price' => 999,
            'stock_quantity' => 12,
            'weight_grams' => 600,
            'status' => 'active',
        ]);

        // 1. Public product & shop view tracking increments counters + daily series
        $this->postJson("/api/v1/marketplace/products/{$product->id}/view")
            ->assertOk()
            ->assertJsonPath('views_count', 1);

        $this->postJson("/api/v1/marketplace/shops/{$shop->id}/view")
            ->assertOk()
            ->assertJsonPath('views_count', 1);

        // 2. Customer likes product (wishlist) & likes shop
        $this->actingAs($customer)->postJson('/api/v1/customer/wishlist/toggle', [
            'product_id' => $product->id,
        ])->assertOk()
            ->assertJsonPath('wishlisted', true)
            ->assertJsonPath('likes_count', 1);

        $this->actingAs($customer)->postJson("/api/v1/customer/shops/{$shop->id}/like")
            ->assertOk()
            ->assertJsonPath('liked', true)
            ->assertJsonPath('likes_count', 1);

        // 3. Customer posts a Product Review AND a direct Vendor Shop Review
        $prodRevRes = $this->actingAs($customer)->postJson("/api/v1/customer/products/{$product->id}/reviews", [
            'rating' => 5,
            'title' => 'Heirloom Quality',
            'comment' => 'Solid heavy brass finish.',
        ])->assertCreated()
            ->assertJsonPath('product_rating_avg', 5)
            ->assertJsonPath('product_rating_count', 1);

        $prodReviewId = (int) $prodRevRes->json('review.id');

        $shopRevRes = $this->actingAs($customer)->postJson("/api/v1/customer/shops/{$shop->id}/reviews", [
            'rating' => 4,
            'title' => 'Reliable Studio',
            'comment' => 'Great communication and packaging.',
        ])->assertCreated();

        $shopReviewId = (int) $shopRevRes->json('review.id');

        // 4. Vendor sees real-time analytics graph data and can reply to review
        $this->actingAs($vendor->user)->getJson('/api/v1/vendor/analytics?days=7')
            ->assertOk()
            ->assertJsonPath('summary.product_views', 1)
            ->assertJsonPath('summary.shop_views', 1)
            ->assertJsonPath('summary.total_likes', 2)
            ->assertJsonPath('summary.total_reviews', 2)
            ->assertJsonCount(7, 'daily_series');

        $this->actingAs($vendor->user)->postJson("/api/v1/vendor/reviews/{$prodReviewId}/reply", [
            'vendor_reply' => 'Thank you for supporting Jaipur brass artisans!',
        ])->assertOk()
            ->assertJsonPath('review.vendor_reply', 'Thank you for supporting Jaipur brass artisans!');

        // 5. Admin inspects reviews & engagement, hides a review, and ratings recalculate live
        $this->actingAs($admin)->getJson('/api/v1/admin/reviews?days=14')
            ->assertOk()
            ->assertJsonPath('summary.total_reviews', 2)
            ->assertJsonPath('summary.total_product_views', 1);

        $this->actingAs($admin)->postJson("/api/v1/admin/reviews/{$prodReviewId}/moderate", [
            'is_approved' => false,
            'admin_note' => 'Temp moderation hold',
        ])->assertOk()
            ->assertJsonPath('review.is_approved', false);

        $product->refresh();
        $this->assertSame(0, (int) $product->rating_count);

        // Clean delete removes remaining shop review
        $this->actingAs($admin)->deleteJson("/api/v1/admin/reviews/{$shopReviewId}")
            ->assertOk();
    }

    public function test_cashfree_order_retry_session_and_verify_by_cf_order_id(): void
    {
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $shop = $vendor->shop()->firstOrFail();
        $category = Category::whereNull('parent_id')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();

        $product = Product::create([
            'vendor_profile_id' => $vendor->id,
            'shop_id' => $shop->id,
            'category_id' => $category->id,
            'name' => 'Rosewood Candle Tray',
            'slug' => 'rosewood-candle-tray-' . uniqid(),
            'sku' => 'RL-RW-' . uniqid(),
            'regular_price' => 1200,
            'sale_price' => 899,
            'stock_quantity' => 5,
            'weight_grams' => 500,
            'status' => 'active',
        ]);

        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'recipient_name' => 'Aarav Mehta',
            'phone' => '9893012345',
            'address_line_1' => '18 Craft Avenue',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
            'is_default' => true,
        ]);

        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertOk();

        $ordRes = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cashfree',
        ])->assertCreated();

        $orderId = (int) $ordRes->json('order.id');

        // Retry creates a fresh Cashfree session on the unpaid order
        $retryRes = $this->actingAs($customer)->postJson("/api/v1/customer/orders/{$orderId}/retry-cashfree")
            ->assertOk();

        $freshCfOrderId = (string) $retryRes->json('cashfree_order.order_id');
        $this->assertNotEmpty($freshCfOrderId);
        $this->assertNotEmpty((string) $retryRes->json('cashfree_order.payment_session_id'));

        // Verify by cf_order_id alone (handles redirect return when sessionStorage is cleared)
        $cfSvc = app(CashfreeService::class);
        $payId = 'cf_pay_retry_' . uniqid();
        $sig = $cfSvc->generateTestSignature($freshCfOrderId, $payId);

        $this->actingAs($customer)->postJson('/api/v1/customer/orders/verify-cashfree', [
            'cashfree_order_id' => $freshCfOrderId,
            'cashfree_payment_id' => $payId,
            'cashfree_signature' => $sig,
        ])->assertOk()
            ->assertJsonPath('order.payment_status', 'paid');
    }

    public function test_seo_auto_generation_keywords_and_dynamic_og_images_for_pages_products_and_vendors(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $cat = Category::firstOrFail();

        // 1. Vendor creates product with blank SEO fields -> auto-generates title, description, keywords & og_image
        $prodRes = $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products', [
            'category_id' => $cat->id,
            'name' => 'Hand-Carved Rosewood Tea Caddy',
            'short_description' => 'Seasoned rosewood tea chest crafted by Saharanpur artisans.',
            'regular_price' => 1499.0,
            'sale_price' => 999.0,
            'stock_quantity' => 8,
            'weight_grams' => 700,
        ])->assertCreated();

        $prodSlug = (string) $prodRes->json('product.slug');
        $this->assertNotEmpty($prodRes->json('product.meta_title'));
        $this->assertNotEmpty($prodRes->json('product.meta_description'));
        $this->assertStringContainsString('Rosewood', (string) $prodRes->json('product.meta_keywords'));
        $this->assertStringContainsString('/og/render.png?type=product&slug=' . urlencode($prodSlug), (string) $prodRes->json('product.og_image'));

        // 2. Vendor updates shop with blank SEO fields -> auto-generates shop meta_title, meta_description, meta_keywords & og_image
        $shop = $vendor->shop()->firstOrFail();
        $shop->update([
            'meta_title' => null,
            'meta_description' => null,
            'meta_keywords' => null,
            'og_image' => null,
            'tagline' => 'Fine carved home objects from Indore',
        ]);
        $shop->refresh();
        $this->assertStringContainsString($shop->name, (string) $shop->meta_title);
        $this->assertNotEmpty($shop->meta_description);
        $this->assertStringContainsString('Riyansh Living', (string) $shop->meta_keywords);
        $this->assertStringContainsString('/og/render.png?type=shop&slug=' . urlencode($shop->slug), (string) $shop->og_image);

        // 3. Admin creates CMS Page with blank SEO fields -> auto-generates meta_title, meta_description, meta_keywords & og_image
        $cmsRes = $this->actingAs($admin)->postJson('/api/v1/admin/cms', [
            'block_type' => 'page',
            'title' => 'Artisan Craft Care Guide',
            'subtitle' => 'Timber & Brass Maintenance',
            'content' => 'Simple beeswax oil conditioning keeps solid Sheesham and teak crafts gleaming.',
            'is_active' => true,
        ])->assertCreated();

        $pageSlug = (string) $cmsRes->json('block.slug');
        $this->assertStringContainsString('Artisan Craft Care Guide', (string) $cmsRes->json('block.meta_title'));
        $this->assertNotEmpty($cmsRes->json('block.meta_description'));
        $this->assertNotEmpty($cmsRes->json('block.meta_keywords'));
        $this->assertStringContainsString('/og/render.png?type=page&slug=' . urlencode($pageSlug), (string) $cmsRes->json('block.og_image'));

        // 4. SSR HTML <head> for Home, Product, Vendor Shop & CMS Page contains title, description, keywords, og:image & OG dimensions
        foreach (['/', "/products/{$prodSlug}", "/shop/{$shop->slug}", "/pages/{$pageSlug}", '/download-app'] as $path) {
            $htmlRes = $this->get($path)->assertOk();
            $html = $htmlRes->getContent();
            $this->assertStringContainsString('<meta name="keywords" content="', $html, "Missing keywords on {$path}");
            $this->assertStringContainsString('<meta property="og:image" content="', $html, "Missing og:image on {$path}");
            $this->assertStringContainsString('/og/render.png?', $html, "Expected dynamic OG image URL on {$path}");
            $this->assertStringContainsString('<meta property="og:image:width" content="1200"', $html);
            $this->assertStringContainsString('<meta property="og:image:height" content="630"', $html);
        }

        // 5. Dynamic /og/render.png endpoint returns real 1200x630 PNG image bytes for product, shop & page
        foreach ([
            "/og/render.png?type=product&slug=" . urlencode($prodSlug),
            "/og/render.png?type=shop&slug=" . urlencode($shop->slug),
            "/og/render.png?type=page&slug=" . urlencode($pageSlug),
        ] as $ogUrl) {
            $imgRes = $this->get($ogUrl)->assertOk();
            $this->assertSame('image/png', $imgRes->headers->get('Content-Type'));
            $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $imgRes->getContent());
        }

        // 6. Sitemap & AI Search discovery endpoints (/sitemap.xml, /llms.txt, /.well-known/llms.txt, /llms-full.txt, /ai-catalog.json)
        $sitemap = $this->get('/sitemap.xml')->assertOk();
        $this->assertStringContainsString('application/xml', (string) $sitemap->headers->get('Content-Type'));
        $sitemapBody = $sitemap->getContent();
        $this->assertStringContainsString('/products/' . $prodSlug, $sitemapBody);
        $this->assertStringContainsString('/shop/' . $shop->slug, $sitemapBody);
        $this->assertStringContainsString('/pages/' . $pageSlug, $sitemapBody);

        $llms = $this->get('/llms.txt')->assertOk();
        $this->assertStringContainsString('Hand-Carved Rosewood Tea Caddy', $llms->getContent());
        $this->assertStringContainsString($shop->name, $llms->getContent());

        $this->get('/.well-known/llms.txt')->assertOk();

        $llmsFull = $this->get('/llms-full.txt')->assertOk();
        $this->assertStringContainsString('Complete Active Product Catalog', $llmsFull->getContent());
        $this->assertStringContainsString('Hand-Carved Rosewood Tea Caddy', $llmsFull->getContent());

        $this->getJson('/ai-catalog.json')->assertOk()
            ->assertJsonPath('schema_version', '1.0')
            ->assertJsonFragment(['slug' => $prodSlug])
            ->assertJsonFragment(['slug' => $shop->slug]);
    }

    public function test_checkout_and_saved_address_enforce_100_char_limits_and_auto_split_long_address(): void
    {
        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $vendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->firstOrFail();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();
        $cat = Category::firstOrFail();

        $prodRes = $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products', [
            'category_id' => $cat->id,
            'sku' => 'ADDR-CHECK-100',
            'name' => 'Carved Acacia Trivet Pair',
            'regular_price' => 799.0,
            'sale_price' => 599.0,
            'stock_quantity' => 10,
            'weight_grams' => 500,
        ])->assertCreated();
        $prodId = (int) $prodRes->json('product.id');
        $product = Product::findOrFail($prodId);
        $product->update(['status' => 'active']);

        // 1. Saved address with explicit address_line_1 & address_line_2 stores both <= 100 chars
        $explicitRes = $this->actingAs($customer)->postJson('/api/v1/customer/addresses', [
            'recipient_name' => 'Asha Patel',
            'phone' => '9876501122',
            'address_line_1' => 'Flat 402, Heritage Residency',
            'address_line_2' => 'Near Vijay Nagar Square, AB Road',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452010',
        ])->assertCreated();

        $this->assertSame('Flat 402, Heritage Residency', $explicitRes->json('address.address_line_1'));
        $this->assertSame('Near Vijay Nagar Square, AB Road', $explicitRes->json('address.address_line_2'));

        // 2. Saved address with long address_line_1 (> 100 chars) auto-splits cleanly into line 1 <= 100 and line 2 <= 100
        $longAddr = 'Flat 908, Sunrise Royal Towers, Block B, Scheme 54 PU4, Opposite Apollo High Street Mall, Near Vijay Nagar Square, Indore';
        $splitRes = $this->actingAs($customer)->postJson('/api/v1/customer/addresses', [
            'recipient_name' => 'Asha Patel',
            'phone' => '9876501122',
            'address_line_1' => $longAddr,
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452010',
        ])->assertCreated();

        $l1 = (string) $splitRes->json('address.address_line_1');
        $l2 = (string) $splitRes->json('address.address_line_2');
        $this->assertLessThanOrEqual(100, mb_strlen($l1));
        $this->assertGreaterThan(0, mb_strlen($l2));
        $this->assertLessThanOrEqual(100, mb_strlen($l2));

        // 3. Guest checkout accepts long address_line_1 + address_line_2 and snapshots split lines onto Order
        $guestRes = $this->postJson('/api/v1/marketplace/guest-checkout', [
            'name' => 'Kiran Verma',
            'email' => 'kiran.addrtest@riyanshliving.test',
            'phone' => '9826112233',
            'dob' => '1992-05-14',
            'accepted_terms' => true,
            'address_line_1' => $longAddr,
            'address_line_2' => 'Landmark Temple',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452010',
            'payment_method' => 'cod',
            'shipping_method' => 'standard',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ])->assertCreated();

        $snap1 = (string) $guestRes->json('order.shipping_address_snapshot.address_line_1');
        $snap2 = (string) $guestRes->json('order.shipping_address_snapshot.address_line_2');
        $this->assertLessThanOrEqual(100, mb_strlen($snap1));
        $this->assertGreaterThan(0, mb_strlen($snap2));
        $this->assertLessThanOrEqual(100, mb_strlen($snap2));
    }
}
