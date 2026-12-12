<?php

namespace App\Jobs;

use App\Models\FirebasePushDevice;
use App\Models\FirebasePushSetting;
use App\Services\FirebasePushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendFirebasePush implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(
        public int $deviceId,
        public int $sessionId,
        public string $notificationId,
    ) {}

    public function handle(FirebasePushService $push): void
    {
        $device = FirebasePushDevice::with('session')
            ->whereKey($this->deviceId)
            ->where('personal_access_token_id', $this->sessionId)
            ->first();

        if (! $device?->session || $device->session->expires_at?->isPast()) {
            return;
        }

        $lifetime = config('sanctum.expiration');
        if ($lifetime && $device->session->created_at->lte(now()->subMinutes($lifetime))) {
            return;
        }

        $notification = DatabaseNotification::find($this->notificationId);
        if (! $notification || $notification->notifiable_id != $device->user_id) {
            return;
        }

        $settings = FirebasePushSetting::find(1);
        if (! $settings?->enabled) {
            return;
        }

        $user = $notification->notifiable;
        if ($user?->status !== 'active') {
            return;
        }

        $path = match (true) {
            $user->hasRole('super_admin') => '/admin',
            $user->hasRole('vendor') => '/vendor/notifications',
            default => '/account',
        };

        try {
            $push->send(
                $settings,
                $device,
                (string) ($notification->data['title'] ?? 'RIYANSH LIVING'),
                (string) ($notification->data['message'] ?? 'You have a new notification.'),
                $path,
            );
        } catch (Throwable $exception) {
            if (! $this->job instanceof SyncJob) {
                throw $exception;
            }

            Log::warning('Firebase push delivery failed.', ['device_id' => $device->id]);
        }
    }
}
