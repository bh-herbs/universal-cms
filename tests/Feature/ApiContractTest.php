<?php

namespace Tests\Feature;

use App\Cms\Api\ApiResource;
use App\Cms\Cache\NotOnSite;
use App\Cms\Cache\PageCache;
use App\Cms\Content\HasRevisions;
use App\Cms\Content\Links;
use App\Cms\Content\SearchQuery;
use App\Cms\Content\Shortcodes;
use App\Cms\Content\Translatable;
use App\Cms\Content\Video;
use App\Cms\Hooks;
use App\Cms\Locales;
use App\Cms\Mail\MailSettings;
use App\Cms\Modules\Module;
use App\Cms\Modules\ModuleManager;
use App\Cms\Modules\ModuleServiceProvider;
use App\Cms\Settings;
use App\Cms\Update\AfterUpdate;
use App\Filament\Pages\SiteSettings;
use App\Models\Translation;
use App\Models\User;
use App\Providers\Filament\AdminPanelProvider;
use Carbon\CarbonInterface;
use Filament\Panel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Modules\Content\EntryQuery;
use Modules\Content\Field;
use Modules\Content\Fields\FieldType;
use Modules\Content\Models\ContentType;
use Modules\Content\Models\Entry;
use Modules\Content\TypeSchema;
use Modules\Pages\Models\Page;
use ReflectionClass;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Договор с авторами модулей и тем: docs/api-v1.md. Тест падает, если хук или метод из него исчез или изменился.
 *
 * Изменение нарочное? Сначала правила совместимости в docs/api-v1.md, потом там же описание, потом обновить снимок:
 *
 *   UPDATE_API=1 php artisan test tests/Feature/ApiContractTest.php
 */
