# The stable API

This page lists what modules and themes may rely on. Everything here is planned to be frozen in version 1.0. Until then it may still change, but only by the rules below and never by accident: `tests/Feature/ApiContractTest.php` compares the code with this list and with the snapshot in `tests/api-v1.txt`.

> Status: a proposal. Version 1.0 is not released, and the owner of the project decides when it is.

[Rules](#rules) · [Hooks](#hooks) · [Modules](#modules) · [Themes](#themes) · [Helpers](#helpers) · [Classes](#classes) · [Content types](#content-types) · [REST API](#rest-api) · [Not stable](#not-stable)

## Rules

**Versions.** The CMS follows [semantic versioning](https://semver.org). After 1.0:

| Change | Version |
|---|---|
| Something listed here disappears or starts to work differently | 2.0 |
| A new hook, helper, method, key of a manifest or a parameter with a default value at the end | 1.x |
| A correction that changes nothing described here | 1.0.x |

A module says what it needs in `requires.cms`. `"^1.0"` means "1.0 or newer, but not 2.0", and the CMS does not enable a module that does not fit.

**Before 1.0** a change that breaks something listed here needs a new middle number (0.2, 0.3), because `"^0.1"` does not match 0.2.

**Adding is always possible.** So that additions do not break your code:

- let filters pass on what they do not know: `[...$items, $mine]`, not a new array;
- do not count on the absence of new keys in arrays and JSON;
- a handler may take fewer arguments than the hook gives: `fn (string $html) => ...` works for `theme.head` too;
- a class that extends a class from this list may meet a new method with the same name. Give your own methods names that belong to your module.

**Removing takes time.** What is to go

1. is marked `@deprecated` in the code with the version and the replacement, and is listed in the release notes;
2. works as before at least until the next major version and at least six months;
3. writes a line to the log when it is used (`trigger_deprecation`), not to the page;
4. is removed only in a major version.

**Security** is the exception: if something can only be closed by a breaking change, it is closed at once, and the release notes say so first.

**Languages.** The keys of the `lang` files of the core are not part of the API, except that existing keys of module and theme manifests keep their meaning.

## Hooks

```php
$hooks->on('entry.saved', function (Entry $entry): void { … });               // an event
$hooks->addFilter('sitemap.urls', fn (array $urls) => [...$urls, ['loc' => …]]);  // a filter returns the value
```

Both take a third argument, the priority: 10 by default, a smaller number runs earlier. A filter always receives the value first and returns a value of the same type. Subscribe in `bootModule()`; only `admin.resources` needs `registerModule()`.

An error in a handler is not caught, except where the table says so.

### Site

| Hook | Kind | Arguments | Purpose |
|---|---|---|---|
| `front.resolve` | filter | `mixed $response`, `string $path`, `Request $request` | Answers an address without a route. `null` means "not mine". Return what a controller may return: a view, a response, a string. If the value is no longer `null`, pass it on. `$path` has no slash at the start and no language prefix |
| `home.blocks` | filter | `array $blocks` | Blocks of the home page: closures that return a view or ready HTML, `fn () => view('shop::latest')` |
| `content.html` | filter | `string $html`, `?Model $record` | HTML of a page or a post, of an HTML field of an entry or of a shortcode field of a theme, before it is shown. The record is known for pages and posts. The HTML has been cleaned already: escape what you add |
| `theme.head` | filter | `string $html`, `array $meta` | Tags in the `<head>` of every page. `$meta`: `title`, `description`, `url` (the canonical address), `type`, `image`, `published`, `alternates` (language => address) |
| `site.alternates` | filter | `array $urls`, `Request $request` | Addresses of the open page in other languages: language => address |
| `sitemap.urls` | filter | `array $urls` | Items `['loc' => 'https://…', 'lastmod' => $product->updated_at]`, `lastmod` is optional. Called once for each language of the site |
| `robots.txt` | filter | `string $text` | The text of `/robots.txt` |
| `search.results` | filter | `array $results`, `SearchQuery $query` | Items `title`, `url`, `text` (plain text), `date` (or `null`). Only what a visitor may see. Not called when the Search module is off |
| `api.resources` | filter | `array $resources` | Sections of the REST API: name => `App\Cms\Api\ApiResource` |
| `page_cache.skip` | filter | `bool $skip`, `Request $request` | `true`: do not use ready pages for this request |
| `page_cache.until` | filter | `?CarbonInterface $until` | When ready pages get old by themselves. Use `PageCache::earliest()` |

### Content

| Hook | Kind | Arguments | Purpose |
|---|---|---|---|
| `content.changed` | event | `?Model $model` | Something visitors see has changed. Fires by itself for every saved or deleted model. `null`: many things at once |
| `translation.saved` | event | `Model $record`, `Translation $translation` | A translation of a page, a post, an entry or another translatable record is saved |
| `translation.deleted` | event | `Model $record`, `Translation $translation` | A translation is deleted |
| `entry.saving` | event | `Entry $entry` | Before an entry of a content type is written. An exception stops the saving |
| `entry.saved` | event | `Entry $entry` | After everything about the entry is in the database |
| `entry.deleted` | event | `Entry $entry` | After an entry is deleted |

### Admin panel

| Hook | Kind | Arguments | Purpose |
|---|---|---|---|
| `admin.resources` | filter | `array $resources` | Filament resources that depend on data. Class names or configurations. Add it in `registerModule()` |
| `admin.settings.fields` | filter | `array $fields` | Components of **Site → Settings**. The value is saved under the name of the field and read with `cms_setting()` |
| `permissions` | filter | `array $permissions` | Permissions for the roles: key => title |
| `content-types.fields` | filter | `array $types` | Kinds of fields: objects of `Modules\Content\Fields\FieldType` |

### Life of the site

| Hook | Kind | Arguments | Purpose |
|---|---|---|---|
| `cms.installed` | event | `User $user` | The site has just been installed: create the first content |
| `install.menu_items` | filter | `array $items` | Items of the first main menu: `label`, `url`, `new_tab`, `children` |
| `cms.updated` | event | `string $from`, `string $to` | The CMS was updated from the admin panel. The new code runs, the site is still closed. Errors go to the log |
| `module.enabled` | event | `Module $module` | A module is enabled, its migrations have run |
| `module.disabled` | event | `Module $module` | A module is disabled, its data stay |
| `module.uninstalled` | event | `Module $module` | A module is uninstalled, its tables are dropped |

## Modules

### `module.json`

| Key | Required | Value |
|---|---|---|
| `name` | yes | `^[a-z][a-z0-9-]*$`, the same as the folder. Also the prefix of views and translations: `shop::file` |
| `title` | yes | The name for people. Translated by `lang/{locale}.json`, where the key is this text |
| `version` | yes | `1.2.3`. A zip with a higher version updates the module |
| `description` | | One sentence, translated in the same way |
| `requires` | | `cms`: a version range such as `^0.1`. `modules`: name => version range |
| `provider` | | The class of the provider. Without it the CMS uses `ModuleServiceProvider` and loads only the standard folders |
| `namespace` | | The namespace of `src/`. By default `Modules\Shop\` for `shop` and `Modules\MyShop\` for `my-shop` |
| `permissions` | | Permission => title |
| `core` | | `true`: the module cannot be switched off. Only for modules that come with the CMS |

Unknown keys are ignored.

### Folders

`src/`, `src/Filament/Resources`, `src/Filament/Pages`, `src/Filament/Widgets`, `database/migrations`, `resources/views`, `routes/web.php`, `lang/`, `content-types/*.json`. They are loaded without any code, see [Modules and themes](extending.md#module).

### `App\Cms\Modules\ModuleServiceProvider`

- `registerModule(): void` — services in the container, `admin.resources`. Other modules may not be ready yet.
- `bootModule(…)` — public, takes any services from the container: `bootModule(Hooks $hooks)`. An error here switches off only this module.
- `module(): Module` — the module itself: `title()`, `version()`, `path('file')`.

`register()` and `boot()` are final.

## Themes

### `theme.json`

| Key | Required | Value |
|---|---|---|
| `name` | | The same as the folder |
| `title` | | The name for people |
| `version` | | `1.2.3` |
| `description` | | One sentence |
| `menus` | | Places for menus: key => title. `main` gets the first menu at installation |
| `settings` | | Texts and pictures the owner fills in: sections with `title`, `description` and `fields`. A field: `name`, `type` (`text`, `textarea`, `image`, `url`, `shortcode`, `list`), `label`, `hint`, `max`, and `fields` for a list. See [Texts and pictures of a theme](extending.md#texts-and-pictures-of-a-theme) |

### Templates

A theme may have any of these; what is missing comes from the `default` theme or from the module.

| Template | What it gets |
|---|---|
| `views/layouts/app.blade.php` | the sections `content`, `title`, `meta_description`, `canonical`, `meta_type`, `meta_image`, `meta_published` |
| `views/home.blade.php`, `views/404.blade.php` | nothing |
| `views/partials/head.blade.php` | included with `@include('theme::partials.head')`, calls `theme.head` |
| `views/partials/languages.blade.php` | the switcher of languages, prints nothing on a site with one language |
| `views/modules/{module}/…` | the same variables as the template of the module it replaces |
| `views/entries/{type}/show.blade.php`, `views/entries/show.blade.php` and the same with `index` | `$type`, `$entry` or `$entries`, see [Content types](content-types.md) |

## Helpers

| Function | Returns |
|---|---|
| `cms_setting(string $key, mixed $default = null)` | A setting of the site, in the language of the page if it is translated |
| `cms_menu(string $location)` | Items of a menu: `label`, `url`, `new_tab`, `children`. The addresses are checked and have the folder and the language of the site |
| `cms_entries(string $type)` | Published entries of a content type: `where`, `whereIn`, `orderBy`, `limit`, `get`, `first`, `count`, `paginate`. Empty when the module is off |
| `cms_languages()` | Languages for a switcher: `locale`, `name`, `url`, `current`. Empty on a site with one language |
| `cms_date(CarbonInterface $date, string $format)` | A time from the database by the clock and in the language of the site |
| `cms_timezone()` | The time zone of the site |
| `cms_filter(string $hook, mixed $value, mixed ...$args)` | The value after a filter |
| `theme_asset(string $file)` | The address of a file from `assets/` of the theme |
| `theme_setting(string $name)` | A value from `settings` of `theme.json`; `null` or `[]` when it is empty |

## Classes

Only the methods named here are stable. Full signatures are in `tests/api-v1.txt`.

| Class | Stable |
|---|---|
| `App\Cms\Hooks` | `on`, `fire`, `addFilter`, `filter`, `hasFilter` |
| `App\Cms\Modules\Module` | `name`, `title`, `version`, `description`, `path`, `permissions`, `dependencies`, `requiredCmsVersion` |
| `App\Cms\Modules\ModuleManager` | `isEnabled('shop')` |
| `App\Cms\Settings` | `all`, `get`, `set`. Begin the names of your settings with the name of the module |
| `App\Cms\Locales` | `current`, `default`, `languages`, `translations`, `isMultilingual`, `path`, `within` |
| `App\Cms\Content\CleanHtml` | the cast for HTML from the editor: `'body' => CleanHtml::class` |
| `App\Cms\Content\Links` | `isSafe`: an address may be put into `href` |
| `App\Cms\Content\Shortcodes` | `replace` |
| `App\Cms\Content\SearchQuery` | `isEmpty`, `find`, `matches`, `plain` |
| `App\Cms\Content\Video` | `embedUrl`: the player address of a YouTube or Vimeo link |
| `App\Cms\Mail\MailSettings` | `configured`: mail goes out, not to the log |
| `App\Cms\Cache\PageCache` | `earliest` |
| `App\Cms\Cache\NotOnSite` | a mark for a model that visitors never see |
| `App\Cms\Api\ApiResource` | the constructor and its three closures |
| `App\Cms\Filament\ChecksPermission` | the trait and `protected static string $permission` |
| `App\Models\User` | `hasPermission('shop.manage')` |

**Translations.** The trait `App\Cms\Content\Translatable` makes a model translatable, see [A site in several languages](languages.md). The model declares `translatable()`; it may override `prepareTranslation`, `isOnSite` and `defaultTranslationStatus`. For use: `translate`, `translation`, `translations`, `deleteTranslation`, `inCurrentLanguage`, `localizeAll`, `isLocalized`, `elsewhere` and the scopes `inLanguage` and `whereAddress`. In the admin panel: `App\Cms\Filament\TranslatesRecord` and `App\Cms\Filament\TranslatePage`.

**History and drafts.** The trait `App\Cms\Content\HasRevisions`, see [History, drafts and scheduled publishing](revisions.md). The model declares `revisable`, `revisionPermission` and `previewResponse`; it may override `revisionLabels`. For use: `versions`, `restoreRevision`, `draft`, `saveDraft`, `publishDraft`. In the admin panel: `App\Cms\Filament\HasHistory`, `App\Cms\Filament\HistoryPage`, `App\Cms\Filament\EditsDraft`.

## Content types

The module `content` 1.x. See [Content types](content-types.md).

- **`Modules\Content\Models\Entry`**: `url`, `field`, `rendered`, `cover`, `summary`, `isPublished`, the scopes `published` and `ofType`, and the attributes `type`, `title`, `slug`, `status`, `published_at`, `data`.
- **`Modules\Content\EntryQuery`**: what `cms_entries()` returns.
- **`Modules\Content\Fields\FieldType`**: a kind of field. `key`, `label` and `component` are required, the rest has a default. A new method may be added only with a default.
- **`Modules\Content\Field`**: a field as the owner described it: `key`, `type`, `label`, `hint`, `required`, `settings`, `kind()`, `setting()`.
- **The JSON of a type**, exported or placed in `content-types/*.json` of a module. The file has the number of the format, now 1. After 1.0 of the CMS a new format gets a new number, and files with the old one are still accepted.

The key of a field never changes after it is created, so a template may rely on it.

## REST API

`/api/v1` has its own version in the address. New sections, fields and parameters may appear in v1; a field does not disappear and does not change its type. See [REST API](api.md).

## Not stable

These may change in any version:

- the tables of the core and of the bundled modules. Use the models and the helpers;
- everything in `App\Cms\Update`, `App\Cms\Install`, `App\Cms\Cache` and `App\Http` that is not named above;
- the Filament pages and resources of the core, their classes and their order;
- the markup and the CSS classes of the themes and of the fallback templates;
- the files in `storage`, the format of the page cache and of the copies made by an update;
- Laravel, Filament and other libraries. Their major versions change only with a middle or major version of the CMS, and the release notes say so. A module that calls them directly follows their rules.
