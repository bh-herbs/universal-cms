<?php

namespace Tests\Feature;

use App\Cms\PhpSecurity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhpSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_warns_only_for_unpatched_versions_of_known_branches(): void
    {
        config(['cms.php.secure' => ['8.4' => '8.4.28', '8.5' => '8.5.13']]);

        $this->assertNotNull(PhpSecurity::warning('8.4.27'));
        $this->assertNotNull(PhpSecurity::warning('8.5.0'));
        $this->assertNull(PhpSecurity::warning('8.4.28'));
        $this->assertNull(PhpSecurity::warning('8.5.14'));
        $this->assertNull(PhpSecurity::warning('8.6.0'), 'Для неизвестной ветки предупреждения нет');
    }

    public function test_admin_dashboard_shows_warning_on_outdated_php(): void
    {
        config(['cms.php.secure' => [PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION => '99.0.0']]);

        $this->actingAs($this->admin())->get('/admin')->assertOk()->assertSee('Обновите PHP');
        $this->actingAs($this->userWithPermissions(['admin.access', 'pages.manage']))->get('/admin')->assertOk()->assertDontSee('Обновите PHP');
    }

    public function test_admin_dashboard_has_no_warning_on_patched_php(): void
    {
        config(['cms.php.secure' => [PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION => '1.0.0']]);

        $this->actingAs($this->admin())->get('/admin')->assertOk()->assertDontSee('Обновите PHP');
    }
}