class ApiContractTest extends TestCase
{
    use RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'content', 'search', 'seo'];

    private const SNAPSHOT = __DIR__.'/../api-v1.txt';

    /**
     * Хуки: вид и что приходит обработчику. У фильтра первым идёт само значение.
     *
     * @var array<string, array{string, array<int, string>}>
     */
    private const HOOKS = [
        'admin.resources' => ['filter', ['array']],
        'admin.settings.fields' => ['filter', ['array']],
        'api.resources' => ['filter', ['array']],
        'cms.installed' => ['event', [User::class]],
        'cms.updated' => ['event', ['string', 'string']],
        'content-types.fields' => ['filter', ['array']],
        'content.changed' => ['event', ['?'.Model::class]],
        'content.html' => ['filter', ['string', '?'.Model::class]],
        'entry.deleted' => ['event', [Entry::class]],
        'entry.saved' => ['event', [Entry::class]],
        'entry.saving' => ['event', [Entry::class]],
        'front.resolve' => ['filter', ['mixed', 'string', Request::class]],
        'home.blocks' => ['filter', ['array']],
        'install.menu_items' => ['filter', ['array']],
        'module.disabled' => ['event', [Module::class]],
        'module.enabled' => ['event', [Module::class]],
        'module.uninstalled' => ['event', [Module::class]],
        'page_cache.skip' => ['filter', ['bool', Request::class]],
        'page_cache.until' => ['filter', ['?'.CarbonInterface::class]],
        'permissions' => ['filter', ['array']],
        'robots.txt' => ['filter', ['string']],
        'search.results' => ['filter', ['array', SearchQuery::class]],
        'site.alternates' => ['filter', ['array', Request::class]],
        'sitemap.urls' => ['filter', ['array']],
        'theme.head' => ['filter', ['string', 'array']],
        'translation.deleted' => ['event', [Model::class, Translation::class]],
        'translation.saved' => ['event', [Model::class, Translation::class]],
    ];

    /**
     * Классы и методы, на которые можно опираться. Пустой список: все открытые методы, объявленные в классе.
     *
     * @var array<class-string, array<int, string>>
     */
    private const CLASSES = [
        Hooks::class => [],
        ModuleServiceProvider::class => ['module', 'registerModule'],
        Module::class => ['title', 'version', 'description', 'path', 'permissions', 'dependencies', 'requiredCmsVersion'],
        ModuleManager::class => ['isEnabled'],
        Settings::class => ['all', 'get', 'set'],
        Locales::class => ['current', 'default', 'languages', 'translations', 'isMultilingual', 'path', 'within'],
        Links::class => ['isSafe'],
        Shortcodes::class => ['replace'],
        SearchQuery::class => ['isEmpty', 'find', 'matches', 'plain'],
        Video::class => ['embedUrl'],
        MailSettings::class => ['configured'],
        PageCache::class => ['earliest'],
        NotOnSite::class => [],
        ApiResource::class => ['__construct'],
        Translatable::class => ['translatable', 'translations', 'translation', 'inCurrentLanguage', 'localizeAll', 'translate', 'deleteTranslation', 'isLocalized', 'scopeInLanguage', 'scopeWhereAddress', 'elsewhere', 'isOnSite', 'defaultTranslationStatus', 'prepareTranslation'],
        HasRevisions::class => ['revisable', 'revisionPermission', 'previewResponse', 'revisionLabels', 'versions', 'restoreRevision', 'draft', 'saveDraft', 'publishDraft'],
        FieldType::class => [],
        Field::class => ['kind', 'setting'],
        EntryQuery::class => ['where', 'whereIn', 'orderBy', 'limit', 'get', 'first', 'count', 'paginate'],
        Entry::class => ['scopePublished', 'scopeOfType', 'isPublished', 'url', 'field', 'rendered', 'cover', 'summary'],
    ];

    /** @var array<string, array<int, array<int, mixed>>> */
    private array $calls = [];

    public function test_code_calls_exactly_the_documented_hooks(): void
    {
        $found = [];
        $files = Finder::create()->files()->name('*.php')->in([app_path(), base_path('modules'), base_path('themes'), resource_path('views')]);

        foreach ($files as $file) {
            preg_match_all('/(?:->(fire|filter)|\b(cms_filter))\(\s*[\'"]([a-z][\w-]*[._][\w.-]+|permissions)[\'"]/', $file->getContents(), $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                $found[$match[3]][$match[1] === 'fire' ? 'event' : 'filter'] = true;
            }
        }

        ksort($found);
        $this->assertSame(
            array_map(fn (array $hook) => [$hook[0] => true], self::HOOKS),
            $found,
            'Список хуков изменился: см. правила в docs/api-v1.md',
        );
    }

    public function test_every_hook_receives_the_documented_arguments(): void
    {
        $this->listen();
        $this->walk();

        // Эти два вызывает только установщик: см. InstallerTest.
        foreach (Arr::except(self::HOOKS, ['cms.installed', 'install.menu_items']) as $hook => [, $types]) {
            $this->assertNotEmpty($this->calls[$hook] ?? [], "Хук {$hook} ни разу не вызван");

            foreach ($this->calls[$hook] as $args) {
                $this->assertCount(count($types), $args, "Хук {$hook}: другое число аргументов");

                foreach ($types as $i => $type) {
                    $this->assertTrue($this->fits($args[$i], $type), "Хук {$hook}, аргумент ".($i + 1).': ждали '.$type.', пришло '.get_debug_type($args[$i]));
                }
            }
        }
    }

    public function test_signatures_match_the_snapshot(): void
    {
        $lines = [];

        foreach (self::HOOKS as $hook => [$kind, $types]) {
            $lines[] = "{$kind} {$hook}(".implode(', ', $types).')';
        }

        foreach ($this->helpers() as $name) {
            $lines[] = 'function '.$this->signature(new ReflectionFunction($name));
        }

        foreach (self::CLASSES as $class => $methods) {
            $reflection = new ReflectionClass($class);
            $lines[] = match (true) {
                $reflection->isInterface() => 'interface ',
                $reflection->isTrait() => 'trait ',
                $reflection->isAbstract() => 'abstract class ',
                default => 'class ',
            }.$class;
            $all = array_filter($reflection->getMethods(ReflectionMethod::IS_PUBLIC), fn (ReflectionMethod $method) => $method->getDeclaringClass()->getName() === $class);
            $methods = array_map(fn (string $method) => $reflection->getMethod($method), $methods ?: array_map(fn (ReflectionMethod $method) => $method->getName(), $all));

            foreach ($methods as $method) {
                $lines[] = '    '.implode(' ', array_filter([$method->isAbstract() && ! $reflection->isInterface() ? 'abstract' : '', $method->isProtected() ? 'protected' : 'public', $method->isStatic() ? 'static' : ''])).' '.$this->signature($method);
            }
        }

        $snapshot = implode("\n", $lines)."\n";

        if (getenv('UPDATE_API')) {
            file_put_contents(self::SNAPSHOT, $snapshot);
        }

        $this->assertSame(File::get(self::SNAPSHOT), $snapshot, 'Стабильный API изменился: см. правила в docs/api-v1.md');
    }

    public function test_document_describes_everything(): void
    {
        $document = File::get(base_path('docs/api-v1.md'));

        foreach (array_keys(self::HOOKS) as $hook) {
            $this->assertStringContainsString("`{$hook}`", $document, "В docs/api-v1.md нет хука {$hook}");
        }

        foreach ($this->helpers() as $name) {
            $this->assertStringContainsString($name.'(', $document, "В docs/api-v1.md нет функции {$name}");
        }

        foreach (array_keys(self::CLASSES) as $class) {
            $this->assertStringContainsString($class, $document, "В docs/api-v1.md нет класса {$class}");
        }
    }

    public function test_bundled_manifests_use_only_documented_keys(): void
    {
        $document = File::get(base_path('docs/api-v1.md'));

        foreach ([...glob(base_path('modules/*/module.json')), ...glob(base_path('themes/*/theme.json'))] as $file) {
            foreach (array_keys(json_decode(File::get($file), true)) as $key) {
                $this->assertStringContainsString("`{$key}`", $document, "{$file}: ключ {$key} не описан в docs/api-v1.md");
            }
        }
    }

    /** @return array<int, string> */
    private function helpers(): array
    {
        preg_match_all('/^    function (\w+)\(/m', File::get(app_path('helpers.php')), $matches);

        return $matches[1];
    }

    private function signature(ReflectionFunctionAbstract $function): string
    {
        $parameters = array_map(function (ReflectionParameter $parameter): string {
            $default = $parameter->isDefaultValueAvailable() ? ' = '.str_replace(["\n", 'array (', ',)'], ['', '[', ']'], $parameter->isDefaultValueConstant() ? $parameter->getDefaultValueConstantName() : var_export($parameter->getDefaultValue(), true)) : '';

            return ltrim($parameter->getType().' ').($parameter->isVariadic() ? '...' : '').'$'.$parameter->getName().str_replace('[)', '[]', $default);
        }, $function->getParameters());
        $type = $function->getReturnType();

        return $function->getName().'('.implode(', ', $parameters).')'.($type instanceof ReflectionNamedType || $type ? ': '.$type : '');
    }

    private function fits(mixed $value, string $type): bool
    {
        if ($type === 'mixed' || ($type[0] === '?' && $value === null)) {
            return true;
        }

        $type = ltrim($type, '?');

        return get_debug_type($value) === $type || $value instanceof $type;
    }

    private function listen(): void
    {
        $hooks = app(Hooks::class);

        foreach (self::HOOKS as $name => [$kind]) {
            if ($kind === 'event') {
                $hooks->on($name, function (mixed ...$args) use ($name): void {
                    $this->calls[$name][] = $args;
                });
            } else {
                $hooks->addFilter($name, function (mixed ...$args) use ($name): mixed {
                    $this->calls[$name][] = $args;

                    return $args[0];
                }, 1);
            }
        }
    }

    /** Проходит по сайту и админке так, чтобы сработал каждый хук. */
    private function walk(): void
    {
        $this->setting(['languages' => ['uz'], 'api_enabled' => true, 'page_cache' => true]);
        $page = Page::query()->create(['title' => 'О нас', 'slug' => 'about', 'content' => '<p>Текст</p>', 'status' => 'published']);
        $page->translate('uz', ['title' => 'Biz haqimizda', 'slug' => 'biz']);
        ContentType::query()->create(app(TypeSchema::class)->check(['key' => 'flat', 'slug' => 'flats', 'title' => 'Квартиры', 'singular' => 'Квартира', 'fields' => [['key' => 'price', 'type' => 'number', 'label' => 'Цена']]]));
        $entry = Entry::query()->create(['type' => 'flat', 'title' => 'Двушка', 'slug' => 'dvushka', 'status' => 'published', 'data' => ['price' => 5]]);

        foreach (['/', '/about', '/flats/dvushka', '/sitemap.xml', '/robots.txt', '/search?q=текст', '/api/v1/pages'] as $path) {
            $this->get($path)->assertOk();
        }

        $page->deleteTranslation('uz');
        $entry->delete();
        Livewire::actingAs($this->admin())->test(SiteSettings::class)->assertOk();
        $this->get('/admin/roles/create')->assertOk();
        // Панель собрана раньше, чем начался тест, поэтому собираем её ещё раз.
        (new AdminPanelProvider($this->app))->panel(Panel::make());

        $this->manageModules();
        app(AfterUpdate::class)->handle('0.1.3', '0.1.4');
    }

    private function manageModules(): void
    {
        config(['cms.modules_override' => null]);
        $path = sys_get_temp_dir().'/cms-contract-'.bin2hex(random_bytes(4));

        try {
            File::ensureDirectoryExists($path.'/probe');
            File::put($path.'/probe/module.json', '{"name": "probe", "title": "Probe", "version": "1.0.0"}');
            $manager = new ModuleManager($this->app, app(Hooks::class), $path);
            $manager->enable('probe');
            $manager->disable('probe');
            $manager->uninstall('probe');
        } finally {
            File::deleteDirectory($path);
        }
    }
}
