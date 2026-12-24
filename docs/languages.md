# A site in several languages

A site can be in one, two or three languages: English, Russian and Uzbek. Turn them on in **Settings → Site → Other languages of the site**. A site with one language works exactly as before: no prefixes and no switcher.

## Addresses

- The main language has no prefix: `/about`.
- Every other language has one: `/uz/biz-haqimizda`, `/en/about-us`. The home page is `/uz`.
- Every page has one address. `/ru/about` on a site whose main language is Russian redirects to `/about`.
- The admin panel, `/uploads`, `/sitemap.xml` and `/robots.txt` have no language.

A language cannot be turned on while a page of the site uses its address, for example `/uz`: the settings page names that address. The main language cannot be changed while the site has translations.

## What is translated

| What | Where |
|---|---|
| Pages, posts, blog categories, menus | the **Translations** button on the page of the record |
| Entries of [content types](content-types.md) | the same button |
| Names, field labels, options and units of a content type | the same button on the page of the type |
| Name and description of the site, texts of the theme | the **Translations** button in the settings |

A new translation is filled with the text of the main language. What you leave as it is keeps following the main language: when that text is corrected, the translation shows the correction. A translation has its own address, texts for search engines and status. It is visible only while the record itself is published.

Entries translate texts only. Numbers, dates, options, pictures and links are the same in every language, so a price is changed in one place. The rows of a repeater are shared too, with their texts translated.

Texts of forms and captions of galleries are not translated yet.

## When there is no translation

- The address in that language leads to the page in the main language: `/uz/about` redirects (302) to `/about`. After the translation is published, the same address leads to it.
- Lists, search, feeds and links between entries show only what is translated.
- The home page opens in every language. If the page chosen as the home page is not translated, the theme shows its usual home page.
- A blog category without a translation keeps its main name and address, because its posts may be translated.
- The language switcher leads to the translation of the open page or, if there is none, to the home page in that language.

With the SEO module every translated page has `hreflang` links to its other languages, `x-default` for the main one, and its own canonical address. `/sitemap.xml` lists the pages of all languages.

## For modules

`url()`, `route()` and `cms_menu()` lead to pages of the open language by themselves. A route does not know about the prefix: `/uz/shop` runs the route `/shop`.

To make a model translatable:

```php
use App\Cms\Content\Translatable;

class Product extends Model
{
    use Translatable;

    /** The fields that have their own text in every language. */
    public function translatable(): array
    {
        return ['title', 'slug', 'body', 'meta_title', 'meta_description'];
    }

    public function scopePublished(Builder $query): void
    {
        // In another language it finds only what is translated and puts the translation into the models.
        $query->where('status', 'published')->inLanguage();
    }

    public function url(): string
    {
        return route('shop.product', $this->slug);
    }
}
```

In the controller:

```php
$find = fn () => Product::query()->published()->whereAddress($slug)->first();
$product = $find();

if (! $product) {
    // There is no translation: go to the page in the main language.
    return Product::elsewhere($find) ?? abort(404);
}

// The switcher and hreflang.
app(Alternates::class)->set($product);
```

In the admin panel add `App\Cms\Filament\TranslatesRecord` to the edit page, a page that extends `App\Cms\Filament\TranslatePage` under the name `translate`, and the methods `translationForm()` and `translationAside()` to the resource. The Pages module is a short example.

A translated model cannot be saved: that would write the translation over the main language. Use `$product->translate('uz', [...])`.

| Helper | What it does |
|---|---|
| `cms_languages()` | languages for a switcher: `locale`, `name`, `url`, `current`. Empty on a site with one language |
| `app(Locales::class)->within('uz', fn () => ...)` | runs code in another language |

## For themes

A theme with its own header adds `@include('theme::partials.languages')`. The partial prints nothing on a site with one language.
