<?php

namespace Modules\Forms\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Modules\Forms\Models\Submission;
use Modules\Forms\Notifier;
use Symfony\Component\HttpFoundation\Response;

/**
 * Повторяет неудавшиеся уведомления на хостинге без cron: раз в минуту смотрит, не пора ли, и отправляет их
 * после ответа посетителю.
 */
class RetryNotifications
{
    protected const CHECK_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        if (Cache::add('forms.notifications-checked', true, self::CHECK_SECONDS) && Submission::query()->due()->exists()) {
            defer(fn () => app(Notifier::class)->notifyDue(limit: 5, seconds: 10))->always();
        }

        return $next($request);
    }
}
