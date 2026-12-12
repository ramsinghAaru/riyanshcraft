<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\FirebasePushDevice;
use App\Models\FirebasePushSetting;
use App\Services\FirebasePushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

class FirebasePushController extends Controller
{
    private const ANDROID_PACKAGE = 'in.riyanshliving.app';

    private const IOS_BUNDLE_ID = 'in.riyanshliving.riyanshLivingApp';

    public function config(Request $request): JsonResponse
    {
        $platform = $request->validate(['platform' => ['required', Rule::in(FirebasePushSetting::PLATFORMS)]])['platform'];
        $settings = FirebasePushSetting::findOrFail(1);
        $configurationId = $settings->configurationId($platform);

        return response()->json([
            'enabled' => $configurationId !== null,
            'configuration_id' => $configurationId,
            'options' => $configurationId ? [
                'projectId' => $settings->project_id,
                ...$settings->clients[$platform],
            ] : null,
        ])->header('Cache-Control', 'no-store');
    }

    public function registerDevice(Request $request): Response
    {
        $input = $request->validate([
            'installation_id' => ['required', 'string', 'min:16', 'max:128', 'regex:/^[A-Za-z0-9_-]+$/D'],
            'platform' => ['required', Rule::in(FirebasePushSetting::PLATFORMS)],
            'configuration_id' => ['required', 'string', 'size:64', 'regex:/^[0-9a-f]+$/D'],
        ]);
        $settings = FirebasePushSetting::findOrFail(1);
        abort_unless($settings->configurationId($input['platform']) === $input['configuration_id'], 409, 'Firebase settings changed. Reload the client and try again.');

        $session = $this->session($request);
        $installationHash = hash('sha256', $input['installation_id']);

        DB::transaction(function () use ($request, $session, $installationHash, $input) {
            abort_unless(PersonalAccessToken::whereKey($session->id)->lockForUpdate()->first(), 401);

            FirebasePushDevice::where('personal_access_token_id', $session->id)
                ->where('installation_hash', '!=', $installationHash)
                ->delete();

            FirebasePushDevice::updateOrCreate(['installation_hash' => $installationHash], [
                'user_id' => $request->user()->id,
                'personal_access_token_id' => $session->id,
                'platform' => $input['platform'],
                'configuration_id' => $input['configuration_id'],
                'installation_id' => $input['installation_id'],
            ]);
        }, 3);

        return response()->noContent();
    }

    public function unregisterDevice(Request $request): Response
    {
        FirebasePushDevice::where('personal_access_token_id', $this->session($request)->id)->delete();

        return response()->noContent();
    }

    public function settings(): JsonResponse
    {
        return response()->json($this->summarize(FirebasePushSetting::findOrFail(1)));
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $input = $request->validate([
            'enabled' => ['required', 'boolean'],
            'clients' => ['required', 'json', 'max:10000'],
            'service_account' => ['nullable', 'file', 'max:64'],
            'android_config' => ['nullable', 'file', 'max:128'],
            'remove_service_account' => ['nullable', 'boolean'],
        ]);

        $clients = json_decode($input['clients'], true, flags: JSON_THROW_ON_ERROR);
        $clients = Validator::make(['clients' => $clients], ['clients' => ['present', 'array:web,android,ios']])->validate()['clients'];

        $uploadedAccount = isset($input['service_account'])
            ? $this->readServiceAccount($input['service_account'])
            : null;
        $android = isset($input['android_config'])
            ? $this->readAndroidConfig($input['android_config'])
            : null;

        $settings = DB::transaction(function () use ($input, $clients, $uploadedAccount, $android) {
            $settings = FirebasePushSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            $account = $uploadedAccount ?? (($input['remove_service_account'] ?? false) ? null : $settings->service_account);
            $projectId = $account['project_id'] ?? null;

            if ($android) {
                if ($projectId && $android['project_id'] !== $projectId) {
                    throw ValidationException::withMessages(['android_config' => 'The Android file and service account must use the same Firebase project.']);
                }

                $projectId ??= $android['project_id'];
                $clients['android'] = $android['options'];
            }

            $clients = $this->validateClients($clients);
            if ($input['enabled'] && (! $account || $clients === [])) {
                throw ValidationException::withMessages(['enabled' => 'Upload a Firebase service-account JSON file and configure at least one client before enabling push.']);
            }

            $settings->forceFill([
                'enabled' => $input['enabled'],
                'project_id' => $projectId ?? $settings->project_id,
                'service_account' => $account,
                'clients' => $clients,
            ])->save();

            return $settings;
        });

        return response()->json($this->summarize($settings));
    }

