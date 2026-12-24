<?php

namespace App\Http\Middleware;

use App\Cms\Content\ScheduledPublisher;
use App\Cms\Install\Installer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/** Публикация по времени на хостинге без cron: раз в минуту смотрит, не пора ли, и публикует после ответа посетителю. */
class PublishScheduled
{
    protected const CHECK_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        if (Installer::isInstalled() && rescue(fn () => Cache::add('cms.publish-checked', true, self::CHECK_SECONDS) && app(ScheduledPublisher::class)->due()->exists(), false, report: false)) {
            defer(fn () => app(ScheduledPublisher::class)->run(seconds: 10))->always();
        }

        return $next($request);
    }
}
