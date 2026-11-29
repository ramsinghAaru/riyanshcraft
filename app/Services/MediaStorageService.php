<?php

namespace App\Services;

use App\Models\PlatformSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MediaStorageService
{
    public function getDriver(): string
    {
        $driver = (string) PlatformSetting::getValue('storage_driver', 'public');
        return in_array($driver, ['public', 's3'], true) ? $driver : 'public';
    }

    public function getPublicConfig(): array
    {
        $encSecret = (string) PlatformSetting::getValue('storage_s3_secret', '');
        $plainSecret = $this->decryptSecret($encSecret);

        return [
            'storage_driver' => $this->getDriver(),
            'aws_access_key_id' => (string) PlatformSetting::getValue('storage_s3_key', env('AWS_ACCESS_KEY_ID', '')),
            'has_secret' => $plainSecret !== '',
            'secret_preview' => $plainSecret !== '' ? str_repeat('•', 10) . substr($plainSecret, -4) : '',
            'aws_default_region' => (string) PlatformSetting::getValue('storage_s3_region', env('AWS_DEFAULT_REGION', 'ap-south-1')),
            'aws_bucket' => (string) PlatformSetting::getValue('storage_s3_bucket', env('AWS_BUCKET', '')),
            'aws_url' => (string) PlatformSetting::getValue('storage_s3_url', env('AWS_URL', '')),
            'aws_endpoint' => (string) PlatformSetting::getValue('storage_s3_endpoint', env('AWS_ENDPOINT', '')),
            'aws_use_path_style_endpoint' => (bool) PlatformSetting::getValue('storage_s3_path_style', env('AWS_USE_PATH_STYLE_ENDPOINT', false)),
        ];
    }

    public function saveSettings(array $input): array
    {
        PlatformSetting::setValue('storage_driver', $input['storage_driver'] ?? 'public', 'string', 'storage', 'Active Storage Driver');
        PlatformSetting::setValue('storage_s3_key', trim((string) ($input['aws_access_key_id'] ?? '')), 'string', 'storage', 'S3 Access Key ID');

        $newSecret = trim((string) ($input['aws_secret_access_key'] ?? ''));
        if ($newSecret !== '') {
            PlatformSetting::setValue('storage_s3_secret', Crypt::encryptString($newSecret), 'string', 'storage', 'Encrypted S3 Secret Key');
        }

        PlatformSetting::setValue('storage_s3_region', trim((string) ($input['aws_default_region'] ?? 'ap-south-1')), 'string', 'storage', 'S3 Region');
        PlatformSetting::setValue('storage_s3_bucket', trim((string) ($input['aws_bucket'] ?? '')), 'string', 'storage', 'S3 Bucket Name');
        PlatformSetting::setValue('storage_s3_url', rtrim(trim((string) ($input['aws_url'] ?? '')), '/'), 'string', 'storage', 'S3 CDN / Public Base URL');
        PlatformSetting::setValue('storage_s3_endpoint', rtrim(trim((string) ($input['aws_endpoint'] ?? '')), '/'), 'string', 'storage', 'Custom S3 Endpoint URL');
        PlatformSetting::setValue('storage_s3_path_style', ! empty($input['aws_use_path_style_endpoint']), 'boolean', 'storage', 'Use Path-Style Endpoint');

        return $this->getPublicConfig();
    }

    public function buildS3DiskConfig(array $overrides = []): ?array
    {
        $encSecret = (string) PlatformSetting::getValue('storage_s3_secret', '');
        $storedSecret = $this->decryptSecret($encSecret);

        $key = trim((string) ($overrides['aws_access_key_id'] ?? PlatformSetting::getValue('storage_s3_key', env('AWS_ACCESS_KEY_ID', ''))));
        $secret = trim((string) (! empty($overrides['aws_secret_access_key']) ? $overrides['aws_secret_access_key'] : $storedSecret));
        $region = trim((string) ($overrides['aws_default_region'] ?? PlatformSetting::getValue('storage_s3_region', env('AWS_DEFAULT_REGION', 'ap-south-1'))));
        $bucket = trim((string) ($overrides['aws_bucket'] ?? PlatformSetting::getValue('storage_s3_bucket', env('AWS_BUCKET', ''))));
        $url = rtrim(trim((string) ($overrides['aws_url'] ?? PlatformSetting::getValue('storage_s3_url', env('AWS_URL', '')))), '/');
        $endpoint = rtrim(trim((string) ($overrides['aws_endpoint'] ?? PlatformSetting::getValue('storage_s3_endpoint', env('AWS_ENDPOINT', '')))), '/');
        $pathStyle = array_key_exists('aws_use_path_style_endpoint', $overrides)
            ? (bool) $overrides['aws_use_path_style_endpoint']
            : (bool) PlatformSetting::getValue('storage_s3_path_style', env('AWS_USE_PATH_STYLE_ENDPOINT', false));

        if ($key === '' || $secret === '' || $bucket === '') {
            return null;
        }

        return [
            'driver' => 's3',
            'key' => $key,
            'secret' => $secret,
            'region' => $region ?: 'ap-south-1',
            'bucket' => $bucket,
            'url' => $url !== '' ? $url : null,
            'endpoint' => $endpoint !== '' ? $endpoint : null,
            'use_path_style_endpoint' => $pathStyle,
            'visibility' => 'public',
            'throw' => true,
        ];
    }

    public function storePublicMedia(UploadedFile $file, string $directory): string
    {
        $directory = trim($directory, '/');

        if ($this->getDriver() === 's3') {
            $s3Config = $this->buildS3DiskConfig();
            if ($s3Config) {
                $disk = Storage::build($s3Config);
                $storedPath = $disk->putFile($directory, $file, 'public');
                if ($storedPath) {
                    return $this->resolveS3Url($s3Config, $storedPath);
                }
            }
        }

        $path = $file->store($directory, 'public');
        return '/storage/' . ltrim((string) $path, '/');
    }

    public function testS3Connection(array $overrides = []): array
    {
        if (! class_exists(\League\Flysystem\AwsS3V3\AwsS3V3Adapter::class)) {
            return [
                'ok' => false,
                'message' => 'AWS S3 Flysystem driver package is not installed on the server.',
            ];
        }

        $s3Config = $this->buildS3DiskConfig($overrides);
        if (! $s3Config) {
            return [
                'ok' => false,
                'message' => 'Please provide Access Key ID, Secret Access Key, and Bucket Name before testing.',
            ];
        }

        try {
            $disk = Storage::build($s3Config);
            $probeKey = '_riyansh_storage_probe_' . time() . '.txt';
            $disk->put($probeKey, 'RIYANSH LIVING S3 connection test OK');
            $exists = $disk->exists($probeKey);
            $disk->delete($probeKey);

            return [
                'ok' => (bool) $exists,
                'message' => $exists
                    ? "Connected to bucket '{$s3Config['bucket']}' ({$s3Config['region']}) successfully!"
                    : 'Upload probe did not verify on target bucket.',
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'message' => 'S3 connection failed: ' . $e->getMessage(),
            ];
        }
    }

    protected function resolveS3Url(array $s3Config, string $storedPath): string
    {
        $storedPath = ltrim($storedPath, '/');
        if (! empty($s3Config['url'])) {
            return rtrim($s3Config['url'], '/') . '/' . $storedPath;
        }
        if (! empty($s3Config['endpoint'])) {
            $ep = rtrim($s3Config['endpoint'], '/');
            return $s3Config['use_path_style_endpoint']
                ? "{$ep}/{$s3Config['bucket']}/{$storedPath}"
                : preg_replace('#^(https?://)#', '$1' . $s3Config['bucket'] . '.', $ep) . "/{$storedPath}";
        }

        return "https://{$s3Config['bucket']}.s3.{$s3Config['region']}.amazonaws.com/{$storedPath}";
    }

    protected function decryptSecret(string $stored): string
    {
        if ($stored === '') {
            return (string) env('AWS_SECRET_ACCESS_KEY', '');
        }
        try {
            return Crypt::decryptString($stored);
        } catch (Throwable) {
            return $stored;
        }
    }
}
