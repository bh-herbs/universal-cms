<?php

namespace Modules\Blog\Models;

use App\Cms\Content\Translatable;
use App\Cms\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use Translatable;

    protected $table = 'blog_categories';

    protected $fillable = ['name', 'slug'];

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function translatable(): array
    {
        return ['name', 'slug'];
    }

    public function defaultTranslationStatus(): string
    {
        return 'published';
    }

    /** Рубрика открывается на каждом языке: без перевода у неё остаются название и адрес основного. */
    public function languageUrls(): array
    {
        $locales = app(Locales::class);
        $urls = [];

        foreach ($locales->isMultilingual() ? array_keys($locales->languages()) : [] as $locale) {
            $urls[$locale] = $locales->within($locale, fn () => $this->original()->inCurrentLanguage()->url());
        }

        return $urls;
    }

    public function isOnSite(): bool
    {
        return true;
    }

    public function url(): string
    {
        return route('blog.category', $this->slug);
    }
}
