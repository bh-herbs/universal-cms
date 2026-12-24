# Modules and themes

For a first module, start with the [five-minute example](../README.md#write-a-module-in-5-minutes).

## Project layout

```
app/Cms/                core: modules, themes, hooks, permissions, settings, installer
app/Filament/           admin sections of the core
lang/{locale}/          core translations
modules/{name}/         modules
themes/{name}/          themes
public/uploads/         uploaded files (no storage:link needed)
```

## Module

```
modules/shop/
  module.json             module description (required)
  src/                    PHP classes, namespace Modules\Shop\
  src/Filament/Resources  admin sections, found automatically
  src/Filament/Pages
  src/Filament/Widgets
  database/migrations     run when the module is enabled or updated
  resources/views         templates, available as shop::name
  routes/web.php          site routes
  lang/                   translations
```

`module.json`:

```json
{
    "name": "shop",
    "title": "Shop",
    "description": "Catalog and orders",
    "version": "1.0.0",
    "requires": {
        "cms": "^0.1",
        "modules": { "pages": "^1.0" }
    },
    "provider": "Modules\\Shop\\ShopServiceProvider",
    "permissions": {
        "shop.manage": "Shop"
    }
}
```

The provider extends `App\Cms\Modules\ModuleServiceProvider`. It loads the standard folders by itself; add your own code in `bootModule()`, which can ask for any service from the container:

```php
class ShopServiceProvider extends ModuleServiceProvider
{
    public function bootModule(Hooks $hooks): void
    {
        $hooks->addFilter('sitemap.urls', fn (array $urls) => [...$urls, ['loc' => url('/shop')]]);
    }
}
```

### Admin sections

A Filament resource in `src/Filament/Resources` appears in the admin panel as soon as the module is enabled.

- To require a permission, use the `App\Cms\Filament\ChecksPermission` trait and set `protected static string $permission = 'shop.manage';`.
- To join one of the core menu groups, set `$navigationGroup` to `'Content'`, `'Site'` or `'System'`. The menu shows the group in the language of the site.

### HTML from the editor

If a model stores HTML from the rich text editor, add the cast `'body' => App\Cms\Content\CleanHtml::class`. It removes scripts and other unsafe markup both when the record is saved and when it is read, and keeps the formatting. YouTube and Vimeo players stay: the editor has a video block for them, and the CMS rebuilds the `<iframe>` itself with a sandbox. Any other `<iframe>` is removed. Code that adds its own markup, such as a player from another site, belongs in the `content.html` hook, which runs after the cleaning.

### Shortcodes

`App\Cms\Content\Shortcodes::replace()` puts the output of a module into the text of pages and posts. It handles `[name slug]`, skips code blocks and attributes, and removes the paragraph around a lone shortcode:

```php
$hooks->addFilter('content.html', fn (string $html) => Shortcodes::replace($html, 'price', fn (string $slug) => view('shop::price', ['slug' => $slug])->render()));
```

### Search

When the Search module is enabled, it asks every module for results. `App\Cms\Content\SearchQuery` compares words the same way on all three databases; `find()` takes a query and the columns to look in:

```php
$hooks->addFilter('search.results', fn (array $results, SearchQuery $query) => [
    ...$results,
    ...$query->find(Product::query()->published()->latest(), ['title', 'body'])->map(fn (Product $product) => [
        'title' => $product->title,
        'url' => $product->url(),
        'text' => SearchQuery::plain($product->body),   // plain text: the module cuts and highlights it
        'date' => $product->created_at,                  // or null
    ]),
]);
```

Pass only what a visitor may see: no drafts. The hook is not called while the Search module is disabled.

### Sending mail

Use Laravel's `Mail` as usual. The site owner sets up SMTP in **System → Mail**; until then letters only go to the log, and `App\Cms\Mail\MailSettings::configured()` returns `false`. There is no queue worker on shared hosting, so do not queue letters: send them after the response with `defer()`.

### Translations

`lang/{locale}/file.php` works as usual in Laravel: `__('shop::file.key')`. To translate the title, description and permissions from `module.json`, add `lang/{locale}.json`, where the key is the text from the manifest:

```json
{ "Shop": "Магазин", "Catalog and orders": "Каталог и заказы" }
```

Without that file the text from `module.json` is shown in every language.

### Managing modules

Use **System → Modules** or `php artisan cms:module {list|enable|disable|uninstall|install} {name or path to a zip}`. Disabling a module keeps its data; uninstalling drops its tables. To update a module, install a zip with a higher version.

## Hooks

The arguments of every hook and the rules of compatibility are in [The stable API](api-v1.md).

| Hook | Type | Purpose |
|---|---|---|
| `front.resolve` | filter | answer a site address: `fn ($response, string $path) => $response ?? ...` |
| `home.blocks` | filter | add blocks to the theme's default home page |
| `sitemap.urls` | filter | add addresses to `/sitemap.xml` |
| `search.results` | filter | answer a search query: `fn (array $results, SearchQuery $query) => [...$results, ...]`, see [Search](#search) |
| `robots.txt` | filter | change the text of `/robots.txt` |
| `theme.head` | filter | add tags to the `<head>` of every page: `fn (string $html, array $meta) => $html.'<meta …>'` |
| `admin.resources` | filter | add Filament resources that depend on data, not on files. The admin panel is put together before `bootModule()` runs, so add the filter in `registerModule()` |
| `content-types.fields` | filter | add a kind of field for [content types](content-types.md#a-new-kind-of-field) |
| `translation.saved`, `translation.deleted` | events | react to translations: `fn (Model $record, Translation $translation) => ...` |
| `site.alternates` | filter | addresses of the open page in other languages, language => address: `fn (array $urls, Request $request) => $urls` |
| `entry.saving`, `entry.saved`, `entry.deleted` | events | react to entries of content types: `fn (Entry $entry) => ...`. `entry.saved` comes after everything is written to the database |
| `content.changed` | event | something visitors see has changed: `fn (?Model $model) => ...`. It fires by itself for every saved or deleted model. After direct queries to the database fire it yourself: `app(Hooks::class)->fire('content.changed', null)` |
| `api.resources` | filter | add a section to the [REST API](api.md#for-developers) |
| `page_cache.skip` | filter | do not use ready pages for this request: `fn (bool $skip, Request $request) => $skip \|\| ...` |
| `page_cache.until` | filter | when the site changes by itself, for example a post dated in the future appears: `fn (?CarbonInterface $until) => PageCache::earliest($until, Product::query()->where('status', 'published'))` |
| `admin.settings.fields` | filter | add fields to the settings page |
| `permissions` | filter | change the list of permissions |
| `content.html` | filter | process the HTML of a page or post before output |
| `install.menu_items` | filter | add items to the main menu during installation |
| `cms.installed` | event | create starter content during installation |
| `cms.updated` | event | the CMS was [updated](updating.md#for-developers), the site is not open yet: `fn (string $from, string $to) => ...` |
| `module.enabled`, `module.disabled`, `module.uninstalled` | events | react to module changes |

## Theme

```
themes/my-theme/
  theme.json              title, version, menu locations ("menus"), fields for the owner ("settings")
  views/layouts/app.blade.php
  views/home.blade.php    home page, unless a page is selected in the settings
  views/404.blade.php
  views/modules/blog/...  overrides for the templates of the blog module
  assets/                 CSS, JS, images: {{ theme_asset('style.css') }}
  lang/                   translations: __('theme-my-theme::file.key')
```

Put `@include('theme::partials.head')` into the `<head>` of the layout: it prints the encoding, the title, the description and the tags that modules add through `theme.head`. A page template describes itself with sections, all optional: `title`, `meta_description`, `canonical`, `meta_type` (`article` for a post), `meta_image`, `meta_published`. The hook gets them as `$meta` with the keys `title`, `description`, `url`, `type`, `image`, `published`. The values are plain text, so escape them.

### Texts and pictures of a theme

The optional `settings` key of `theme.json` lists what the owner fills in at **Site → Settings** while the theme is active:

```json
"settings": [
    {
        "title": "First screen",
        "fields": [
            { "name": "hero_title", "type": "text", "label": "Heading", "hint": "Empty: the name of the site." },
            { "name": "hero_image", "type": "image", "label": "Picture" },
            { "name": "facts", "type": "list", "label": "Facts", "max": 4, "fields": [
                { "name": "value", "label": "Number" }
            ] }
        ]
    }
]
```

| Type | What `theme_setting('name')` returns |
|---|---|
| `text`, `textarea` | the text; escape it as usual with `{{ }}` |
| `image` | the address of the picture |
| `url` | a checked link, with the folder of the site added to `/page` |
| `shortcode` | the HTML of a module block, such as `[form contact]` |
| `list` | an array of items with the same kinds of values |

An empty field is `null`, an empty list is `[]`: do not print a section that has nothing in it. A block of a disabled module is `null` too. Each theme keeps its own values, so switching to another theme and back loses nothing. `max` limits the length of a text or the number of items. The titles, labels and hints are translated in `lang/{locale}.json`.

A theme can show the search box with `@includeIf('search::form')`: it appears when the Search module is enabled.

### Fallbacks and helpers

Missing templates are taken from the `default` theme. `lang/{locale}.json` translates the texts of `theme.json`, just as it does for modules. Template helpers: `cms_setting()`, `cms_menu('main')`, [`cms_entries('event')`](content-types.md#lists-of-entries), `cms_filter()`, `theme_asset()`, `theme_setting()`.

## Languages

The history of changes, drafts and scheduled publishing are described in [History, drafts and scheduled publishing](revisions.md), which also shows how to add them to a model of a module.

With **Settings → Keep ready pages for guests** the site gives all guests the same ready page. A page is kept only when it is the same for everybody: no session data, no cookie, no CSRF token in the HTML. So a module may use sessions and forms as usual. Three cases need attention:

- the page depends on a cookie or a header: return `true` from the `page_cache.skip` filter, or answer with `Cache-Control: no-store`;
- the module writes to the database without models: fire `content.changed`;
- a model that visitors never see, such as a log, should implement `App\Cms\Cache\NotOnSite`, so that saving it does not clear the pages.

Time in the database is in UTC. In a theme or a module print it with `cms_date($post->published_at, 'd.m.Y H:i')`: by the clock and in the language of the site.

A site can have pages in several languages, see [A site in several languages](languages.md). It also explains how to make a model of a module translatable.

### Interface languages

The list is in `config/cms.php` (`locales`). To add a language, add it there and create the `lang/{locale}` folders in the core, the `pages` and `blog` modules and the default theme. Missing texts fall back to English.
