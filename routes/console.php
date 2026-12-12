<?php

use App\Jobs\DispatchOutreachCampaignJob;
use App\Models\EmailCampaign;
use Illuminate\Support\Facades\Schedule;

// Platform Charge marketplace uses event-driven & on-demand settlement tasks.
Schedule::command('media:cleanup-unused-staged')->hourly();

Schedule::call(function () {
    EmailCampaign::where('approval_status', 'approved')
        ->whereNotNull('scheduled_at')
        ->where('scheduled_at', '<=', now('Asia/Kolkata'))
        ->whereNull('started_at')
        ->pluck('id')
        ->each(fn (int $id) => DispatchOutreachCampaignJob::dispatch($id));
})->everyFiveMinutes()->name('outreach-scheduled-campaigns')->withoutOverlapping();
