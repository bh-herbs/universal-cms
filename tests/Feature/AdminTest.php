<?php

namespace Tests\Feature;

use App\Cms\Settings;
use App\Filament\Pages\SiteSettings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Pages\Filament\Resources\Pages\Pages\CreatePage;
use Modules\Pages\Models\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    public static function adminUrls(): array
    {
        return [
            ['/admin'],
            ['/admin/users'],
            ['/admin/users/create'],
            ['/admin/roles'],
            ['/admin/roles/create'],
            ['/admin/media'],
            ['/admin/media/create'],
            ['/admin/menus'],
            ['/admin/menus/create'],
            ['/admin/settings'],
            ['/admin/mail'],
            ['/admin/modules'],
            ['/admin/pages'],
            ['/admin/pages/create'],
            ['/admin/posts'],
            ['/admin/posts/create'],
            ['/admin/categories'],
        ];
    }

    #[DataProvider('adminUrls')]
    public function test_admin_can_open_every_section(string $url): void
    {
        $this->actingAs($this->admin())->get($url)->assertOk();
    }

    public function test_user_without_admin_access_cannot_open_admin(): void
    {
        $this->actingAs($this->userWithPermissions(['pages.manage']))->get('/admin')->assertForbidden();
    }

    public function test_editor_sees_only_allowed_sections(): void
    {
        $editor = $this->userWithPermissions(['admin.access', 'pages.manage']);

        $this->actingAs($editor)->get('/admin/pages')->assertOk();
        $this->actingAs($editor)->get('/admin/users')->assertForbidden();
        $this->actingAs($editor)->get('/admin/posts')->assertForbidden();
        $this->actingAs($editor)->get('/admin/modules')->assertForbidden();
        $this->actingAs($editor)->get('/admin/settings')->assertForbidden();
    }

    public function test_page_can_be_created_from_admin(): void
    {
        $this->actingAs($this->admin());
        Filament::setCurrentPanel('admin');

        Livewire::test(CreatePage::class)
            ->fillForm([
                'title' => 'Наши услуги',
                'slug' => 'services',
                'status' => 'published',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertTrue(Page::query()->where('slug', 'services')->exists());
        $this->get('/services')->assertOk()->assertSee('Наши услуги');
    }

    public function test_settings_page_saves_core_and_module_fields(): void
    {
        $this->actingAs($this->admin());
        Filament::setCurrentPanel('admin');

        Livewire::test(SiteSettings::class)
            ->fillForm([
                'site_name' => 'Новое название',
                'theme' => 'default',
                'blog_per_page' => 5,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Новое название', app(Settings::class)->get('site_name'));
        $this->assertEquals(5, app(Settings::class)->get('blog_per_page'));
    }
}
