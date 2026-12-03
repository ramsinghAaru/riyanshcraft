<?php

namespace App\Services;

use App\Models\PlatformSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
        $mime = (string) ($file->getMimeType() ?? '');

        if (str_starts_with($mime, 'image/') && (str_starts_with($directory, 'products') || str_starts_with($directory, 'categories'))) {
            $stored = $this->storeOptimizedProductImage($file, $directory);

            return $stored['public_path'];
        }

        if ($this->getDriver() === 's3') {
            $s3Config = $this->buildS3DiskConfig();
            if ($s3Config && ! $this->isS3DiskFaked()) {
                $disk = Storage::build($s3Config);
                $storedPath = $disk->putFile($directory, $file, 'public');
                if ($storedPath) {
                    return $this->resolveS3Url($s3Config, $storedPath);
                }
            }

            $storedPath = Storage::disk('s3')->putFile($directory, $file, 'public');
            if ($storedPath) {
                return $this->resolveDefaultS3Url($storedPath);
            }
        }

        $path = $file->store($directory, 'public');

        return '/storage/' . ltrim((string) $path, '/');
    }

    /**
     * Resize & adaptively compress product images based on size/dimensions,
     * then store to active driver (local public disk or third-party S3 object storage).
     */
    public function storeOptimizedProductImage(UploadedFile $file, string $directory, array $options = []): array
    {
        $directory = trim($directory, '/');
        $maxDimension = (int) ($options['max_dimension'] ?? 2048);
        $targetBytes = (int) ($options['target_bytes'] ?? (750 * 1024)); // High-quality HD target ceiling while still shrinking huge camera files

        $realPath = (string) $file->getRealPath();
        $originalBytes = (int) (@filesize($realPath) ?: $file->getSize() ?: 0);
        $origExt = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $origMime = (string) ($file->getMimeType() ?: 'image/jpeg');

        $finalBytes = null;
        $finalExt = in_array($origExt, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) ? $origExt : 'jpg';
        $finalMime = $origMime;
        $outWidth = null;
        $outHeight = null;

        if ($realPath !== '' && is_readable($realPath) && function_exists('imagecreatefromstring')) {
            $imgInfo = @getimagesize($realPath);
            if ($imgInfo !== false) {
                $srcW = (int) ($imgInfo[0] ?? 0);
                $srcH = (int) ($imgInfo[1] ?? 0);
                $imgType = (int) ($imgInfo[2] ?? 0);
                $outWidth = $srcW;
                $outHeight = $srcH;

                $needsResize = $srcW > $maxDimension || $srcH > $maxDimension;
                $needsCompress = $needsResize || $originalBytes > $targetBytes;

                if ($needsCompress) {
                    $gdImg = @$this->createGdImageFromPath($realPath, $imgType);
                    if ($gdImg) {
                        $srcW = imagesx($gdImg);
                        $srcH = imagesy($gdImg);
                        $needsResize = $srcW > $maxDimension || $srcH > $maxDimension;

                        if ($needsResize) {
                            $scale = min($maxDimension / max(1, $srcW), $maxDimension / max(1, $srcH));
                            $dstW = max(1, (int) round($srcW * $scale));
                            $dstH = max(1, (int) round($srcH * $scale));
                        } else {
                            $dstW = $srcW;
                            $dstH = $srcH;
                        }

                        $hasAlpha = $this->gdImageHasTransparency($gdImg, $imgType);
                        $workImg = $gdImg;

                        if ($needsResize) {
                            $resized = imagecreatetruecolor($dstW, $dstH);
                            if ($hasAlpha) {
                                imagealphablending($resized, false);
                                imagesavealpha($resized, true);
                                $transparent = imagecolorallocatealpha($resized, 255, 255, 255, 127);
                                imagefilledrectangle($resized, 0, 0, $dstW, $dstH, $transparent);
                            } else {
                                $white = imagecolorallocate($resized, 255, 255, 255);
                                imagefilledrectangle($resized, 0, 0, $dstW, $dstH, $white);
                            }
                            imagecopyresampled($resized, $gdImg, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
                            imagedestroy($gdImg);
                            $workImg = $resized;
                            $outWidth = $dstW;
                            $outHeight = $dstH;
                        }

                        $encoded = $this->encodeCompressedGdImage($workImg, $hasAlpha, $targetBytes, $needsResize || $imgType === IMAGETYPE_JPEG);
                        if ($encoded !== null) {
                            $candidateBytes = $encoded['bytes'];
                            if ($needsResize || strlen($candidateBytes) < $originalBytes) {
                                $finalBytes = $candidateBytes;
                                $finalExt = $encoded['ext'];
                                $finalMime = $encoded['mime'];
                            }
                        }

                        imagedestroy($workImg);
                    }
                }
            }
        }

        if ($finalBytes === null) {
            $raw = @file_get_contents($realPath);
            $finalBytes = $raw !== false ? $raw : '';
        }

        $filename = Str::random(24) . '.' . $finalExt;
        $storagePath = $directory . '/' . $filename;
        $compressedBytes = strlen($finalBytes);

        if ($this->getDriver() === 's3') {
            $s3Config = $this->buildS3DiskConfig();
            if ($s3Config && ! $this->isS3DiskFaked()) {
                $disk = Storage::build($s3Config);
                $disk->put($storagePath, $finalBytes, 'public');
                $s3Url = $this->resolveS3Url($s3Config, $storagePath);

                return [
                    'storage_driver' => 's3',
                    'storage_path' => $storagePath,
                    'public_path' => $s3Url,
                    'url' => $s3Url,
                    'mime_type' => $finalMime,
                    'original_size_bytes' => $originalBytes,
                    'compressed_size_bytes' => $compressedBytes,
                    'width' => $outWidth,
                    'height' => $outHeight,
                ];
            }

            Storage::disk('s3')->put($storagePath, $finalBytes, 'public');
            $s3Url = $this->resolveDefaultS3Url($storagePath);

            return [
                'storage_driver' => 's3',
                'storage_path' => $storagePath,
                'public_path' => $s3Url,
                'url' => $s3Url,
                'mime_type' => $finalMime,
                'original_size_bytes' => $originalBytes,
                'compressed_size_bytes' => $compressedBytes,
                'width' => $outWidth,
                'height' => $outHeight,
            ];
        }

        Storage::disk('public')->put($storagePath, $finalBytes);
        $publicPath = '/storage/' . ltrim($storagePath, '/');

        return [
            'storage_driver' => 'public',
            'storage_path' => $storagePath,
            'public_path' => $publicPath,
            'url' => url($publicPath),
            'mime_type' => $finalMime,
            'original_size_bytes' => $originalBytes,
            'compressed_size_bytes' => $compressedBytes,
            'width' => $outWidth,
            'height' => $outHeight,
        ];
    }

    public function deleteStoredMedia(string $storageDriver, string $storagePath, ?string $url = null): bool
    {
        $cleanPath = ltrim(trim($storagePath), '/');
        if (str_starts_with($cleanPath, 'storage/')) {
            $cleanPath = substr($cleanPath, strlen('storage/'));
        }
        if ($cleanPath === '' && $url) {
            $parsed = parse_url($url, PHP_URL_PATH) ?: '';
            $cleanPath = ltrim((string) preg_replace('#^/storage/#', '', $parsed), '/');
        }
        if ($cleanPath === '') {
            return false;
        }

        try {
            if ($storageDriver === 's3') {
                $s3Config = $this->buildS3DiskConfig();
                if ($s3Config && ! $this->isS3DiskFaked()) {
                    return Storage::build($s3Config)->delete($cleanPath);
                }

                return Storage::disk('s3')->delete($cleanPath);
            }

            return Storage::disk('public')->delete($cleanPath);
        } catch (Throwable) {
            return false;
        }
    }

    protected function isS3DiskFaked(): bool
    {
        try {
            return Storage::disk('s3') instanceof \Illuminate\Filesystem\FilesystemAdapter
                && str_contains(get_class(Storage::disk('s3')->getAdapter()), 'InMemory');
        } catch (Throwable) {
            return app()->runningUnitTests();
        }
    }

    protected function resolveDefaultS3Url(string $storedPath): string
    {
        $storedPath = ltrim($storedPath, '/');
        try {
            $url = Storage::disk('s3')->url($storedPath);
            if (is_string($url) && (str_starts_with($url, 'http://') || str_starts_with($url, 'https://'))) {
                return $url;
            }
        } catch (Throwable) {
            // fallback
        }
        $base = rtrim((string) config('filesystems.disks.s3.url', ''), '/');
        if ($base !== '') {
            return $base . '/' . $storedPath;
        }

        return '/storage/' . $storedPath;
    }

    protected function createGdImageFromPath(string $realPath, int $imgType)
    {
        $gdImg = match ($imgType) {
            IMAGETYPE_JPEG => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($realPath) : false,
            IMAGETYPE_PNG => function_exists('imagecreatefrompng') ? @imagecreatefrompng($realPath) : false,
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($realPath) : false,
            IMAGETYPE_GIF => function_exists('imagecreatefromgif') ? @imagecreatefromgif($realPath) : false,
            default => false,
        };
        if (! $gdImg) {
            $raw = @file_get_contents($realPath);
            $gdImg = $raw !== false ? @imagecreatefromstring($raw) : false;
        }
        if (! $gdImg) {
            return null;
        }

        if ($imgType === IMAGETYPE_JPEG && function_exists('exif_read_data') && is_readable($realPath)) {
            $exif = @exif_read_data($realPath);
            $orientation = (int) ($exif['Orientation'] ?? 1);
            $rotated = match ($orientation) {
                3 => @imagerotate($gdImg, 180, 0),
                6 => @imagerotate($gdImg, -90, 0),
                8 => @imagerotate($gdImg, 90, 0),
                default => false,
            };
            if ($rotated !== false) {
                imagedestroy($gdImg);
                $gdImg = $rotated;
            }
        }

        return $gdImg;
    }

    protected function gdImageHasTransparency($gdImg, int $imgType): bool
    {
        if (! in_array($imgType, [IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
            return false;
        }
        $w = imagesx($gdImg);
        $h = imagesy($gdImg);
        $stepX = max(1, (int) floor($w / 24));
        $stepY = max(1, (int) floor($h / 24));
        for ($x = 0; $x < $w; $x += $stepX) {
            for ($y = 0; $y < $h; $y += $stepY) {
                $rgba = imagecolorat($gdImg, $x, $y);
                $alpha = ($rgba >> 24) & 0x7F;
                if ($alpha > 0) {
                    return true;
                }
            }
        }

        return false;
    }

    protected function encodeCompressedGdImage($gdImg, bool $hasAlpha, int $targetBytes, bool $alreadyFlatCanvas = false): ?array
    {
        $qualityLadder = [92, 88, 84, 80]; // Maintain crisp studio-grade quality floor (>= 80)

        if ($hasAlpha && function_exists('imagewebp')) {
            $best = null;
            foreach ($qualityLadder as $q) {
                ob_start();
                imagewebp($gdImg, null, $q);
                $buf = ob_get_clean();
                if (is_string($buf) && $buf !== '') {
                    $best = ['bytes' => $buf, 'ext' => 'webp', 'mime' => 'image/webp'];
                    if (strlen($buf) <= $targetBytes) {
                        break;
                    }
                }
            }

            return $best;
        }

        if ($hasAlpha) {
            ob_start();
            imagepng($gdImg, null, 9);
            $buf = ob_get_clean();
            if (is_string($buf) && $buf !== '') {
                return ['bytes' => $buf, 'ext' => 'png', 'mime' => 'image/png'];
            }
        }

        $targetImg = $gdImg;
        $ownsCanvas = false;
        if (! $alreadyFlatCanvas) {
            $w = imagesx($gdImg);
            $h = imagesy($gdImg);
            $targetImg = imagecreatetruecolor($w, $h);
            $white = imagecolorallocate($targetImg, 255, 255, 255);
            imagefilledrectangle($targetImg, 0, 0, $w, $h, $white);
            imagecopy($targetImg, $gdImg, 0, 0, 0, 0, $w, $h);
            $ownsCanvas = true;
        }

        // Progressive JPEG preserves fine craft detail cleanly across browsers and mobile apps
        imageinterlace($targetImg, true);

        $best = null;
        foreach ($qualityLadder as $q) {
            ob_start();
            imagejpeg($targetImg, null, $q);
            $buf = ob_get_clean();
            if (is_string($buf) && $buf !== '') {
                $best = ['bytes' => $buf, 'ext' => 'jpg', 'mime' => 'image/jpeg'];
                if (strlen($buf) <= $targetBytes) {
                    break;
                }
            }
        }

        if ($ownsCanvas) {
            imagedestroy($targetImg);
        }

        return $best;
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