    public function test(Request $request, FirebasePushService $push): JsonResponse
    {
        $platform = $request->validate(['platform' => ['required', Rule::in(FirebasePushSetting::PLATFORMS)]])['platform'];
        $settings = FirebasePushSetting::findOrFail(1);
        $configurationId = $settings->configurationId($platform);
        abort_unless($configurationId, 422, 'Enable push for the selected platform first.');

        $device = FirebasePushDevice::where('user_id', $request->user()->id)
            ->where('platform', $platform)
            ->where('configuration_id', $configurationId)
            ->whereHas('session', function ($query) {
                $query->where(fn ($expiry) => $expiry->whereNull('expires_at')->orWhere('expires_at', '>', now()));
                if ($lifetime = config('sanctum.expiration')) {
                    $query->where('created_at', '>', now()->subMinutes($lifetime));
                }
            })
            ->latest('updated_at')
            ->first();
        abort_unless($device, 422, 'Sign in with this admin account on the selected platform and enable push notifications first.');

        try {
            $sent = $push->send($settings, $device, 'RIYANSH LIVING push test', 'Your Firebase push notifications are connected.', '/admin');
        } catch (Throwable) {
            abort(502, 'Firebase rejected the test. Check the service account permissions and client configuration.');
        }

        abort_unless($sent, 422, 'The device registration expired. Re-enable notifications on that device.');

        return response()->json(['message' => 'Firebase accepted the test notification. Check the selected device.']);
    }

    private function summarize(FirebasePushSetting $settings): array
    {
        return [
            'enabled' => $settings->enabled,
            'project_id' => $settings->project_id,
            'has_service_account' => $settings->getRawOriginal('service_account') !== null,
            'clients' => $settings->clients ?? [],
        ];
    }

    private function session(Request $request): PersonalAccessToken
    {
        $session = $request->user()->currentAccessToken();
        abort_unless($session instanceof PersonalAccessToken, 403, 'A signed-in device session is required.');

        return $session;
    }

    private function readServiceAccount(UploadedFile $file): array
    {
        $account = Validator::make(['service_account' => $this->readJson($file, 'service_account')], [
            'service_account.type' => ['required', 'in:service_account'],
            'service_account.project_id' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9][a-z0-9-]+$/D'],
            'service_account.client_email' => ['required', 'email', 'max:255'],
            'service_account.private_key' => ['required', 'string', 'max:10000'],
            'service_account.private_key_id' => ['required', 'string', 'max:128', 'regex:/^[0-9a-f]+$/Di'],
        ])->validate()['service_account'];

        $key = openssl_pkey_get_private($account['private_key']);
        if (! $key || openssl_pkey_get_details($key)['type'] !== OPENSSL_KEYTYPE_RSA) {
            throw ValidationException::withMessages(['service_account' => 'The uploaded JSON does not contain a valid RSA private key.']);
        }

        return Arr::only($account, ['project_id', 'client_email', 'private_key', 'private_key_id']);
    }

    private function readAndroidConfig(UploadedFile $file): array
    {
        $data = $this->readJson($file, 'android_config');
        $androidClients = $data['client'] ?? [];
        $client = is_array($androidClients) ? collect($androidClients)->first(
            fn ($item) => data_get($item, 'client_info.android_client_info.package_name') === self::ANDROID_PACKAGE
        ) : null;
        $projectId = data_get($data, 'project_info.project_id');

        if (! $client || ! is_string($projectId) || ! preg_match('/^[a-z0-9][a-z0-9-]+$/D', $projectId)) {
            throw ValidationException::withMessages(['android_config' => 'Upload google-services.json for in.riyanshliving.app.']);
        }

        return [
            'project_id' => $projectId,
            'options' => [
                'apiKey' => data_get($client, 'api_key.0.current_key'),
                'appId' => data_get($client, 'client_info.mobilesdk_app_id'),
                'messagingSenderId' => data_get($data, 'project_info.project_number'),
            ],
        ];
    }

    private function readJson(UploadedFile $file, string $field): array
    {
        $data = json_decode($file->get(), true);

        if (! is_array($data) || array_is_list($data)) {
            throw ValidationException::withMessages([$field => 'Upload a valid Firebase JSON file.']);
        }

        return $data;
    }

    private function validateClients(array $clients): array
    {
        $validated = [];
        foreach ($clients as $platform => $options) {
            $allowedFields = $platform === 'web' ? 'apiKey,appId,messagingSenderId,vapidKey' : 'apiKey,appId,messagingSenderId';
            $validatedInput = Validator::make(['clients' => [$platform => $options]], [
                "clients.{$platform}" => ['required', "array:{$allowedFields}"],
                "clients.{$platform}.apiKey" => ['required', 'string', 'max:150', 'regex:/^[A-Za-z0-9_-]+$/D'],
                "clients.{$platform}.appId" => ['required', 'string', 'max:150', "regex:/^1:\\d+:{$platform}:[0-9a-f]+$/Di"],
                "clients.{$platform}.messagingSenderId" => ['required', 'string', 'regex:/^\\d{1,30}$/D'],
                "clients.{$platform}.vapidKey" => [$platform === 'web' ? 'required' : 'prohibited', 'string', 'regex:/^[A-Za-z0-9_-]{87}$/D'],
            ])->validate();
            $client = $validatedInput['clients'][$platform];

            if (explode(':', $client['appId'])[1] !== $client['messagingSenderId']) {
                throw ValidationException::withMessages(["clients.{$platform}.appId" => 'Firebase App ID and Sender ID must belong to the same project.']);
            }

            if ($platform === 'ios') {
                $client['iosBundleId'] = self::IOS_BUNDLE_ID;
            }
            ksort($client);
            $validated[$platform] = $client;
        }

        if (count(array_unique(array_column($validated, 'messagingSenderId'))) > 1) {
            throw ValidationException::withMessages(['clients' => 'All clients must use the same Firebase project and Sender ID.']);
        }

        return $validated;
    }
}
