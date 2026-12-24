<?php

namespace Modules\Seo;

use App\Cms\Hooks;
use App\Cms\Modules\ModuleServiceProvider;
use Illuminate\Contracts\Http\Kernel;
use Modules\Seo\Http\Middleware\RedirectOldAddresses;

class SeoServiceProvider extends ModuleServiceProvider
{
    public function bootModule(Hooks $hooks, Kernel $kernel): void
    {
        $hooks->addFilter('theme.head', fn (string $html, array $meta) => $html.view('seo::head', ['meta' => $meta, 'image' => SocialImage::url($meta['image'] ?? null)])->render());

        $hooks->addFilter('robots.txt', fn (string $text) => trim((string) cms_setting('seo_robots')) === '' ? $text : trim((string) cms_setting('seo_robots'))."\n");

        // Раньше всех остальных: переадресация не должна открывать сессию и зависеть от того, есть ли страница.
        $kernel->prependMiddlewareToGroup('web', RedirectOldAddresses::class);
    }
}
