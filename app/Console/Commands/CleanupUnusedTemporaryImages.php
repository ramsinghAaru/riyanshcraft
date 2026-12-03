<?php

namespace App\Console\Commands;

use App\Models\TemporaryProductImage;
use App\Services\MediaStorageService;
use Illuminate\Console\Command;

class CleanupUnusedTemporaryImages extends Command
{
    protected $signature = 'media:cleanup-unused-staged {--limit=250 : Max expired unused records per run}';

    protected $description = 'Delete expired unused temporary staged product images from local server storage and third-party object storage.';

    public function handle(MediaStorageService $mediaStorage): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $expired = TemporaryProductImage::where('is_used', false)
            ->where('expires_at', '<=', now())
            ->orderBy('expires_at')
            ->limit($limit)
            ->get();

        $deletedCount = 0;
        foreach ($expired as $record) {
            $mediaStorage->deleteStoredMedia(
                (string) $record->storage_driver,
                (string) $record->storage_path,
                (string) $record->url
            );
            $record->delete();
            $deletedCount++;
        }

        $this->info("Cleaned up {$deletedCount} expired unused temporary product image(s).");

        return self::SUCCESS;
    }
}
