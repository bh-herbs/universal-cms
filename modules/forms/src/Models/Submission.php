<?php

namespace Modules\Forms\Models;

use App\Cms\Cache\NotOnSite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Заявка. Подписи полей хранятся вместе с ответами: форму могут изменить, а заявка должна читаться.
 *
 * @property array<int, array{key: string, type: string, label: string, value: string}> $data
 * @property array<int, string>|null $notify_pending каналы, по которым уведомление ещё не ушло; null, если уведомления не настроены
 */
class Submission extends Model implements NotOnSite
{
    protected $table = 'form_submissions';

    protected $fillable = ['form_id', 'data', 'page_url', 'notify_error', 'notify_pending', 'notify_at', 'read_at'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'read_at' => 'datetime',
            'notify_pending' => 'array',
            'notify_attempts' => 'integer',
            'notify_at' => 'datetime',
            'notify_locked_until' => 'datetime',
        ];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function scopeUnread(Builder $query): void
    {
        $query->whereNull('read_at');
    }

    /** Уведомления, которые пора отправить. */
    public function scopeDue(Builder $query): void
    {
        $query->where('notify_at', '<=', now())->unlocked();
    }

    /** Заявки, уведомления о которых сейчас никто не отправляет. */
    public function scopeUnlocked(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query->whereNull('notify_locked_until')->orWhere('notify_locked_until', '<', now()));
    }

    /** @return 'none'|'sent'|'sending'|'waiting'|'failed' */
    public function notifyState(): string
    {
        return match (true) {
            (bool) $this->notify_locked_until?->isFuture() => 'sending',
            $this->notify_at !== null => 'waiting',
            filled($this->notify_error) => 'failed',
            $this->notify_pending === null => 'none',
            default => 'sent',
        };
    }

    /** Короткая строка для списка заявок. */
    public function summary(): string
    {
        $values = array_filter(array_map(
            fn (array $item) => in_array($item['type'], ['checkbox', 'consent'], true) ? '' : trim((string) $item['value']),
            $this->data ?? [],
        ));

        return mb_strimwidth(implode(' · ', $values), 0, 140, '…');
    }

    /** Текст для письма и Telegram. */
    public function asText(): string
    {
        return implode("\n", array_map(
            fn (array $item) => $item['label'].': '.(str_contains($item['value'], "\n") ? "\n" : '').($item['value'] === '' ? '—' : $item['value']),
            $this->data ?? [],
        ));
    }
}
