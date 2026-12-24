<?php

namespace App\Cms\Content;

use App\Models\Revision;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * Публикует черновики, время которых пришло. Запускают его cron раз в минуту, а без cron посещения сайта.
 */
class ScheduledPublisher
{
    /** @return Builder<Revision> */
    public function due(): Builder
    {
        return Revision::query()->drafts()->whereNotNull('publish_at')->where('publish_at', '<=', now());
    }

    public function run(float $seconds = 20): int
    {
        $until = microtime(true) + $seconds;
        $published = 0;

        foreach ($this->due()->orderBy('publish_at')->pluck('id') as $id) {
            if (microtime(true) > $until) {
                break;
            }

            $draft = Revision::query()->find($id);

            // Модуль выключен: опубликуем, когда его включат снова.
            if (! $record = $draft?->record()) {
                continue;
            }

            try {
                $published += $record->publishDraft($draft) ? 1 : 0;
            } catch (Throwable $e) {
                // Повторять каждую минуту бесполезно: причину исправит только человек, он увидит её в черновике.
                $draft->update(['publish_at' => null, 'problem' => mb_substr($e instanceof DraftProblem ? $e->getMessage() : __('revisions.publish_failed'), 0, 500)]);
                $e instanceof DraftProblem ?: report($e);
            }
        }

        return $published;
    }
}
