<?php

namespace Tests\Feature;

use App\Cms\TrustedProxies;
use App\Filament\Pages\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Modules\Forms\Models\Form;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Адрес посетителя за прокси. Проверяем на лимите заявок: из-за одного адреса на всех он закрыл бы форму для всего сайта.
 */
class TrustedProxiesTest extends TestCase
{
    use RefreshDatabase;

    protected const CLOUDFLARE = '172.68.10.20';

    protected array $modules = ['pages', 'blog', 'forms'];

    protected function setUp(): void
    {
        parent::setUp();

        Form::query()->create(['name' => 'Связь', 'slug' => 'contact', 'is_active' => true, 'fields' => [['key' => 'name0000', 'type' => 'text', 'label' => 'Имя']]]);
        $this->setting(['forms_rate_limit' => 1]);
    }

    protected function send(string $connection, ?string $forwardedFor): TestResponse
    {
        return $this->flushHeaders()
            ->withServerVariables(['REMOTE_ADDR' => $connection])
            ->withHeaders(array_filter(['X-Forwarded-For' => $forwardedFor]))
            ->post('/forms/contact', ['_stamp' => Crypt::encryptString((now()->getTimestamp() - 10).'|'.Form::query()->sole()->id), 'fields' => ['name0000' => 'Анна']]);
    }

    protected function assertAccepted(TestResponse $response): void
    {
        $response->assertSessionHas('form_sent')->assertSessionHasNoErrors();
        $this->app['session']->flush();
    }

    protected function assertLimited(TestResponse $response): void
    {
        $response->assertSessionHasErrors('form', errorBag: 'form_contact');
        $this->app['session']->flush();
    }

    public function test_by_default_the_header_is_ignored(): void
    {
        $this->assertAccepted($this->send('203.0.113.9', '198.51.100.1'));
        $this->assertLimited($this->send('203.0.113.9', '198.51.100.2'));
        // Даже если соединение пришло от Cloudflare: владелец этого не включал.
        $this->assertAccepted($this->send(self::CLOUDFLARE, '198.51.100.3'));
        $this->assertLimited($this->send(self::CLOUDFLARE, '198.51.100.4'));
    }

    public function test_behind_cloudflare_each_visitor_has_own_limit(): void
    {
        $this->setting(['proxy_cloudflare' => true]);

        $this->assertAccepted($this->send(self::CLOUDFLARE, '198.51.100.1'));
        $this->assertAccepted($this->send(self::CLOUDFLARE, '198.51.100.2'));
        $this->assertAccepted($this->send('2606:4700::1111', '2001:db8::5'));
        $this->assertLimited($this->send('162.158.1.1', '198.51.100.1'));
        // Cloudflare дописывает настоящий адрес в конец, поэтому придуманный в начале не помогает.
        $this->assertLimited($this->send(self::CLOUDFLARE, '9.9.9.9, 198.51.100.2'));
    }

    public function test_visitor_cannot_forge_the_address_past_cloudflare(): void
    {
        $this->setting(['proxy_cloudflare' => true]);

        $this->assertAccepted($this->send('203.0.113.9', '198.51.100.1'));
        $this->assertLimited($this->send('203.0.113.9', '198.51.100.2'));
        $this->assertLimited($this->send('203.0.113.9', '198.51.100.3, '.self::CLOUDFLARE));
    }

    public function test_own_proxies_work_alone_and_together_with_cloudflare(): void
    {
        $this->setting(['proxy_addresses' => "127.0.0.1\n10.20.0.0/16"]);
        $this->assertAccepted($this->send('127.0.0.1', '198.51.100.1'));
        $this->assertAccepted($this->send('10.20.3.4', '198.51.100.2'));
        $this->assertLimited($this->send('127.0.0.1', '198.51.100.2'));

        // Посетитель, Cloudflare, nginx на том же сервере.
        $this->setting(['proxy_cloudflare' => true]);
        $this->assertAccepted($this->send('127.0.0.1', '198.51.100.7, '.self::CLOUDFLARE));
        $this->assertLimited($this->send('127.0.0.1', '8.8.8.8, 198.51.100.7, '.self::CLOUDFLARE));
    }

    public function test_only_address_and_https_are_taken_from_the_proxy(): void
    {
        $this->setting(['proxy_cloudflare' => true]);
        $html = fn (string $connection) => $this->flushHeaders()->withServerVariables(['REMOTE_ADDR' => $connection])
            ->withHeaders(['X-Forwarded-For' => '198.51.100.1', 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'evil.example', 'X-Forwarded-Prefix' => '/evil'])
            ->get('http://localhost/')->assertOk()->assertDontSee('evil')->getContent();

        $this->assertStringContainsString('https://localhost', $html(self::CLOUDFLARE));
        $this->assertStringNotContainsString('https://localhost', $html('203.0.113.9'));
    }

    public function test_settings_page_checks_the_list_and_shows_the_address(): void
    {
        $this->setting(['site_name' => 'Сайт']);
        $this->actingAs($this->admin());

        Livewire::test(SiteSettings::class)->set('data.proxy_addresses', "10.0.0.1\n0.0.0.0/0")->call('save')->assertHasFormErrors(['proxy_addresses'])->assertSee('0.0.0.0/0');
        Livewire::test(SiteSettings::class)->set('data.proxy_addresses', "10.0.0.1, 2001:db8::/32\n")->set('data.proxy_cloudflare', true)->call('save')->assertHasNoFormErrors();
        $this->assertSame([...TrustedProxies::CLOUDFLARE, '10.0.0.1', '2001:db8::/32'], app(TrustedProxies::class)->addresses());

        $this->setting(['proxy_cloudflare' => false]);
        $this->withServerVariables(['REMOTE_ADDR' => self::CLOUDFLARE])->withHeaders(['X-Forwarded-For' => '198.51.100.1'])
            ->get('/admin/settings')->assertOk()->assertSee('Сайт видит ваш адрес так: '.self::CLOUDFLARE)->assertSee('Это сервер Cloudflare');
        $this->setting(['proxy_cloudflare' => true]);
        $this->get('/admin/settings')->assertOk()->assertSee('Сайт видит ваш адрес так: 198.51.100.1')->assertDontSee('Это сервер Cloudflare');
    }

    #[TestWith(['10.0.0.1', true])]
    #[TestWith(['10.0.0.0/8', true])]
    #[TestWith(['2606:4700::/32', true])]
    #[TestWith(['0.0.0.0/0', false])]
    #[TestWith(['128.0.0.0/1', false])]
    #[TestWith(['::/0', false])]
    #[TestWith(['10.0.0.0/33', false])]
    #[TestWith(['10.0.0.0/', false])]
    #[TestWith(['*', false])]
    #[TestWith(['example.com', false])]
    public function test_address_is_checked(string $address, bool $valid): void
    {
        $this->assertSame($valid, TrustedProxies::isValid($address));
    }

    public function test_cloudflare_list_is_well_formed(): void
    {
        $this->assertCount(22, array_filter(TrustedProxies::CLOUDFLARE, TrustedProxies::isValid(...)));
    }
}
