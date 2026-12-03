<?php

use Illuminate\Support\Facades\Schedule;

// Platform Charge marketplace uses event-driven & on-demand settlement tasks.
Schedule::command('media:cleanup-unused-staged')->hourly();
