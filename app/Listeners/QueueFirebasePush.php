<?php

namespace App\Listeners;

use App\Jobs\SendFirebasePush;
use App\Models\FirebasePushDevice;
use App\Models\FirebasePushSetting;
use App\Models\User;
use App\Notifications\MarketplaceAlertNotification;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class QueueFirebasePush
{
    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'database' || ! $event->notification instanceof MarketplaceAlertNotification || ! $event->notifiable instanceof User) {
            return;
        }

        try {
            if (! Schema::hasTable('firebase_push_settings') || ! FirebasePushSetting::whereKey(1)->where('enabled', true)->exists()) {
                return;
            }

            $devices = FirebasePushDevice::where('user_id', $event->notifiable->getKey())
                ->get(['id', 'personal_access_token_id']);

            foreach ($devices as $device) {
                SendFirebasePush::dispatch($device->id, $device->personal_access_token_id, $event->notification->id)->afterCommit();
            }
        } catch (Throwable $exception) {
            Log::warning('Could not queue marketplace push notification.', ['exception_type' => $exception::class]);
        }
    }
}
