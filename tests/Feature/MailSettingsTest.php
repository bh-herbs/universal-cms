<?php

namespace Tests\Feature;

use App\Cms\Mail\MailSettings;
use App\Filament\Pages\MailPage;
use App\Filament\Pages\SiteSettings;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class MailSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected const SMTP = [
        'mailer' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'encryption' => 'tls',
        'username' => 'site@example.com', 'password' => 'smtp-secret', 'from_address' => 'site@example.com', 'from_name' => 'Сайт',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // Как на новом сайте: в .env почта не настроена.
        config(['mail.default' => 'log']);
        $this->app->forgetInstance(MailSettings::class);
    }

    public function test_page_requires_settings_permission(): void
    {
        $this->actingAs($this->userWithPermissions(['admin.access', 'media.manage']))->get('/admin/mail')->assertForbidden();
        $this->actingAs($this->admin())->get('/admin/mail')->assertOk()->assertSee('Отправить тестовое письмо');
    }

    public function test_password_is_encrypted_and_never_sent_to_the_browser(): void
    {
        $page = Livewire::actingAs($this->admin())->test(MailPage::class)->fillForm(self::SMTP)->call('save')->assertHasNoFormErrors();
        $this->assertStringNotContainsString('smtp-secret', json_encode($page->get('data')));

        $stored = Setting::query()->findOrFail('mail')->value;
        $this->assertStringNotContainsString('smtp-secret', json_encode($stored));
        $this->assertSame('smtp-secret', Crypt::decryptString($stored['password']));

        foreach ([MailPage::class, SiteSettings::class] as $class) {
            $html = Livewire::test($class)->html();
            $this->assertStringNotContainsString('smtp-secret', $html);
            $this->assertStringNotContainsString($stored['password'], $html);
        }
    }

    public function test_settings_are_applied_to_laravel_mail(): void
    {
        $this->assertFalse(MailSettings::configured());

        app(MailSettings::class)->save(self::SMTP);

        $this->assertTrue(MailSettings::configured());
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp-secret', config('mail.mailers.smtp.password'));
        $this->assertTrue(config('mail.mailers.smtp.require_tls'));
        $this->assertSame(['address' => 'site@example.com', 'name' => 'Сайт'], config('mail.from'));

        app(MailSettings::class)->save(['mailer' => 'smtp', 'encryption' => 'ssl', 'port' => 465, 'password' => ''] + self::SMTP);
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertSame('smtp-secret', config('mail.mailers.smtp.password'), 'Пустое поле не должно стирать пароль');

        app(MailSettings::class)->save(['mailer' => 'none']);
        $this->assertFalse(MailSettings::configured());
    }

    public function test_env_settings_work_until_replaced_in_admin(): void
    {
        config(['mail.default' => 'array']);
        $this->app->forgetInstance(MailSettings::class);
        app(MailSettings::class)->apply();
        $this->assertSame('array', config('mail.default'));

        Livewire::actingAs($this->admin())->test(MailPage::class)->assertFormSet(['mailer' => 'env'])
            ->callAction('test', ['to' => 'me@example.com'])->assertNotified('Письмо отправлено на me@example.com. Если оно не пришло, проверьте папку «Спам».');
        $this->assertCount(1, Mail::mailer('array')->getSymfonyTransport()->messages());

        app(MailSettings::class)->save(['mailer' => 'none']);
        $this->assertSame('log', config('mail.default'));
    }

    public function test_changed_app_key_does_not_break_the_site(): void
    {
        app(MailSettings::class)->save(self::SMTP);
        $stored = Setting::query()->findOrFail('mail')->value;
        $this->setting(['mail' => ['password' => 'сломанный шифр'] + $stored]);

        app(MailSettings::class)->apply();
        $this->assertNull(config('mail.mailers.smtp.password'));
        $this->get('/')->assertOk();
        $this->actingAs($this->admin())->get('/admin/mail')->assertOk()->assertSee('изменился APP_KEY');
    }

    public function test_test_letter_reports_a_server_error(): void
    {
        Livewire::actingAs($this->admin())->test(MailPage::class)
            ->fillForm(self::SMTP)
            ->callAction('test', ['to' => 'me@example.com'])
            ->assertNotified('Письмо не отправлено');

        Livewire::test(MailPage::class)
            ->fillForm(['mailer' => 'none'])
            ->callAction('test', ['to' => 'me@example.com'])
            ->assertNotified('Сначала выберите SMTP и заполните настройки сервера.');
    }

    public function test_smtp_fields_are_validated(): void
    {
        Livewire::actingAs($this->admin())->test(MailPage::class)
            ->fillForm(['host' => 'bad host/', 'port' => 99999, 'from_address' => 'нет'] + self::SMTP)
            ->call('save')
            ->assertHasFormErrors(['host', 'port', 'from_address']);
    }
}
