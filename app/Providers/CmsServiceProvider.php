<?php

namespace App\Providers;

use App\Cms\Alternates;
use App\Cms\Api\ApiError;
use App\Cms\Cache\NotOnSite;
use App\Cms\Cache\PageCache;
use App\Cms\Content\HtmlCleaner;
use App\Cms\Hooks;
use App\Cms\Locales;
use App\Cms\Mail\MailSettings;
use App\Cms\Modules\ModuleManager;
use App\Cms\Permissions;
use App\Cms\Settings;
use App\Cms\Themes\ThemeManager;
use App\Cms\Themes\ThemeSettings;
use App\Cms\Update\Updater;
use App\Cms\UploadLimit;
use App\Filament\AdminNavigation;
use App\Filament\Editor\VideoBlock;
use App\Filament\Editor\VideoBlockExtension;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\FrontController;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\PublishScheduled;
use App\Models\User;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\TipTapExtensions\CustomBlockExtension;
use Filament\Navigation\NavigationManager;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class CmsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Hooks::class);
        $this->app->singleton(HtmlCleaner::class);
        $this->app->singleton(Settings::class);
        $this->app->singleton(Locales::class);
        $this->app->singleton(PageCache::class);
        $this->app->scoped(Updater::class);
        $this->app->scoped(Alternates::class);
        $this->app->singleton(MailSettings::class);
        $this->app->singleton(Permissions::class);

        $this->app->singleton(ModuleManager::class, fn ($app) => new ModuleManager(
            $app,
            $app->make(Hooks::class),
            config('cms.modules_path'),
        ));

        $this->app->singleton(ThemeSettings::class);
        $this->app->singleton(ThemeManager::class, fn ($app) => new ThemeManager(
            $app->make(Settings::class),
            config('cms.themes_path'),
            config('cms.default_theme'),
        ));

        // Модули подключаются в начале загрузки приложения: к этому моменту уже доступны кэш и база,
        // а провайдеры модулей успевают загрузиться раньше админки и маршрутов сайта.
        $this->app->booting(function () {
            $this->app->make(Locales::class)->apply();
            $this->app->make(ModuleManager::class)->registerEnabled();
        });

        // Заменяет менеджер меню Filament, поэтому регистрируется здесь, после его провайдера.
        $this->app->scoped(NavigationManager::class, fn () => new AdminNavigation);

        $this->watchContent();
        FilamentTimezone::set(fn () => cms_timezone());

        // Без этого редактор выбрасывал бы видео из статьи при первом же сохранении.
        $this->app->bind(CustomBlockExtension::class, VideoBlockExtension::class);
    }

    public function boot(): void
    {
        // Повторно, потому что Carbon при загрузке выставляет свой язык сам.
        $this->app->make(Locales::class)->apply();

        $this->app->make(MailSettings::class)->apply();

        // url() и route() ведут на страницы того же языка, что и открытая.
        URL::formatPathUsing(fn (string $path) => $this->app->make(Locales::class)->path($path));

        RichEditor::configureUsing(fn (RichEditor $editor) => $editor
            ->customBlocks([VideoBlock::class])
            ->fileAttachmentsMaxSize(UploadLimit::kilobytes()));

        FileUpload::configureUsing(fn (FileUpload $upload) => $upload->maxSize(UploadLimit::kilobytes()));

        $themes = $this->app->make(ThemeManager::class);
        View::addNamespace('theme', $themes->viewPaths());

        foreach ($themes->langPaths() as $namespace => $path) {
            $this->loadTranslationsFrom($path, $namespace);
        }

        // Маршрут для всех оставшихся адресов сайта регистрируется последним, после маршрутов модулей.
        $this->app->booted(function () {
            if (! $this->app->routesAreCached()) {
                // Без сессии и cookie: API читают программы, а не вошедшие пользователи.
                Route::middleware([EnsureInstalled::class, 'throttle:cms-api', PublishScheduled::class])
                    ->get('api/v1/{path?}', ApiController::class)
                    ->where('path', '.*')
                    ->name('api');

                Route::middleware('web')
                    ->get('{path?}', FrontController::class)
                    ->where('path', '.*')
                    ->name('front');
            }
        });

        RateLimiter::for('cms-api', fn (Request $request) => Limit::perMinute(min(10000, max(1, (int) (cms_setting('api_rate_limit') ?: ApiController::RATE_LIMIT))))
            ->by((string) $request->ip())
            ->response(fn (Request $request, array $headers) => ApiError::response(429, 'too_many_requests', 'Too many requests. Try again later.', $headers)));

        Gate::before(function (User $user, string $ability) {
            return array_key_exists($ability, $this->app->make(Permissions::class)->all()) && $user->hasPermission($ability)
                ? true
                : null;
        });
    }

    /**
     * Любая сохранённая или удалённая модель меняет сайт, кроме тех, которых посетители не видят. Модулю ничего
     * для этого делать не нужно; после прямых запросов к базе он вызывает событие "content.changed" сам.
     */
    protected function watchContent(): void
    {
        $hooks = $this->app->make(Hooks::class);

        Event::listen(['eloquent.saved: *', 'eloquent.deleted: *'], function (string $event, array $data) use ($hooks): void {
            $data[0] instanceof NotOnSite || $hooks->fire('content.changed', $data[0]);
        });

        foreach (['module.enabled', 'module.disabled', 'module.uninstalled'] as $hook) {
            $hooks->on($hook, fn () => $hooks->fire('content.changed', null));
        }

        $changed = false;
        $flush = fn () => rescue(fn () => $this->app->make(PageCache::class)->flush());

        $hooks->on('content.changed', function () use (&$changed, $flush): void {
            $changed = true;
            DB::afterCommit($flush);
        });

        // И ещё раз в конце запроса: индекс и связи записываются уже после самой записи.
        $this->app->terminating(function () use (&$changed, $flush): void {
            if ($changed) {
                $changed = false;
                $flush();
            }
        });
    }
}
