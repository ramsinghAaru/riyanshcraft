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
use App\Services\RazorpayService;
use Carbon\Carbon;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
        $this->seed(PlatformSeeder::class);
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
            'mobile_number' => '9111222333',
            'password' => 'Secret@123',
            'password_confirmation' => 'Secret@123',
            'business_address' => '12 Rajwada Road',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452002',
            'business_type' => 'Proprietorship',
        ]);
        $res1->assertCreated();

        $res2 = $this->postJson('/api/v1/auth/register/vendor', [
            'full_name' => 'Neha Joshi',
            'business_name' => 'Vindhya Macrame Art',
            'email' => 'neha@vindhya.in',
            'mobile_number' => '9111222444',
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
            'mobile_number' => '9111333555',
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
            'mobile_number' => '9111444666',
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
        $this->assertSame(120.0, (float) $checkoutRes->json('order.shipping_total'));

        // 2. Vendor packs and ships with courier & AWB tracking number
        $this->actingAs($vendor->user)->postJson("/api/v1/vendor/orders/{$vendorOrder->id}/shipment", [
            'courier_name' => 'Delhivery',
            'tracking_number' => 'DLV99887766',
            'status' => 'in_transit',
            'location' => 'Indore Hub',
        ])->assertOk();

        $this->assertSame('shipped', $vendorOrder->fresh()->status);
        $this->assertSame('DLV99887766', $vendorOrder->shipment->fresh()->tracking_number);
        $this->assertCount(2, $vendorOrder->shipment->fresh()->shipping_timeline);

        // 3. Vendor marks package delivered -> syncs vendorOrder & parent Order
        $this->actingAs($vendor->user)->postJson("/api/v1/vendor/orders/{$vendorOrder->id}/shipment", [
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

        // 1. Vendor creates a new product -> saved as pending_approval (cannot be published directly)
        $createRes = $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products', [
            'category_id' => $category->id,
            'name' => 'Handwoven 4mm Boho Mirror Frame',
            'sku' => 'MOD-001',
            'regular_price' => 1800,
            'sale_price' => 1499,
            'stock_quantity' => 12,
        ])->assertCreated();

        $prodId = $createRes->json('product.id');
        $prodSlug = $createRes->json('product.slug');
        $this->assertSame('pending_approval', $createRes->json('product.status'));

        // Public detail & cart must block unapproved product
        $this->getJson("/api/v1/marketplace/products/{$prodSlug}")->assertForbidden();
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', ['product_id' => $prodId, 'quantity' => 1])->assertUnprocessable();

        // 2. Vendor edits the product before approval
        $this->actingAs($vendor->user)->postJson("/api/v1/vendor/products/{$prodId}", [
            'name' => 'Handwoven 4mm Boho Round Mirror',
            'sale_price' => 1399,
            'stock_quantity' => 20,
        ])->assertOk()->assertJsonPath('product.name', 'Handwoven 4mm Boho Round Mirror');

        // 3. Super Admin approves product -> now publicly active and purchasable
        $this->actingAs($admin)->postJson("/api/v1/admin/products/{$prodId}/approve")->assertOk();
        $this->getJson("/api/v1/marketplace/products/{$prodSlug}")->assertOk();

        // 4. Category-wise Bulk Upload -> creates batch under category as pending_approval, then Admin bulk approves
        $bulkRes = $this->actingAs($vendor->user)->postJson('/api/v1/vendor/products/bulk', [
            'category_id' => $category->id,
            'items' => [
                ['sku' => 'BLK-MAC-101', 'name' => 'Bulk Macrame Key Holder', 'regular_price' => 799, 'sale_price' => 599, 'stock_quantity' => 15],
                ['sku' => 'BLK-MAC-102', 'name' => 'Bulk Macrame Shelf Hanger', 'regular_price' => 1199, 'sale_price' => 949, 'stock_quantity' => 10],
            ],
        ])->assertCreated();

        $this->assertSame(2, $bulkRes->json('count'));
        $bulkIds = collect($bulkRes->json('products'))->pluck('id')->all();
        foreach ($bulkIds as $bId) {
            $this->assertSame('pending_approval', Product::findOrFail($bId)->status);
            $this->assertSame($category->id, Product::findOrFail($bId)->category_id);
        }

        $this->actingAs($admin)->postJson('/api/v1/admin/products/bulk-approve', [
            'product_ids' => $bulkIds,
        ])->assertOk();

        foreach ($bulkIds as $bId) {
            $this->assertSame('active', Product::findOrFail($bId)->status);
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
        $this->assertSame('DT-AAA-101', $rows[0]['sku']);
        $this->assertSame('DT-CCC-103', $rows[1]['sku']);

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
        $this->assertSame('DT-BBB-102', $vendorRows[0]['sku']);
        $this->assertSame($vendor->id, $vendorRows[0]['vendor_profile_id']);

        // 4. Another vendor must NOT see the first vendor's products
        $this->postJson('/api/v1/auth/register/vendor', [
            'full_name' => 'Isolated Seller',
            'business_name' => 'Isolated Looms',
            'email' => 'isolated.vendor@riyanshliving.com',
            'mobile_number' => '9898989898',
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

        // 6. Verify statutory Indian Govt compliance pages are seeded & served
        $this->getJson('/api/v1/cms/pages/grievance-compliance')
            ->assertOk()
            ->assertJsonPath('page.slug', 'grievance-compliance');
        $this->getJson('/api/v1/cms/pages/privacy-policy')
            ->assertOk()
            ->assertJsonPath('page.slug', 'privacy-policy');
        $this->getJson('/api/v1/cms/pages/terms-conditions')
            ->assertOk()
            ->assertJsonPath('page.slug', 'terms-conditions');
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
            ->assertSee('Custom Admin Brand Title — RIYANSH LIVING', false);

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

    public function test_online_payment_applies_prepaid_discount_only_on_razorpay_and_respects_admin_settings(): void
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

        // 1. Default settings expose 5% online payment discount & 500 cap on marketplace home
        $this->getJson('/api/v1/marketplace/home')
            ->assertOk()
            ->assertJsonPath('platform.online_payment_discount_percent', 5)
            ->assertJsonPath('platform.online_payment_discount_max', 500);

        // 2. COD order gets NO online payment discount (2 * 1000 + 60 shipping = 2060)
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
        $this->assertSame(2060.0, (float) $codRes->json('order.grand_total'));

        // 3. Razorpay Online Payment order gets 5% off product subtotal only (2000 -> 100 off; shipping 60 unchanged => 1960)
        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 2,
        ])->assertOk();

        $onlineRes = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'razorpay',
            'shipping_method' => 'standard',
        ])->assertCreated();

        $this->assertSame(100.0, (float) $onlineRes->json('order.online_payment_discount'));
        $this->assertSame(100.0, (float) $onlineRes->json('order.discount_total'));
        $this->assertSame(1960.0, (float) $onlineRes->json('order.grand_total'));
        $this->assertSame(196000, (int) $onlineRes->json('razorpay_order.amount'));

        // 4. Super Admin updates online payment discount to 10% capped at ₹150
        $this->actingAs($admin)->putJson('/api/v1/admin/settings', [
            'settings' => [
                'online_payment_discount_percent' => '10',
                'online_payment_discount_max' => '150',
            ],
        ])->assertOk();

        $this->actingAs($customer)->postJson('/api/v1/customer/cart', [
            'product_id' => $product->id,
            'quantity' => 2,
        ])->assertOk();

        $cappedRes = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'razorpay',
            'shipping_method' => 'standard',
        ])->assertCreated();

        $this->assertSame(150.0, (float) $cappedRes->json('order.online_payment_discount'));
        $this->assertSame(1910.0, (float) $cappedRes->json('order.grand_total'));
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
            'payment_method' => 'razorpay',
        ])->assertOk()
            ->assertJsonPath('pincode', '110001')
            ->assertJsonPath('recommended_courier', 'xpressbees_surface');

        $srCost = (float) collect($bothQuote->json('options'))->firstWhere('code', 'shiprocket')['shipping_cost'];
        $xbsCost = (float) collect($bothQuote->json('options'))->firstWhere('code', 'xpressbees_surface')['shipping_cost'];
        $this->assertLessThan($srCost, $xbsCost);

        // Selecting Shiprocket instead of XpressBees changes shipping cost at checkout cleanly
        $srOrderRes = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'razorpay',
            'courier_partner' => 'shiprocket',
        ])->assertCreated();

        $this->assertSame('shiprocket', $srOrderRes->json('order.courier_partner'));
        $this->assertSame($srCost, (float) $srOrderRes->json('order.shipping_total'));

        // Re-cart and verify Vendor books XpressBees AWB & Admin switches to Shiprocket AWB
        $vendorOrderId = $srOrderRes->json('order.vendor_orders.0.id');

        $vendorBookRes = $this->actingAs($vendor->user)->postJson("/api/v1/vendor/orders/{$vendorOrderId}/book-courier", [
            'courier_partner' => 'xpressbees_surface',
            'notes' => 'Packed in corrugated box',
        ])->assertOk()
            ->assertJsonPath('shipment.courier_partner', 'xpressbees_surface')
            ->assertJsonPath('shipment.api_mode', 'testing');
        $this->assertStringStartsWith('XBS-', $vendorBookRes->json('shipment.tracking_number'));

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

        // 2. Bulk Template CSV exposes full courier headers
        $tplRes = $this->actingAs($vendor->user)->get('/api/v1/vendor/products/bulk-template?category_id=' . $cat->id)
            ->assertOk();
        $this->assertStringContainsString('length_cm,breadth_cm,height_cm,hsn_code,estimated_dispatch_days,courier_enabled,courier_note,shipping_info', $tplRes->getContent());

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
                    'weight_grams' => 18000,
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

        $p1 = Product::where('sku', 'BULK-COUR-01')->firstOrFail();
        $p2 = Product::where('sku', 'BULK-COUR-02')->firstOrFail();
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

        // 1. Customer Sign Up with delivery address & pincode auto-creates default CustomerAddress
        $regRes = $this->postJson('/api/v1/auth/register/customer', [
            'name' => 'Meera Nair',
            'email' => 'meera.signup@example.com',
            'phone' => '9893011223',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'address_line_1' => '45 Palasia Square',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
        ])->assertCreated()
            ->assertJsonPath('user.primary_role', 'customer')
            ->assertJsonPath('user.pincode', '452001');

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

        // CSV template contains clean product packaging notes instead of third-party courier names
        $tplRes = $this->actingAs($vendorUser)->get('/api/v1/vendor/products/bulk-template?category_id=' . $cat->id)
            ->assertOk();
        $this->assertStringNotContainsString('Shadowfax', $tplRes->getContent());
        $this->assertStringNotContainsString('XpressBees', $tplRes->getContent());
        $this->assertStringContainsString('Rigid box with foam & corner protection', $tplRes->getContent());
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

        // Storefront detail shows website_sale_price = 800 + (80 + 50) = 930, website_regular_price = 1000 + (100 + 50) = 1150
        $this->getJson("/api/v1/marketplace/products/{$product->slug}")
            ->assertOk()
            ->assertJsonPath('product.platform_price_amount', 130)
            ->assertJsonPath('product.website_sale_price', 930)
            ->assertJsonPath('product.website_regular_price', 1150);

        // Price filter uses combined website sale price
        $this->getJson('/api/v1/marketplace/products?q=PLAT-PRICE-01&min_price=900&max_price=950')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // 2. Admin overrides platform_price directly on this product to ₹75
        $this->actingAs($admin)->postJson("/api/v1/admin/products/{$product->id}", [
            'platform_price' => 75,
        ])->assertOk()
            ->assertJsonPath('product.website_sale_price', 875);

        // 3. Cart & COD order use website_sale_price (₹875), recording ₹75 in VendorOrder.platform_fee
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
            ->assertJsonPath('subtotal', 875);

        $ordRes = $this->actingAs($customer)->postJson('/api/v1/customer/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
            'shipping_method' => 'standard',
        ])->assertCreated();

        $this->assertEquals(875.0, (float) $ordRes->json('order.subtotal'));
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
}
