<?php

namespace Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Modules\Blog\Models\Post;
use Modules\Forms\Filament\Resources\Forms\Pages\CreateForm;
use Modules\Forms\Filament\Resources\Forms\Pages\EditForm;
use Modules\Forms\Filament\Resources\Submissions\Pages\ListSubmissions;
use Modules\Forms\Filament\Resources\Submissions\Pages\ViewSubmission;
use Modules\Forms\Http\Controllers\ExportController;
use Modules\Forms\Http\Controllers\SubmitController;
use Modules\Forms\Models\Form;
use Modules\Forms\Models\Submission;
use Modules\Forms\Notifier;
use Modules\Pages\Models\Page;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class FormsModuleTest extends TestCase
{
    use RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'forms'];

    protected const TOKEN = '123456:AAE-secret_token';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->setting(['site_name' => 'Мой сайт']);
    }

    protected function form(array $attributes = []): Form
    {
        return Form::query()->create($attributes + [
            'name' => 'Обратная связь',
            'slug' => 'contact',
            'fields' => [
                ['key' => 'name0000', 'type' => 'text', 'label' => 'Имя', 'required' => true],
                ['key' => 'email000', 'type' => 'email', 'label' => 'Почта', 'required' => false],
                ['key' => 'phone000', 'type' => 'phone', 'label' => 'Телефон', 'required' => false],
                ['key' => 'topic000', 'type' => 'select', 'label' => 'Тема', 'required' => false, 'options' => ['Заказ', 'Вопрос']],
                ['key' => 'text0000', 'type' => 'textarea', 'label' => 'Сообщение', 'required' => false],
                ['key' => 'call0000', 'type' => 'checkbox', 'label' => 'Перезвоните мне', 'required' => false],
                ['key' => 'agree000', 'type' => 'consent', 'label' => 'Согласен на обработку данных', 'link' => '/privacy'],
            ],
        ]);
    }

    /** Отправляет форму так, будто её открыли $seconds секунд назад. */
    protected function send(Form $form, array $fields = [], array $extra = [], int $seconds = 10): TestResponse
    {
        return $this->from(url('/contacts'))->post('/forms/'.$form->slug, $extra + [
            '_stamp' => $this->stamp($form, $seconds),
            SubmitController::HONEYPOT => '',
            'fields' => $fields + ['name0000' => 'Анна', 'agree000' => '1'],
        ]);
    }

    protected function stamp(Form $form, int $seconds): string
    {
        return Crypt::encryptString((now()->getTimestamp() - $seconds).'|'.$form->id);
    }

    public function test_shortcode_shows_the_form_on_pages_and_posts(): void
    {
        $this->form();
        Page::query()->create(['title' => 'Контакты', 'slug' => 'contacts', 'status' => 'published', 'body' => '<p>До</p><p>[form contact]</p><p>После</p>']);
        Post::query()->create(['title' => 'Запись', 'slug' => 'post', 'status' => 'published', 'body' => '<p>[form&nbsp;contact]</p><pre><code>[form contact]</code></pre><p title="[form contact]">[form missing]</p>']);

        $html = $this->get('/contacts')->assertOk()->assertSee('action="'.url('forms/contact').'"', false)->assertSee('Согласен на обработку данных')->getContent();
        $this->assertMatchesRegularExpression('~<p>До</p><div class="cms-form".*</div>\s*<p>После</p>~s', $html, 'Форма не должна оказаться внутри абзаца');

        $html = $this->get('/blog/post')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, '<form method="POST"'));
        $this->assertStringContainsString('<code>[form contact]</code>', $html, 'Пример кода остаётся текстом');
        $this->assertStringNotContainsString('[form missing]', $html);
    }

    public function test_disabled_form_is_hidden_and_does_not_accept_submissions(): void
    {
        $form = $this->form(['is_active' => false, 'on_home' => true]);

        $this->get('/')->assertOk()->assertDontSee('forms/contact');
        $this->send($form)->assertNotFound();
        $this->assertDatabaseCount('form_submissions', 0);
    }

    public function test_home_block_is_optional(): void
    {
        $form = $this->form();
        $this->get('/')->assertOk()->assertDontSee('forms/contact');

        $form->update(['on_home' => true]);
        $this->get('/')->assertOk()->assertSee('<h2>Обратная связь</h2>', false)->assertSee('forms/contact');
    }

    public function test_submission_is_saved_with_labels(): void
    {
        $form = $this->form(['success_message' => 'Скоро ответим']);

        $this->send($form, ['email000' => 'anna@example.com', 'phone000' => '+998 90 123-45-67', 'topic000' => 'Заказ', 'text0000' => "Первая\nВторая", 'call0000' => '1', 'extra' => 'лишнее'])
            ->assertRedirect(url('contacts').'#form-contact')
            ->assertSessionHas('form_sent', 'contact');

        $submission = Submission::query()->sole();
        $this->assertSame(['Анна', 'anna@example.com', '+998 90 123-45-67', 'Заказ', "Первая\nВторая", '1', '1'], array_column($submission->data, 'value'));
        $this->assertSame('Имя', $submission->data[0]['label']);
        $this->assertSame(url('contacts'), $submission->page_url);
        $this->assertNull($submission->notify_error);

        // Поменяли форму — старая заявка читается по-прежнему.
        $form->update(['fields' => [['key' => 'name0000', 'type' => 'text', 'label' => 'Как вас зовут']]]);
        $this->assertStringContainsString('Имя: Анна', $submission->refresh()->asText());
    }

    public function test_success_message_is_shown_instead_of_the_form(): void
    {
        $form = $this->form(['on_home' => true, 'success_message' => 'Скоро <b>ответим</b>']);

        $this->withSession(['form_sent' => $form->slug])->get('/')->assertSee('role="status"', false)->assertSee('Скоро <b>ответим</b>')->assertDontSee('name="_stamp"', false);
    }

    /** @param  array<string, mixed>  $fields */
    #[TestWith([['name0000' => ''], 'name0000', 'Имя'])]
    #[TestWith([['name0000' => ['массив']], 'name0000', 'Имя'])]
    #[TestWith([['agree000' => '0'], 'agree000', 'Согласен'])]
    #[TestWith([['email000' => 'не почта'], 'email000', 'Почта'])]
    #[TestWith([['phone000' => 'позвоните'], 'phone000', 'Телефон'])]
    #[TestWith([['topic000' => 'Другое'], 'topic000', 'списка'])]
    public function test_values_are_validated(array $fields, string $field, string $message): void
    {
        Page::query()->create(['title' => 'Контакты', 'slug' => 'contacts', 'status' => 'published', 'body' => '[form contact]']);
        $form = $this->form();
        $values = $fields + ['text0000' => 'Уже введённый текст'];

        $this->send($form, $values)->assertRedirect(url('contacts').'#form-contact')->assertSessionHasErrors("fields.{$field}", errorBag: 'form_contact');
        $this->followingRedirects()->send($form, $values)
            ->assertSee($message)
            ->assertSee('Уже введённый текст')
            ->assertSee("id=\"form-contact-{$field}-error\"", false);
        $this->assertDatabaseCount('form_submissions', 0);
    }

    public function test_request_without_csrf_token_returns_to_the_form_with_the_text(): void
    {
        Page::query()->create(['title' => 'Контакты', 'slug' => 'contacts', 'status' => 'published', 'body' => '[form contact]']);
        $form = $this->form();
        // В тестах Laravel пропускает проверку CSRF, поэтому включаем её.
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });

        $page = $this->followingRedirects()->send($form, ['text0000' => 'Длинное сообщение'])->assertOk();

        $this->assertDatabaseCount('form_submissions', 0);
        $page->assertSee('Страница была открыта слишком долго')->assertSee('Длинное сообщение');
    }

    public function test_bots_are_stopped(): void
    {
        $form = $this->form();

        // Ловушка: бот видит обычный ответ.
        $this->send($form, extra: [SubmitController::HONEYPOT => 'https://spam.example'])->assertSessionHas('form_sent');
        // Слишком быстро, без метки времени, с чужой меткой.
        $this->send($form, seconds: 1)->assertSessionHasErrors('form', errorBag: 'form_contact');
        $this->send($form, extra: ['_stamp' => 'подделка'])->assertSessionHasErrors('form', errorBag: 'form_contact');
        $this->send($form, extra: ['_stamp' => ['x']])->assertSessionHasErrors('form', errorBag: 'form_contact');
        $other = $this->form(['slug' => 'other']);
        $this->send($form, extra: ['_stamp' => $this->stamp($other, 60)])->assertSessionHasErrors('form', errorBag: 'form_contact');

        $this->assertDatabaseCount('form_submissions', 0);
    }

    public function test_number_of_submissions_from_one_ip_is_limited(): void
    {
        $form = $this->form();
        $this->setting(['forms_rate_limit' => 2]);

        $this->send($form)->assertSessionHas('form_sent');
        $this->send($form)->assertSessionHas('form_sent');
        $this->send($form)->assertSessionHasErrors('form', errorBag: 'form_contact');
        $this->assertDatabaseCount('form_submissions', 2);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.7'])->send($form)->assertSessionHas('form_sent');
        $this->travel(11)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->send($form)->assertSessionHas('form_sent');
        $this->assertDatabaseCount('form_submissions', 4);
    }

    public function test_notifications_are_sent_by_email_and_telegram(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $form = $this->form(['notify_emails' => 'one@example.com, two@example.com', 'telegram_token' => self::TOKEN, 'telegram_chat_id' => '-100500']);

        $this->send($form, ['email000' => 'anna@example.com', 'text0000' => '<b>Привет</b>']);

        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $email = $messages[0]->getOriginalMessage();
        $this->assertSame(['one@example.com', 'two@example.com'], array_map(fn ($address) => $address->getAddress(), $email->getTo()));
        $this->assertSame('anna@example.com', $email->getReplyTo()[0]->getAddress());
        $this->assertStringContainsString('Сообщение: <b>Привет</b>', $email->getTextBody());

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.telegram.org/bot'.self::TOKEN.'/sendMessage'
            && $request['chat_id'] === '-100500'
            && str_contains($request['text'], 'Имя: Анна')
            && ! isset($request['parse_mode']));
        $this->assertNull(Submission::query()->sole()->notify_error);
    }

    public function test_unavailable_telegram_does_not_lose_the_submission_or_delay_the_visitor(): void
    {
        $log = Log::spy();
        $calls = 0;
        Http::fake(function (Request $request) use (&$calls) {
            $calls++;

            throw new ConnectionException('cURL error 28: Connection timed out for '.$request->url());
        });
        $form = $this->form(['on_home' => true, 'telegram_token' => self::TOKEN, 'telegram_chat_id' => '42']);

        // Откладываем задачи «после ответа» и запускаем их сами: так видно, что происходит до ответа посетителю.
        $deferred = new class extends DeferredCallbackCollection
        {
            public function invokeWhen(?\Closure $when = null): void {}

            public function run(): void
            {
                parent::invokeWhen();
            }
        };
        $this->app->instance(DeferredCallbackCollection::class, $deferred);

        $started = microtime(true);
        $this->send($form)->assertRedirect(url('contacts').'#form-contact')->assertSessionHas('form_sent', 'contact')->assertSessionHasNoErrors();
        $this->assertLessThan(2, microtime(true) - $started);
        $this->assertSame(0, $calls, 'До ответа посетителю к Telegram не обращаемся');
        $this->assertDatabaseCount('form_submissions', 1);
        $this->get('/')->assertSee('Спасибо! Сообщение отправлено.')->assertDontSee('cURL');

        $deferred->run();
        $this->assertSame(1, $calls);

        $submission = Submission::query()->sole();
        $this->assertStringContainsString('Telegram: cURL error 28', $submission->notify_error);
        $this->assertSame('waiting', $submission->notifyState());
        $this->assertStringNotContainsString(self::TOKEN, $submission->notify_error, 'Токен бота не должен попасть в базу');
        $log->shouldHaveReceived('warning')->withArgs(fn (string $message) => ! str_contains($message, self::TOKEN));

        // Ошибку видит только администратор.
        $this->actingAs($this->admin())->get('/admin/form-submissions/'.$submission->id)->assertOk()->assertSee('cURL error 28')->assertSee('Ожидают отправки')->assertSee('Анна');

        // Telegram снова доступен: уведомление можно отправить повторно.
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['ok' => true])]);
        Livewire::test(ViewSubmission::class, ['record' => $submission->id])->callAction('resend')->assertNotified('Уведомления отправлены');
        $this->assertNull($submission->refresh()->notify_error);
    }

    public function test_telegram_refusal_and_missing_mail_settings_are_recorded(): void
    {
        config(['mail.default' => 'log']);
        Http::fake(['*' => Http::response(['ok' => false, 'description' => 'Bad Request: chat not found'], 400)]);

        $this->send($this->form(['notify_emails' => 'one@example.com', 'telegram_token' => self::TOKEN, 'telegram_chat_id' => '42']))->assertSessionHas('form_sent');

        $error = Submission::query()->sole()->notify_error;
        $this->assertStringContainsString('Telegram: Bad Request: chat not found', $error);
        $this->assertStringContainsString('Почта не настроена', $error);
    }

    public function test_only_the_failed_channel_is_repeated(): void
    {
        $telegram = $this->flakyTelegram();
        $this->send($this->form(['notify_emails' => 'one@example.com', 'telegram_token' => self::TOKEN, 'telegram_chat_id' => '42']))->assertSessionHas('form_sent');

        $submission = Submission::query()->sole();
        $this->assertSame(['telegram'], $submission->notify_pending);
        $this->assertSame('waiting', $submission->notifyState());
        $this->assertSame(5, (int) round(now()->diffInMinutes($submission->notify_at)));

        // Время ещё не подошло.
        $this->artisan('schedule:run')->assertSuccessful();
        $this->assertSame(1, $telegram->calls);

        $telegram->works = true;
        $this->travel(6)->minutes();
        $this->artisan('schedule:run')->assertSuccessful();

        $this->assertSame(2, $telegram->calls);
        $this->assertCount(1, Mail::mailer('array')->getSymfonyTransport()->messages(), 'Письмо не должно прийти второй раз');
        $this->assertSame('sent', $submission->refresh()->notifyState());
        $this->assertNull($submission->notify_error);

        $this->travel(1)->days();
        $this->artisan('schedule:run');
        $this->assertSame(2, $telegram->calls);
    }

    public function test_visits_repeat_notifications_when_there_is_no_cron(): void
    {
        $telegram = $this->flakyTelegram();
        $this->send($this->form(['telegram_token' => self::TOKEN, 'telegram_chat_id' => '42']));

        $this->travel(6)->minutes();
        $telegram->works = true;
        $this->get('/')->assertOk()->assertHeader('Connection', 'close');

        $this->assertSame(2, $telegram->calls);
        $this->assertSame('sent', Submission::query()->sole()->notifyState());
        $this->get('/')->assertOk()->assertHeaderMissing('Connection');
    }

    public function test_attempts_stop_after_a_while_and_the_button_stays(): void
    {
        $telegram = $this->flakyTelegram();
        $this->send($this->form(['telegram_token' => self::TOKEN, 'telegram_chat_id' => '42']));

        foreach (range(1, 10) as $day) {
            $this->travel(1)->days();
            app(Notifier::class)->notifyDue(10, 10);
        }

        $submission = Submission::query()->sole();
        $this->assertSame(1 + count(Notifier::RETRY_MINUTES), $telegram->calls);
        $this->assertSame('failed', $submission->notifyState());

        $telegram->works = true;
        $this->actingAs($this->admin());
        Livewire::test(ViewSubmission::class, ['record' => $submission->id])->assertSee('Не отправлены')->callAction('resend')->assertNotified('Уведомления отправлены');
        $this->assertSame('sent', $submission->refresh()->notifyState());
    }

    public function test_one_submission_is_not_sent_twice_at_once(): void
    {
        $telegram = $this->flakyTelegram();
        $form = $this->form(['telegram_token' => self::TOKEN, 'telegram_chat_id' => '42']);
        $submission = $form->submissions()->create(['data' => []] + app(Notifier::class)->plan($form))->refresh();
        $copy = Submission::query()->sole();

        // Пока Telegram молчит, за ту же заявку берутся cron и администратор.
        $telegram->during = function () use ($copy, $submission): void {
            $this->assertSame('sending', $submission->fresh()->notifyState());
            $this->assertFalse(app(Notifier::class)->notify($copy));
            $this->assertFalse(app(Notifier::class)->notify($submission->fresh(), force: true));
            app(Notifier::class)->notifyDue(10, 10);
        };
        app(Notifier::class)->notify($submission);
        $this->assertSame(1, $telegram->calls);

        // Процесс убили посреди отправки: заявка освобождается сама и причина видна.
        $telegram->during = fn () => null;
        $submission->refresh()->forceFill(['notify_at' => now()->addMinute(), 'notify_locked_until' => now()->addMinutes(3), 'notify_error' => __('forms::forms.errors.interrupted')])->save();
        $this->travel(2)->minutes();
        app(Notifier::class)->notifyDue(10, 10);
        $this->assertSame(1, $telegram->calls);
        $this->travel(2)->minutes();
        $telegram->works = true;
        app(Notifier::class)->notifyDue(10, 10);
        $this->assertSame('sent', $submission->refresh()->notifyState());
    }

    public function test_channel_switched_off_while_waiting_is_not_an_error(): void
    {
        $this->flakyTelegram();
        $form = $this->form(['telegram_token' => self::TOKEN, 'telegram_chat_id' => '42']);
        $this->send($form);
        $form->update(['telegram_chat_id' => null]);

        $this->travel(6)->minutes();
        app(Notifier::class)->notifyDue(10, 10);
        $this->assertSame('sent', Submission::query()->sole()->notifyState());

        $this->send($form);
        $this->assertSame('none', Submission::query()->latest('id')->first()->notifyState());
    }

    /** Telegram, который не отвечает, пока works не станет true. */
    protected function flakyTelegram(): object
    {
        $telegram = new class
        {
            public int $calls = 0;

            public bool $works = false;

            public ?\Closure $during = null;
        };

        Http::fake(function (Request $request) use ($telegram) {
            $telegram->calls++;
            $telegram->during?->__invoke();

            return $telegram->works ? Http::response(['ok' => true]) : throw new ConnectionException('cURL error 28: Operation timed out');
        });

        return $telegram;
    }

    public function test_csv_export_is_safe_for_excel(): void
    {
        $form = $this->form();
        $dangerous = ['=HYPERLINK("http://evil.example")', '+1+1', '-2+3', '@SUM(A1)', "\tтабуляция", '  =1+1'];

        foreach ($dangerous as $value) {
            $form->submissions()->create(['data' => [
                ['key' => 'name0000', 'type' => 'text', 'label' => 'Имя', 'value' => $value],
                ['key' => 'old00000', 'type' => 'text', 'label' => '=Старое поле', 'value' => 'обычный; "текст"'],
                ['key' => 'agree000', 'type' => 'consent', 'label' => 'Согласен', 'value' => '1'],
            ]]);
        }

        $response = $this->actingAs($this->userWithPermissions(['admin.access', 'forms.submissions']))->get('/admin/forms-export/'.$form->id)->assertOk();
        $this->assertStringContainsString('contact-'.now()->format('Y-m-d').'.csv', $response->headers->get('Content-Disposition'));

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $file = fopen('php://memory', 'w+');
        fwrite($file, substr($csv, 3));
        rewind($file);
        $rows = [];
        while ($row = fgetcsv($file, separator: ';', escape: '')) {
            $rows[] = $row;
        }

        $this->assertCount(7, $rows);
        $this->assertContains("'=Старое поле", $rows[0]);
        $this->assertSame(array_map(fn (string $value) => "'".$value, $dangerous), array_column(array_slice($rows, 1), 1));
        $this->assertContains('обычный; "текст"', $rows[1]);
        $this->assertContains('Да', $rows[1]);
    }

    #[TestWith(['обычный текст', 'обычный текст'])]
    #[TestWith(['a=b', 'a=b'])]
    #[TestWith(['', ''])]
    #[TestWith(["\r=1", "'\r=1"])]
    #[TestWith(['=1', "'=1"])]
    public function test_csv_cell(string $value, string $expected): void
    {
        $this->assertSame($expected, ExportController::cell($value));
    }

    public function test_access_needs_module_permissions(): void
    {
        $form = $this->form();
        $submission = $form->submissions()->create(['data' => []]);
        $urls = ['/admin/forms', '/admin/form-submissions', '/admin/form-submissions/'.$submission->id, '/admin/forms-export/'.$form->id];

        $this->get('/admin/forms-export/'.$form->id)->assertForbidden();

        $this->actingAs($this->userWithPermissions(['admin.access', 'pages.manage']));
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->actingAs($this->userWithPermissions(['admin.access', 'forms.submissions']));
        $this->get('/admin/forms')->assertForbidden();
        $this->get('/admin/form-submissions')->assertOk();
    }

    public function test_form_is_created_in_admin_and_token_stays_on_the_server(): void
    {
        $this->actingAs($this->admin());
        $this->get('/admin/forms/create')->assertOk();

        Livewire::test(CreateForm::class)
            ->fillForm([
                'name' => 'Заявка', 'slug' => 'order', 'telegram_token' => self::TOKEN, 'telegram_chat_id' => '42', 'notify_emails' => 'a@example.com',
                'fields' => [['type' => 'text', 'label' => 'Имя', 'required' => true], ['type' => 'select', 'label' => 'Тема', 'options' => ['А', 'Б']]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $form = Form::query()->sole();
        $this->assertSame(['Имя', 'Тема'], array_column($form->fieldList(), 'label'));
        $this->assertMatchesRegularExpression('/^[a-z0-9]{8}$/', $form->fieldList()[0]['key']);
        $this->assertSame(self::TOKEN, $form->telegram_token);
        $this->assertSame(self::TOKEN, Crypt::decryptString(DB::table('forms')->value('telegram_token')));

        $page = Livewire::test(EditForm::class, ['record' => $form->id]);
        $this->assertStringNotContainsString(self::TOKEN, $page->html().json_encode($page->get('data')));

        // Пустое поле оставляет токен, новый токен не остаётся в браузере, без чата токен стирается.
        $keys = array_column($form->fields, 'key');
        $page->fillForm(['name' => 'Заявка 2'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(self::TOKEN, $form->refresh()->telegram_token);
        $this->assertSame($keys, array_column($form->fields, 'key'), 'Ключи полей не меняются при сохранении');
        $page->fillForm(['telegram_token' => '99:new'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('99:new', $form->refresh()->telegram_token);
        $this->assertStringNotContainsString('99:new', $page->html().json_encode($page->get('data')));
        $page->fillForm(['telegram_chat_id' => ''])->call('save')->assertHasNoFormErrors();
        $this->assertNull($form->refresh()->telegram_token);

        $page->fillForm(['notify_emails' => 'a@example.com, плохой', 'slug' => 'с пробелом'])->call('save')->assertHasFormErrors(['notify_emails', 'slug']);
    }

    public function test_submissions_in_admin(): void
    {
        $this->actingAs($this->admin());
        $form = $this->form();
        $submission = $form->submissions()->create(['data' => [['key' => 'name0000', 'type' => 'text', 'label' => 'Имя', 'value' => '<script>alert(1)</script>']]]);

        $this->get('/admin/form-submissions')->assertOk()->assertSee('&lt;script&gt;alert(1)', false)->assertDontSee('<script>alert(1)', false);
        $this->assertNull($submission->refresh()->read_at);
        $this->get('/admin/form-submissions/'.$submission->id)->assertOk()->assertDontSee('<script>alert(1)', false);
        $this->assertNotNull($submission->refresh()->read_at);

        Livewire::test(ListSubmissions::class)->assertCanSeeTableRecords([$submission])
            ->callAction('export', ['form' => $form->id])->assertRedirect('/admin/forms-export/'.$form->id);
        $this->assertTrue(Filament::getPanel('admin')->hasNavigation());

        $form->delete();
        $this->assertDatabaseCount('form_submissions', 0);
    }
}
