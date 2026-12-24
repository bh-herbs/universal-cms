<?php

use App\Cms\Content\ScheduledPublisher;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Публикация по времени. Без cron это делают посещения сайта: middleware PublishScheduled.
Schedule::call(fn () => app(ScheduledPublisher::class)->run())->name('content:publish')->everyMinute();
