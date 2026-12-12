<?php

namespace Tests\Feature;

use App\Jobs\SendFirebasePush;
use App\Models\FirebasePushDevice;
use App\Models\FirebasePushSetting;
use App\Models\User;
use App\Notifications\MarketplaceAlertNotification;
use App\Services\FirebasePushService;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class FirebasePushTest extends TestCase
{
    use RefreshDatabase;

    private const WEB_OPTIONS = [
        'apiKey' => 'firebase-public-key',
        'appId' => '1:123456789:web:abcdef',
        'messagingSenderId' => '123456789',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlatformSeeder::class);
    }

    public function test_only_admins_can_upload_configuration_and_clients_receive_only_public_options(): void
    {
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();
        $this->actingAs($customer)->getJson('/api/v1/admin/firebase-push')->assertForbidden();

        $admin = User::where('email', 'admin@riyanshliving.com')->firstOrFail();
        $credentials = $this->credentials();
        $result = $this->actingAs($admin)->post('/api/v1/admin/firebase-push', [
            'enabled' => '1',
            'clients' => json_encode(['web' => $this->webOptions()], JSON_THROW_ON_ERROR),
            'service_account' => UploadedFile::fake()->createWithContent(
                'firebase-admin.json',
                json_encode(['type' => 'service_account', ...$credentials], JSON_THROW_ON_ERROR),
            ),
            'android_config' => UploadedFile::fake()->createWithContent('google-services.json', json_encode([
                'project_info' => ['project_id' => 'riyansh-test', 'project_number' => '123456789'],
                'client' => [[
                    'client_info' => [
                        'android_client_info' => ['package_name' => 'in.riyanshliving.app'],
                        'mobilesdk_app_id' => '1:123456789:android:abcdef',
                    ],
                    'api_key' => [['current_key' => 'android-public-key']],
                ]],
            ], JSON_THROW_ON_ERROR)),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('has_service_account', true)
            ->assertJsonPath('clients.android.appId', '1:123456789:android:abcdef')
            ->assertJsonMissingPath('service_account');

        $ciphertext = DB::table('firebase_push_settings')->value('service_account');
        $this->assertNotEmpty($ciphertext);
        $this->assertStringNotContainsString('PRIVATE KEY', $ciphertext);
        $this->assertStringNotContainsString($credentials['client_email'], $result->getContent());

        $this->getJson('/api/v1/push/firebase-config?platform=web')
            ->assertOk()
            ->assertJsonPath('options.projectId', 'riyansh-test')
            ->assertJsonPath('options.vapidKey', $this->webOptions()['vapidKey'])
            ->assertJsonMissingPath('service_account');
    }

    public function test_registration_replaces_rotated_installations_and_logout_removes_the_device(): void
    {
        $settings = $this->enableWebPush();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();
        $session = $customer->createToken('browser session');
        $this->withToken($session->plainTextToken);

        $request = ['platform' => 'web', 'configuration_id' => $settings->configurationId('web')];
        $this->putJson('/api/v1/auth/push-device', [...$request, 'configuration_id' => str_repeat('a', 64), 'installation_id' => 'old-browser-token'])
            ->assertConflict();
        $this->putJson('/api/v1/auth/push-device', [...$request, 'installation_id' => 'old-browser-token'])->assertNoContent();
        $this->putJson('/api/v1/auth/push-device', [...$request, 'installation_id' => 'new-browser-token'])->assertNoContent();

        $this->assertDatabaseCount('firebase_push_devices', 1);
        $device = FirebasePushDevice::firstOrFail();
        $this->assertSame($customer->id, $device->user_id);
        $this->assertSame('new-browser-token', $device->installation_id);
        $this->assertStringNotContainsString('new-browser-token', $device->getRawOriginal('installation_id'));

        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertDatabaseCount('firebase_push_devices', 0);
    }

    public function test_marketplace_alert_queues_a_session_bound_push_and_uses_firebase_http_v1(): void
    {
        Queue::fake([SendFirebasePush::class]);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake-access-token']),
            'https://fcm.googleapis.com/v1/projects/riyansh-test/messages:send' => Http::response(['name' => 'projects/riyansh-test/messages/123']),
        ]);

        $settings = $this->enableWebPush();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();
        $session = $customer->createToken('browser session')->accessToken;
        $device = FirebasePushDevice::create([
            'user_id' => $customer->id,
            'personal_access_token_id' => $session->id,
            'platform' => 'web',
            'configuration_id' => $settings->configurationId('web'),
            'installation_hash' => hash('sha256', 'browser-registration-token'),
            'installation_id' => 'browser-registration-token',
        ]);

        $customer->notify(new MarketplaceAlertNotification('Order shipped', 'The order is on its way.', 'order_status'));

        $notification = $customer->notifications()->firstOrFail();
        Queue::assertPushed(SendFirebasePush::class, fn (SendFirebasePush $job) => $job->deviceId === $device->id
            && $job->sessionId === $session->id && $job->notificationId === $notification->id);

        $job = new SendFirebasePush($device->id, $session->id, $notification->id);
        $job->handle(app(FirebasePushService::class));

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'fcm.googleapis.com')
            && $request->hasHeader('Authorization', 'Bearer fake-access-token')
            && $request['message']['fid'] === 'browser-registration-token'
            && $request['message']['notification']['title'] === 'Order shipped');

        $session->delete();
        $job->handle(app(FirebasePushService::class));
        Http::assertSentCount(2);
    }

    private function webOptions(): array
    {
        return [...self::WEB_OPTIONS, 'vapidKey' => str_repeat('A', 87)];
    }

    private function enableWebPush(): FirebasePushSetting
    {
        $settings = FirebasePushSetting::findOrFail(1);
        $settings->forceFill([
            'enabled' => true,
            'project_id' => 'riyansh-test',
            'clients' => ['web' => $this->webOptions()],
            'service_account' => $this->credentials(),
        ])->save();

        return $settings;
    }

    private function credentials(): array
    {
        $opensslConfig = tmpfile();
        fwrite($opensslConfig, "[req]\ndistinguished_name = req_distinguished_name\n[req_distinguished_name]\n");
        $options = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'config' => stream_get_meta_data($opensslConfig)['uri'],
        ];
        $key = openssl_pkey_new($options);
        $this->assertNotFalse($key);
        $this->assertTrue(openssl_pkey_export($key, $privateKey, null, $options));
        fclose($opensslConfig);

        return [
            'project_id' => 'riyansh-test',
            'client_email' => 'example@riyansh-test.iam.gserviceaccount.com',
            'private_key_id' => str_repeat('a', 40),
            'private_key' => $privateKey,
        ];
    }
}
