<?php

namespace Modules\Forms\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Modules\Forms\Models\Form;
use Modules\Forms\Notifier;
use Throwable;

/**
 * Принимает заявку. Порядок важен: сначала запись в базу, потом ответ посетителю и только затем уведомления.
 */
class SubmitController
{
    /** Поле-ловушка: человек его не видит, а бот заполняет. */
    public const HONEYPOT = 'website';

    /** Быстрее этого человек форму не заполнит. */
    public const MIN_SECONDS = 3;

    /** Заявок с одного IP за 10 минут, если в настройках не задано другое. */
    public const RATE_LIMIT = 5;

    protected const RATE_WINDOW = 600;

    public function __invoke(Request $request, Notifier $notifier, string $slug): RedirectResponse
    {
        $form = Form::query()->active()->where('slug', $slug)->firstOrFail();

        // Боту отвечаем как человеку, чтобы он не подбирал обход.
        if (filled($request->input(self::HONEYPOT))) {
            return $this->success($form);
        }

        if (! $this->tookEnoughTime($form, $request->input('_stamp'))) {
            return $this->failure($form, $request, __('forms::forms.errors.too_fast'));
        }

        $limit = max(1, (int) (cms_setting('forms_rate_limit') ?: self::RATE_LIMIT));
        $key = 'forms:'.sha1((string) $request->ip());

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return $this->failure($form, $request, __('forms::forms.errors.too_many', [
                'minutes' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60)),
            ]));
        }

        $validator = Validator::make($request->only('fields'), $form->rules(), attributes: $form->attributeNames());

        if ($validator->fails()) {
            return self::back($form->slug)->withInput($request->only('fields'))->withErrors($validator, self::errorBag($form->slug));
        }

        $values = $validator->validated()['fields'] ?? [];

        RateLimiter::hit($key, self::RATE_WINDOW);

        $submission = $form->submissions()->create([
            'data' => array_map(fn (array $field) => [
                'key' => $field['key'],
                'type' => $field['type'],
                'label' => $field['label'],
                'value' => in_array($field['type'], ['checkbox', 'consent'], true)
                    ? (filter_var($values[$field['key']] ?? false, FILTER_VALIDATE_BOOLEAN) ? '1' : '0')
                    : trim((string) ($values[$field['key']] ?? '')),
            ], $form->fieldList()),
            'page_url' => $this->pageUrl($request),
        ] + $notifier->plan($form));

        // Работника очереди на хостинге нет: уведомления уходят в этом же процессе, но уже после ответа посетителю.
        defer(fn () => $notifier->notify($submission))->always();

        return $this->success($form);
    }

    /** Подписанное время показа формы. Подделать его нельзя, поэтому бот не отправит форму мгновенно. */
    public static function stamp(Form $form): string
    {
        return Crypt::encryptString(now()->getTimestamp().'|'.$form->id);
    }

    public static function errorBag(string $slug): string
    {
        return 'form_'.$slug;
    }

    public static function back(string $slug): RedirectResponse
    {
        return redirect()->to(strtok(url()->previous('/'), '#').'#form-'.$slug);
    }

    protected function tookEnoughTime(Form $form, mixed $stamp): bool
    {
        try {
            [$time, $id] = explode('|', Crypt::decryptString(is_string($stamp) ? $stamp : '')) + [1 => ''];
        } catch (Throwable) {
            return false;
        }

        return $id === (string) $form->id && now()->getTimestamp() - (int) $time >= self::MIN_SECONDS;
    }

    protected function success(Form $form): RedirectResponse
    {
        return self::back($form->slug)->with('form_sent', $form->slug);
    }

    protected function failure(Form $form, Request $request, string $message): RedirectResponse
    {
        return self::back($form->slug)->withInput($request->only('fields'))->withErrors(['form' => $message], self::errorBag($form->slug));
    }

    /** Страница, с которой пришла заявка. Адрес присылает браузер, поэтому берём только страницы этого сайта. */
    protected function pageUrl(Request $request): ?string
    {
        $url = (string) $request->headers->get('referer');

        return parse_url($url, PHP_URL_HOST) === $request->getHost() ? mb_substr($url, 0, 500) : null;
    }
}
