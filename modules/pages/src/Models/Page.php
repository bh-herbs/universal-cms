<?php

namespace Modules\Pages\Models;

use App\Cms\Content\CleanHtml;
use App\Cms\Content\HasRevisions;
use App\Cms\Content\Translatable;
use App\Cms\Locales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\Response;

class Page extends Model
{
    use HasRevisions, Translatable {
        languageUrls as protected translatedUrls;
    }

    protected $fillable = ['title', 'slug', 'body', 'status', 'meta_title', 'meta_description'];

    /** @return array<string, string> статус => название */
    public static function statuses(): array
    {
        return [
            'draft' => __('pages::pages.statuses.draft'),
            'published' => __('pages::pages.statuses.published'),
        ];
    }

    public function translatable(): array
    {
        return ['title', 'slug', 'body', 'meta_title', 'meta_description'];
    }

    public function revisable(): array
    {
        return [
            'title' => __('pages::pages.title'), 'slug' => __('pages::pages.slug'), 'body' => __('pages::pages.body'), 'status' => __('pages::pages.status'),
            'meta_title' => __('pages::pages.meta_title'), 'meta_description' => __('pages::pages.meta_description'),
        ];
    }

    protected function casts(): array
    {
        return ['body' => CleanHtml::class];
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published')->inLanguage();
    }

    public function revisionPermission(): string
    {
        return 'pages.manage';
    }

    public function previewResponse(): Response
    {
        return response()->view('pages::show', ['page' => $this]);
    }

    public function isHome(): bool
    {
        return (int) cms_setting('home_page_id') === $this->id;
    }

    public function url(): string
    {
        return $this->isHome() ? url('/') : url($this->slug);
    }

    /** Главная открывается на каждом языке: где перевода нет, её собирает тема. */
    public function languageUrls(): array
    {
        $locales = app(Locales::class);

        return $this->isHome() && $locales->isMultilingual()
            ? array_map(fn (string $locale) => $locales->within($locale, fn () => url('/')), array_combine($codes = array_keys($locales->languages()), $codes))
            : $this->translatedUrls();
    }
}
