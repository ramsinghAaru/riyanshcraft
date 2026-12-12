<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Shop;
use App\Models\TemporaryProductImage;
use App\Models\User;
use App\Models\VendorProfile;
use App\Services\ExcelXlsxService;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VendorCatalogUploadFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(PlatformSeeder::class);
    }

    private function createApprovedVendorUser(): array
    {
        $user = User::factory()->create([
            'email' => 'catalog-vendor@riyanshliving.test',
            'status' => 'active',
        ]);
        $vendorRoleId = DB::table('roles')->where('name', 'vendor')->value('id');
        $user->roles()->sync([$vendorRoleId]);

        $vendor = VendorProfile::create([
            'user_id' => $user->id,
            'vendor_code' => 'RL-VND-7788',
            'full_name' => 'Karan Shilpkar',
            'email' => $user->email,
            'mobile_number' => '9826099988',
            'business_name' => 'Malwa Heritage Studio',
            'business_type' => 'Proprietorship',
            'business_address' => '18 Artisan Lane, Indore',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
            'approval_status' => 'approved',
        ]);

        Shop::create([
            'vendor_profile_id' => $vendor->id,
            'name' => 'Malwa Heritage Studio',
            'slug' => 'malwa-heritage-studio',
            'city' => 'Indore',
            'state' => 'Madhya Pradesh',
            'pincode' => '452001',
            'status' => 'active',
        ]);

        return [$user, $vendor];
    }

    public function test_vendor_image_staging_prefilled_template_and_bulk_url_upload(): void
    {
        Storage::fake('public');
        [$vendorUser] = $this->createApprovedVendorUser();
        $vendorUser = $vendorUser->fresh(['roles', 'vendorProfile.shop']);
        $category = Category::firstOrFail();

        // 1. Stage multiple front product images first
        $img1 = UploadedFile::fake()->image('front-lantern.jpg', 800, 800);
        $img2 = UploadedFile::fake()->image('front-diya.png', 800, 800);

        $stageRes = $this->actingAs($vendorUser, 'sanctum')->post('/api/v1/vendor/products/stage-images', [
            'images' => [$img1, $img2],
        ]);

        $stageRes->assertStatus(201)
            ->assertJsonCount(2, 'images');

        $stagedUrls = collect($stageRes->json('images'))->pluck('url')->all();
        $this->assertStringContainsString('/storage/products/', $stagedUrls[0]);

        // 2. Empty Excel (.xlsx) template includes image_url & additional_image_urls headers
        $xlsxService = app(ExcelXlsxService::class);
        $emptyTplRes = $this->actingAs($vendorUser, 'sanctum')
            ->get('/api/v1/vendor/products/bulk-template?category_id=' . $category->id);
        $emptyTplRes->assertStatus(200)
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $tmpEmptyXlsx = tempnam(sys_get_temp_dir(), 'empty_tpl_') . '.xlsx';
        file_put_contents($tmpEmptyXlsx, $emptyTplRes->getContent());
        $parsedEmpty = $xlsxService->parseWorkbookRows($tmpEmptyXlsx);
        @unlink($tmpEmptyXlsx);
        $this->assertContains('image_url', $parsedEmpty['headers']);
        $this->assertContains('additional_image_urls', $parsedEmpty['headers']);

        // 3. Generate prefilled Excel (.xlsx) bulk template with staged images + direct URL
        $prefillRes = $this->actingAs($vendorUser, 'sanctum')->post('/api/v1/vendor/products/prefilled-template', [
            'category_id' => $category->id,
            'image_urls' => [
                $stagedUrls[0],
                'https://cdn.riyanshliving.test/crafts/brass-bowl.jpg',
            ],
        ]);

        $prefillRes->assertStatus(200)
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $tmpPrefillXlsx = tempnam(sys_get_temp_dir(), 'prefill_tpl_') . '.xlsx';
        file_put_contents($tmpPrefillXlsx, $prefillRes->getContent());
        $parsedPrefill = $xlsxService->parseWorkbookRows($tmpPrefillXlsx);
        @unlink($tmpPrefillXlsx);
        $this->assertCount(2, $parsedPrefill['rows']);
        $this->assertSame($stagedUrls[0], $parsedPrefill['rows'][0]['data']['image_url']);
        $this->assertSame('https://cdn.riyanshliving.test/crafts/brass-bowl.jpg', $parsedPrefill['rows'][1]['data']['image_url']);

        // 4A. Reject non-Excel formats (.csv, .txt, and spoofed .xlsx without valid OOXML workbook)
        $rejectedCsv = UploadedFile::fake()->createWithContent('catalog.csv', "sku,name,regular_price\nS1,Test Item,500");
        $this->actingAs($vendorUser, 'sanctum')->post('/api/v1/vendor/products/bulk', [
            'category_id' => $category->id,
            'template_file' => $rejectedCsv,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['template_file']);

        $spoofedXlsx = UploadedFile::fake()->createWithContent('fake.xlsx', "sku,name,regular_price\nS1,Spoofed Item,500");
        $this->actingAs($vendorUser, 'sanctum')->post('/api/v1/vendor/products/bulk', [
            'category_id' => $category->id,
            'template_file' => $spoofedXlsx,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['template_file']);

        $wrongHeaderXlsx = UploadedFile::fake()->createWithContent(
            'wrong-cols.xlsx',
            $xlsxService->generateWorkbookBinary(['col_a', 'col_b'], [['val1', 'val2']])
        );
        $this->actingAs($vendorUser, 'sanctum')->post('/api/v1/vendor/products/bulk', [
            'category_id' => $category->id,
            'template_file' => $wrongHeaderXlsx,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['template_file']);

        // 4B. Upload a real .xlsx workbook containing QC errors -> returns 422 QC report + downloadable Error Excel (.xlsx)
        $templateHeaders = $parsedPrefill['headers'];
        $badExcelBinary = $xlsxService->generateWorkbookBinary($templateHeaders, [
            ['', 'AB', 'RIYANSH LIVING', 1499, 1550, 5, 10, 650, 22, 22, 28, '4420', 2, 'yes', '', 'Ships pan India', 'Broken row', '', $stagedUrls[0], ''],
            ['MLW-QC-PASS', 'Handcrafted Terracotta Lantern', 'RIYANSH LIVING', 1499, 899, 5, 12, 650, 22, 22, 28, '4420', 2, 'yes', '', 'Ships pan India', 'Valid craft', '', $stagedUrls[0], ''],
            ['MLW-QC-BADIMG', 'Brass Bowl With Bad Image', 'RIYANSH LIVING', 1299, 799, 0, 8, 500, 20, 20, 10, '8306', 3, 'yes', '', 'Ships pan India', 'Invalid image URL', '', 'not-a-valid-url', ''],
        ]);
        $badExcelFile = UploadedFile::fake()->createWithContent('bad-catalog.xlsx', $badExcelBinary);

        $qcFailRes = $this->actingAs($vendorUser, 'sanctum')->post('/api/v1/vendor/products/bulk', [
            'category_id' => $category->id,
            'template_file' => $badExcelFile,
        ]);

        $qcFailRes->assertStatus(422)
            ->assertJsonPath('qc_passed', false)
            ->assertJsonPath('qc_report.total_rows', 3)
            ->assertJsonPath('qc_report.passed_count', 1)
            ->assertJsonPath('qc_report.error_count', 2)
            ->assertJsonPath('qc_report.rows.0.cell_errors.name.cell', 'B2')
            ->assertJsonPath('qc_report.rows.0.cell_errors.sale_price.cell', 'E2')
            ->assertJsonPath('qc_report.rows.2.cell_errors.image_url.cell', 'S4');

        $this->assertStringEndsWith('.xlsx', (string) $qcFailRes->json('error_file_filename'));
        $errXlsxBinary = base64_decode((string) $qcFailRes->json('error_xlsx_base64'), true);
        $this->assertNotFalse($errXlsxBinary);
        $this->assertStringStartsWith("PK\x03\x04", $errXlsxBinary);
        $this->assertNull(Product::where('client_sku', 'MLW-QC-PASS')->first());

        $tmpErrPath = tempnam(sys_get_temp_dir(), 'qc_err_') . '.xlsx';
        file_put_contents($tmpErrPath, $errXlsxBinary);
        try {
            $parsedErr = $xlsxService->parseWorkbookRows($tmpErrPath);
            $this->assertContains('qc_status', $parsedErr['headers']);
            $this->assertContains('qc_error_cells', $parsedErr['headers']);
            $this->assertContains('qc_errors', $parsedErr['headers']);

            $zip = new \ZipArchive();
            $this->assertTrue($zip->open($tmpErrPath) === true);
            $sheetXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();

            $this->assertStringContainsString('B2 (name)', $sheetXml);
            $this->assertStringContainsString('E2 (sale_price)', $sheetXml);
            $this->assertStringContainsString('S4 (image_url)', $sheetXml);
            // Failing cells highlighted red bold (s="2"), passing cells on same row stay normal (s="0")
            $this->assertMatchesRegularExpression('/<c r="B2"[^>]*s="2"/', $sheetXml);
            $this->assertMatchesRegularExpression('/<c r="E2"[^>]*s="2"/', $sheetXml);
            $this->assertMatchesRegularExpression('/<c r="D2"[^>]*s="0"/', $sheetXml);
            $this->assertMatchesRegularExpression('/<c r="S4"[^>]*s="2"/', $sheetXml);
            $this->assertMatchesRegularExpression('/<c r="B4"[^>]*s="0"/', $sheetXml);
        } finally {
            @unlink($tmpErrPath);
        }

        // 5. Dry-run QC Check Only (qc_only=1) on corrected Error Excel (.xlsx) with qc_error_cells column & identical client_sku
        $fixedHeaders = array_merge($templateHeaders, ['qc_status', 'qc_error_cells', 'qc_errors']);
        $fixedExcelBinary = $xlsxService->generateWorkbookBinary($fixedHeaders, [
            [
                'SHARED-CLIENT-SKU', 'Handcrafted Terracotta Lantern', 'RIYANSH LIVING', 1499, 899, 5, 12, 650, 22, 22, 28,
                '4420', 2, 'yes', '', 'Ships pan India', 'Warm clay lantern', 'Terracotta|Handmade',
                $stagedUrls[0], $stagedUrls[1] . '|https://cdn.riyanshliving.test/crafts/lantern-side.jpg',
                'ERROR', 'B2 (name), E2 (sale_price)', 'Fixed manually',
            ],
            [
                'SHARED-CLIENT-SKU', 'Hammered Brass Urli Bowl', 'RIYANSH LIVING', 1899, 1099, 0, 8, 900, 28, 28, 12,
                '8306', 3, 'yes', '', 'Ships pan India', 'Hammered brass bowl', 'Pure Brass|Matte',
                'https://cdn.riyanshliving.test/crafts/brass-bowl.jpg', '',
                'ERROR', 'S4 (image_url)', 'Fixed image_url',
            ],
        ]);

        $dryRunXlsx = UploadedFile::fake()->createWithContent('fixed-qc-only.xlsx', $fixedExcelBinary);
        $this->actingAs($vendorUser, 'sanctum')->post('/api/v1/vendor/products/bulk', [
            'category_id' => $category->id,
            'template_file' => $dryRunXlsx,
            'qc_only' => '1',
        ])->assertOk()
            ->assertJsonPath('qc_passed', true)
            ->assertJsonPath('qc_report.error_count', 0);

        $this->assertSame(0, Product::where('client_sku', 'SHARED-CLIENT-SKU')->count());

        // 6. Re-upload fixed Excel (.xlsx) -> same client_sku allowed cleanly; unique website Stock IDs auto-generated & published LIVE
        $excelFile = UploadedFile::fake()->createWithContent('filled-catalog.xlsx', $fixedExcelBinary);

        $bulkRes = $this->actingAs($vendorUser, 'sanctum')->post('/api/v1/vendor/products/bulk', [
            'category_id' => $category->id,
            'template_file' => $excelFile,
        ]);

        $bulkRes->assertStatus(201)
            ->assertJsonPath('qc_passed', true)
            ->assertJsonPath('qc_report.error_count', 0);

        $sharedBulkProducts = Product::where('client_sku', 'SHARED-CLIENT-SKU')->orderBy('id')->get();
        $this->assertCount(2, $sharedBulkProducts);
        $firstProduct = $sharedBulkProducts[0];
        $secondProduct = $sharedBulkProducts[1];
        $this->assertStringStartsWith('RL-STK-', $firstProduct->sku);
        $this->assertStringStartsWith('RL-STK-', $secondProduct->sku);
        $this->assertNotSame($firstProduct->sku, $secondProduct->sku);
        $this->assertSame('active', $firstProduct->status);
        $this->getJson("/api/v1/marketplace/products/{$firstProduct->slug}")->assertOk();

        $firstImages = ProductImage::where('product_id', $firstProduct->id)->orderBy('sort_order')->get();
        $this->assertCount(3, $firstImages);
        $this->assertTrue((bool) $firstImages[0]->is_primary);
        $this->assertSame($stagedUrls[0], $firstImages[0]->image_path);
        $this->assertFalse((bool) $firstImages[1]->is_primary);
        $this->assertSame('https://cdn.riyanshliving.test/crafts/lantern-side.jpg', $firstImages[2]->image_path);

        // 7. Single product submission using the SAME client_sku passes QC, generates distinct Website Stock ID, and publishes LIVE
        $singleRes = $this->actingAs($vendorUser, 'sanctum')->postJson('/api/v1/vendor/products', [
            'category_id' => $category->id,
            'client_sku' => 'SHARED-CLIENT-SKU',
            'name' => 'Hand-Painted Teak Key Holder',
            'regular_price' => 1199,
            'sale_price' => 699,
            'stock_quantity' => 15,
            'weight_grams' => 450,
            'length_cm' => 24,
            'breadth_cm' => 16,
            'height_cm' => 8,
            'short_description' => 'Seasoned teak wall key holder',
            'image_urls' => [
                $stagedUrls[1],
                'https://cdn.riyanshliving.test/crafts/keyholder-angle2.jpg',
            ],
        ]);

        $singleRes->assertStatus(201)
            ->assertJsonPath('qc_passed', true)
            ->assertJsonPath('product.status', 'active')
            ->assertJsonPath('product.client_sku', 'SHARED-CLIENT-SKU');
        $singleProduct = Product::findOrFail((int) $singleRes->json('product.id'));
        $this->assertStringStartsWith('RL-STK-', $singleProduct->sku);
        $this->assertNotSame($firstProduct->sku, $singleProduct->sku);
        $this->assertNotSame($secondProduct->sku, $singleProduct->sku);
        $singleImages = ProductImage::where('product_id', $singleProduct->id)->orderBy('sort_order')->get();
        $this->assertCount(2, $singleImages);
        $this->assertSame($stagedUrls[1], $singleImages[0]->image_path);
        $this->assertSame('https://cdn.riyanshliving.test/crafts/keyholder-angle2.jpg', $singleImages[1]->image_path);
    }

    public function test_one_by_one_temporary_image_compression_third_party_storage_and_unused_cleanup(): void
    {
        Storage::fake('public');
        Storage::fake('s3');
        [$vendorUser, $vendor] = $this->createApprovedVendorUser();
        $vendorUser = $vendorUser->fresh(['roles', 'vendorProfile.shop']);
        $category = Category::firstOrFail();

        // Generate an oversized noisy 1800x1200 PNG (> 1600px) so GD resizes <= 1600px and compresses size
        $tmpPng = tempnam(sys_get_temp_dir(), 'big_craft_') . '.png';
        $canvas = imagecreatetruecolor(1800, 1200);
        for ($y = 0; $y < 1200; $y += 20) {
            $col = imagecolorallocate($canvas, ($y * 7) % 255, ($y * 13) % 255, ($y * 19) % 255);
            imagefilledrectangle($canvas, 0, $y, 1799, min(1199, $y + 19), $col);
        }
        imagepng($canvas, $tmpPng, 0); // uncompressed large PNG
        imagedestroy($canvas);

        $oversizedUpload = new UploadedFile($tmpPng, 'giant-artisan-photo.png', 'image/png', null, true);

        // 1. One-by-one single endpoint uploads & compresses into temporary_product_images
        $oneRes = $this->actingAs($vendorUser, 'sanctum')->post('/api/v1/vendor/products/stage-image', [
            'image' => $oversizedUpload,
        ]);
        @unlink($tmpPng);

        $oneRes->assertStatus(201)
            ->assertJsonPath('image.storage_driver', 'public')
            ->assertJsonPath('image.is_used', false);

        $usedImgId = (int) $oneRes->json('image.id');
        $usedImgRecord = TemporaryProductImage::findOrFail($usedImgId);
        $this->assertLessThanOrEqual(2048, (int) $usedImgRecord->width);
        $this->assertLessThanOrEqual(2048, (int) $usedImgRecord->height);
        $this->assertSame(1800, (int) $usedImgRecord->width);
        $this->assertLessThan($usedImgRecord->original_size_bytes, $usedImgRecord->compressed_size_bytes);
        Storage::disk('public')->assertExists($usedImgRecord->storage_path);

        // 2. Stage a second unused image on local server and verify listing + manual delete
        $unusedManual = UploadedFile::fake()->image('unused-manual.jpg', 900, 900);
        $manualRes = $this->actingAs($vendorUser, 'sanctum')->post('/api/v1/vendor/products/stage-image', [
            'image' => $unusedManual,
        ])->assertStatus(201);
        $manualRecord = TemporaryProductImage::findOrFail((int) $manualRes->json('image.id'));

        $this->actingAs($vendorUser, 'sanctum')
            ->getJson('/api/v1/vendor/products/staged-images')
            ->assertOk()
            ->assertJsonCount(2, 'images');

        $this->actingAs($vendorUser, 'sanctum')
            ->deleteJson('/api/v1/vendor/products/staged-images/' . $manualRecord->id)
            ->assertOk();
        $this->assertNull(TemporaryProductImage::find($manualRecord->id));
        Storage::disk('public')->assertMissing($manualRecord->storage_path);

        // 3. Stage an unused expired local image AND use first image in a live Single Product
        $unusedExpiredLocal = TemporaryProductImage::findOrFail(
            (int) $this->actingAs($vendorUser, 'sanctum')->post('/api/v1/vendor/products/stage-image', [
                'image' => UploadedFile::fake()->image('expired-local.jpg', 800, 800),
            ])->assertStatus(201)->json('image.id')
        );

        $this->actingAs($vendorUser, 'sanctum')->postJson('/api/v1/vendor/products', [
            'category_id' => $category->id,
            'sku' => 'TMP-USED-01',
            'name' => 'Teak Wall Organizer',
            'regular_price' => 1499,
            'sale_price' => 899,
            'stock_quantity' => 10,
            'weight_grams' => 500,
            'short_description' => 'Handcrafted teak organizer',
            'image_urls' => [$usedImgRecord->url],
        ])->assertStatus(201);

        $this->assertTrue((bool) $usedImgRecord->fresh()->is_used);
        $this->assertNotNull($usedImgRecord->fresh()->used_product_id);

        // 4. Switch active driver to third-party storage (S3) and stage an unused S3 image
        PlatformSetting::setValue('storage_driver', 's3', 'string', 'storage', 'Active Storage Driver');
        $s3Res = $this->actingAs($vendorUser, 'sanctum')->post('/api/v1/vendor/products/stage-image', [
            'image' => UploadedFile::fake()->image('unused-s3.jpg', 1000, 1000),
        ])->assertStatus(201)
            ->assertJsonPath('image.storage_driver', 's3');

        $s3Record = TemporaryProductImage::findOrFail((int) $s3Res->json('image.id'));
        Storage::disk('s3')->assertExists($s3Record->storage_path);

        // Expire ALL records in time and run cleanup command
        TemporaryProductImage::query()->update(['expires_at' => now()->subHours(2)]);
        $this->artisan('media:cleanup-unused-staged')->assertExitCode(0);

        // Unused images on BOTH local server AND third-party S3 storage must be deleted
        $this->assertNull(TemporaryProductImage::find($unusedExpiredLocal->id));
        Storage::disk('public')->assertMissing($unusedExpiredLocal->storage_path);
        $this->assertNull(TemporaryProductImage::find($s3Record->id));
        Storage::disk('s3')->assertMissing($s3Record->storage_path);

        // Used image MUST remain intact on disk & in temporary table as used
        $this->assertNotNull(TemporaryProductImage::find($usedImgRecord->id));
        Storage::disk('public')->assertExists($usedImgRecord->storage_path);
    }
}
