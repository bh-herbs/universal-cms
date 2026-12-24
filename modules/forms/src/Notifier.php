<?php

namespace Modules\Forms;

use App\Cms\Mail\MailSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Modules\Forms\Models\Form;
use Modules\Forms\Models\Submission;
use RuntimeException;
use Throwable;

/**
 * Уведомления о заявке. Она уже в базе, поэтому любая ошибка здесь только записывается:
 * её видят в админке, а посетитель о ней не узнаёт.
 *
 * Каждый канал отправляется отдельно: если письмо ушло, а Telegram не ответил, повторяется только Telegram.
 * Первая попытка идёт сразу после ответа посетителю, следующие запускает cron, а без него посещения сайта.
 */
class Notifier
{
    /** Через сколько минут пробовать снова. Потом остаётся кнопка в админке. */
    public const RETRY_MINUTES = [5, 30, 120, 360, 1440];

    /** Секунд на ответ Telegram. Почта ограничена отдельно, в App\Cms\Mail\MailSettings. */
    protected const TELEGRAM_TIMEOUT = 5;

    protected const TELEGRAM_MAX_LENGTH = 4000;

    /** Столько минут заявку не берёт никто другой. Если процесс убит, она освободится сама. */
    protected const LOCK_MINUTES = 3;

    /** Что записать в новую заявку, чтобы её уведомления отправились. */
    public function plan(Form $form): array
    {
        $channels = $this->channels($form);

        return $channels ? ['notify_pending' => $channels, 'notify_at' => now()] : [];
    }

    /**
     * Отправляет то, что ещё не ушло.
     *
     * @param  bool  $force  не ждать назначенного времени: администратор нажал кнопку
     * @return bool все ли уведомления ушли
     */
    public function notify(Submission $submission, bool $force = false): bool
    {
        if (! $this->claim($submission, $force) || ! $submission = $submission->fresh('form')) {
            return false;
        }

        $configured = $this->channels($submission->form);
        // Канал могли отключить, пока заявка ждала.
        $pending = array_values(array_intersect($submission->notify_pending ?? $configured, $configured));
        $errors = [];

        foreach ($pending as $channel) {
            if ($error = $this->attempt($channel, $submission)) {
                $errors[$channel] = $error;

                continue;
            }

            // Записываем сразу: если процесс прервут, ушедшее письмо не придёт второй раз.
            $pending = array_values(array_diff($pending, [$channel]));
            $submission->update(['notify_pending' => $pending]);
        }

        $submission->forceFill([
            'notify_pending' => $pending,
            'notify_error' => $errors ? implode("\n", $errors) : null,
            'notify_locked_until' => null,
        ] + ($errors ? [] : ['notify_at' => null]))->save();

        return $errors === [];
    }

    /** Отправляет уведомления, время которых подошло. Останавливается, когда прошло $seconds секунд. */
    public function notifyDue(int $limit, int $seconds): void
    {
        $started = microtime(true);

        foreach (Submission::query()->due()->orderBy('notify_at')->limit($limit)->get() as $submission) {
            if (microtime(true) - $started >= $seconds) {
                return;
            }

            $this->notify($submission);
        }
    }

    /**
     * Занимает заявку: cron и посетитель могут взяться за неё одновременно, а уведомление должно уйти один раз.
     * Итог неудачи записываем заранее, на случай если сервер прервёт процесс.
     */
    protected function claim(Submission $submission, bool $force): bool
    {
        $delay = self::RETRY_MINUTES[(int) $submission->notify_attempts] ?? null;

        return Submission::query()
            ->whereKey($submission->getKey())
            ->where('notify_attempts', (int) $submission->notify_attempts)
            ->when($force, fn (Builder $query) => $query->unlocked(), fn (Builder $query) => $query->due())
            ->update([
                'notify_attempts' => min(255, $submission->notify_attempts + 1),
                'notify_at' => $delay ? now()->addMinutes($delay) : null,
                'notify_error' => __('forms::forms.errors.interrupted'),
                'notify_locked_until' => now()->addMinutes(self::LOCK_MINUTES),
            ]) === 1;
    }

    /** @return array<int, string> каналы, настроенные у формы */
    protected function channels(Form $form): array
    {
        return array_keys(array_filter([
            'email' => $form->emails() !== [],
            'telegram' => filled($form->telegram_token) && filled($form->telegram_chat_id),
        ]));
    }

    protected function attempt(string $channel, Submission $submission): ?string
    {
        try {
            match ($channel) {
                'email' => $this->email($submission),
                'telegram' => $this->telegram($submission),
            };

            return null;
        } catch (Throwable $e) {
            // Адрес Telegram содержит токен бота, а сообщение об ошибке — адрес. В лог и в базу токен попасть не должен.
            $reason = Str::limit((string) preg_replace('~bot\d+:[\w-]+~', 'bot***', $e->getMessage()), 500);
            Log::warning('Forms: '.$channel." notification failed: {$reason}");

            return ucfirst($channel).": {$reason}";
        }
    }

    protected function email(Submission $submission): void
    {
        $form = $submission->form;

        if (! MailSettings::configured()) {
            throw new RuntimeException(__('forms::forms.errors.mail_not_configured'));
        }

        $replyTo = collect($submission->data)->first(fn (array $item) => $item['type'] === 'email' && $item['value'] !== '')['value'] ?? null;

        Mail::raw($this->text($submission), function (Message $message) use ($form, $replyTo): void {
            $message->to($form->emails())->subject(__('forms::forms.notification.subject', ['form' => $form->name]));

            if ($replyTo && Validator::make(['email' => $replyTo], ['email' => 'email:rfc'])->passes()) {
                $message->replyTo($replyTo);
            }
        });
    }

    protected function telegram(Submission $submission): void
    {
        $form = $submission->form;

        $response = Http::connectTimeout(self::TELEGRAM_TIMEOUT)
            ->timeout(self::TELEGRAM_TIMEOUT)
            ->post("https://api.telegram.org/bot{$form->telegram_token}/sendMessage", [
                'chat_id' => $form->telegram_chat_id,
                'text' => mb_strimwidth($this->text($submission), 0, self::TELEGRAM_MAX_LENGTH, '…'),
                'link_preview_options' => ['is_disabled' => true],
            ]);

        if (! $response->successful() || $response->json('ok') !== true) {
            throw new RuntimeException($response->json('description') ?? 'HTTP '.$response->status());
        }
    }

    protected function text(Submission $submission): string
    {
        return implode("\n\n", array_filter([
            __('forms::forms.notification.title', ['form' => $submission->form->name, 'site' => cms_setting('site_name')]),
            $submission->asText(),
            $submission->page_url ? __('forms::forms.notification.page', ['url' => $submission->page_url]) : null,
        ]));
    }
}
