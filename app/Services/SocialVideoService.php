<?php

namespace App\Services;

use App\Models\Product;
use App\Models\SocialPostMedia;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Throwable;

class SocialVideoService
{
    public function __construct(protected MediaStorageService $storage)
    {
    }

    public function capabilities(): array
    {
        $binary = (string) config('services.social_media.ffmpeg_binary', 'ffmpeg');
        $available = false;
        $version = null;

        try {
            $process = new Process([$binary, '-version']);
            $process->setTimeout(5);
            $process->run();
            if ($process->isSuccessful()) {
                $available = true;
                $firstLine = strtok($process->getOutput(), "\n");
                $version = $firstLine ? trim($firstLine) : 'ffmpeg available';
            }
        } catch (Throwable) {
            $available = false;
        }

        return [
            'ffmpeg_available' => $available,
            'ffmpeg_binary' => $binary,
            'ffmpeg_version' => $version,
            'browser_recorder_supported' => true,
            'max_upload_mb' => 64,
        ];
    }

    public function uploadVideo(
        UploadedFile $file,
        User $user,
        Product $product,
        string $format = 'uploaded',
        ?int $socialPostId = null
    ): SocialPostMedia {
        $path = $this->storage->storePublicMedia($file, "social/videos/admin-{$user->id}");

        return SocialPostMedia::create([
            'social_post_id' => $socialPostId,
            'user_id' => $user->id,
            'vendor_profile_id' => $product->vendor_profile_id,
            'product_id' => $product->id,
            'media_type' => 'promo_video',
            'template_key' => 'custom_upload',
            'file_path' => $path,
            'format' => $format,
            'mime_type' => $file->getClientMimeType() ?: 'video/mp4',
        ]);
    }

    public function uploadPoster(
        UploadedFile $file,
        User $user,
        Product $product,
        string $templateKey = 'royal_heritage',
        string $format = '1080x1080',
        ?int $socialPostId = null
    ): SocialPostMedia {
        $path = $this->storage->storePublicMedia($file, "social/posters/admin-{$user->id}");

        return SocialPostMedia::create([
            'social_post_id' => $socialPostId,
            'user_id' => $user->id,
            'vendor_profile_id' => $product->vendor_profile_id,
            'product_id' => $product->id,
            'media_type' => 'poster_image',
            'template_key' => $templateKey,
            'file_path' => $path,
            'format' => $format,
            'mime_type' => $file->getClientMimeType() ?: 'image/png',
        ]);
    }

    public function synthesizeFromProductImages(
        User $user,
        Product $product,
        string $aspect = '9:16',
        int $secondsPerSlide = 3,
        ?int $socialPostId = null
    ): array {
        $cap = $this->capabilities();
        if (! $cap['ffmpeg_available']) {
            return [
                'ok' => false,
                'reason' => 'ffmpeg_unavailable',
                'message' => 'Server FFmpeg binary is not installed. Use the built-in Browser Reel/Shorts Video Studio below to render & save a real video directly from product images, or upload your MP4/WebM video.',
            ];
        }

        $product->loadMissing('images');
        $imageFiles = [];
        foreach ($product->images->take(4) as $img) {
            $local = $this->resolveLocalPublicFile($img->image_path);
            if ($local && is_file($local)) {
                $imageFiles[] = $local;
            }
        }

        if (count($imageFiles) === 0) {
            return [
                'ok' => false,
                'reason' => 'no_local_images',
                'message' => 'No local product images found on server disk for FFmpeg synthesis. Please use the Browser Video Generator or upload an MP4 video.',
            ];
        }

        [$width, $height] = match ($aspect) {
            '16:9' => [1280, 720],
            '1:1' => [1080, 1080],
            default => [1080, 1920],
        };

        $relativeDir = "social/videos/admin-{$user->id}";
        Storage::disk('public')->makeDirectory($relativeDir);
        $filename = Str::slug($product->name) . '-' . now()->format('YmdHis') . '.mp4';
        $relativePath = "{$relativeDir}/{$filename}";
        $outputAbsPath = Storage::disk('public')->path($relativePath);

        $listFile = tempnam(sys_get_temp_dir(), 'ffconcat_');
        $lines = [];
        foreach ($imageFiles as $path) {
            $escaped = str_replace("'", "'\\''", str_replace('\\', '/', $path));
            $lines[] = "file '{$escaped}'";
            $lines[] = "duration {$secondsPerSlide}";
        }
        $lastEscaped = str_replace("'", "'\\''", str_replace('\\', '/', end($imageFiles)));
        $lines[] = "file '{$lastEscaped}'";
        file_put_contents($listFile, implode("\n", $lines));

        $titleText = str_replace(["'", ':'], ["\\'", '\\:'], mb_substr($product->name, 0, 42));
        $priceText = str_replace(["'", ':'], ["\\'", '\\:'], 'Rs. ' . number_format($product->effectivePrice(), 0));
        $vf = "scale={$width}:{$height}:force_original_aspect_ratio=decrease,pad={$width}:{$height}:(ow-iw)/2:(oh-ih)/2:color=#10271D,"
            . "drawbox=x=0:y=" . ($height - 230) . ":w={$width}:h=230:color=#10271D@0.86:t=fill,"
            . "drawtext=text='{$titleText}':fontcolor=#FCF9F8:fontsize=42:x=(w-text_w)/2:y=" . ($height - 175) . ","
            . "drawtext=text='{$priceText}  |  Buy Now on RIYANSH LIVING':fontcolor=#E9DFD0:fontsize=34:x=(w-text_w)/2:y=" . ($height - 105);

        $cmd = [
            $cap['ffmpeg_binary'],
            '-y',
            '-f', 'concat',
            '-safe', '0',
            '-i', $listFile,
            '-vf', $vf,
            '-c:v', 'libx264',
            '-pix_fmt', 'yuv420p',
            '-r', '30',
            $outputAbsPath,
        ];

        $process = new Process($cmd);
        $process->setTimeout(60);
        $process->run();
        @unlink($listFile);

        if (! $process->isSuccessful() || ! is_file($outputAbsPath)) {
            return [
                'ok' => false,
                'reason' => 'ffmpeg_failed',
                'message' => 'FFmpeg could not render video: ' . mb_substr($process->getErrorOutput(), 0, 220),
            ];
        }

        $media = SocialPostMedia::create([
            'social_post_id' => $socialPostId,
            'user_id' => $user->id,
            'vendor_profile_id' => $product->vendor_profile_id,
            'product_id' => $product->id,
            'media_type' => 'promo_video',
            'template_key' => 'ffmpeg_slideshow',
            'file_path' => '/storage/' . ltrim($relativePath, '/'),
            'format' => $aspect,
            'mime_type' => 'video/mp4',
        ]);

        return [
            'ok' => true,
            'media' => $media,
        ];
    }

    protected function resolveLocalPublicFile(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, '/storage/')) {
            $rel = substr($path, strlen('/storage/'));
            return Storage::disk('public')->path($rel);
        }

        if (str_starts_with($path, '/images/')) {
            return public_path(ltrim($path, '/'));
        }

        return null;
    }
}
