# Universal CMS

**English** · [Русский](README.ru.md)

A small modular CMS for ordinary PHP hosting: a compact core, everything else is a module, and both the CMS and its modules install from a zip. Built on Laravel 13 and Filament 5.

![Admin dashboard](docs/screenshots/admin-dashboard.png)

- **Core:** users, roles and permissions, modules, themes, menus, media, settings, sitemap, web installer.
- **Bundled modules:** Pages (any page can be the home page) and Blog (categories, scheduled posts, RSS). Optional: Content types (your own kinds of content without code), Forms, SEO, Search and Gallery. See [Bundled modules and themes](docs/modules.md).
- **Themes:** Default, Landing (one page for a small business) and Corporate (services, about, news, contacts). Plain CSS, no build step; the texts and pictures of a theme are edited in the site settings.
- **Languages:** the site can be in English, Russian and Uzbek at once, with translated pages, posts, menus and your own content types. See [A site in several languages](docs/languages.md). The admin panel is in the same three languages.
- **History and drafts:** who changed what and when, comparison and restore, a draft next to the published version, preview and publishing at a chosen time. See [History, drafts and scheduled publishing](docs/revisions.md).
- **REST API:** published pages, posts, entries and menus as JSON, read-only, off until you switch it on. See [REST API](docs/api.md).
- **Ready pages:** a file cache for guests, cleared by any change of content. See [Ready pages](docs/hosting.md#ready-pages).
- **Updates from the admin panel:** upload the zip of a new version; the CMS copies the database, replaces the files and goes back by itself if something fails. See [Updating the CMS](docs/updating.md).

> The project is young (version 0.x). The module API may still change before 1.0, by the rules in [The stable API](docs/api-v1.md).

## Screenshots

| Home page | Blog post |
|---|---|
| ![Home page](docs/screenshots/home.png) | ![Blog post](docs/screenshots/blog-post.png) |

| Modules | Post editor |
|---|---|
| ![Module list](docs/screenshots/admin-modules.png) | ![Post editor](docs/screenshots/admin-post-editor.png) |

| Landing theme | Corporate theme |
|---|---|
| ![Landing theme](docs/screenshots/theme-landing.png) | ![Corporate theme](docs/screenshots/theme-corporate.png) |
| ![Landing theme, dark, on a phone](docs/screenshots/theme-landing-dark-mobile.png) | ![Corporate theme, dark, on a phone](docs/screenshots/theme-corporate-dark-mobile.png) |

## Quick start

### Try it locally with Docker

```bash
git clone https://github.com/bh-herbs/universal-cms.git
cd universal-cms
docker compose up
```

Open <http://localhost:8000>. The admin panel is at `/admin`: `admin@example.com` / `password`.

This is a demo for your own computer only. `docker compose stop` keeps the data, `docker compose down` deletes it. To use another port or language: `CMS_PORT=8090 CMS_LOCALE=ru docker compose up`.

### Install on hosting

1. Download `universal-cms-<version>.zip` from [Releases](https://github.com/bh-herbs/universal-cms/releases). If there is no archive there yet, build it on your computer with `scripts/build-release.sh`. The archive already contains all dependencies.
2. Upload it and unpack it with the hosting file manager.
3. Point the domain to the `public/` folder. If your hosting does not allow that, point it to the CMS folder: the `.htaccess` file there redirects requests to `public/`.
4. Create a database in the hosting control panel and open the site. The installer checks the hosting, then asks for the database and your account.

The CMS also works in a subfolder (`example.com/cms`). Tested layouts, limits and known problems are in [Shared hosting](docs/hosting.md).

On a VPS you can fill in `DB_*` in `.env` and run `php artisan cms:install` instead.

**Requirements**

- PHP 8.4.1+ with pdo, mbstring, openssl, tokenizer, xml, ctype, json, fileinfo, zip and intl. Use a version with the security fixes of 19 November 2026: 8.4.28+ or 8.5.13+.
- MySQL 8+ or MariaDB 10.6+. SQLite is enough for a small site.
- No Node.js, Redis, SSH or Composer on the server.

## How it compares

| | Universal CMS | WordPress | Joomla | Statamic |
|---|---|---|---|---|
| License | MIT | GPLv2 or later | GPLv2 or later | Core is free and open source, Pro is commercial ($349 per site) |
| Minimum PHP | 8.4 | 7.4 (8.3+ recommended) | 8.3 (Joomla 6) | 8.3 |
| Content storage | MySQL, MariaDB, SQLite | MySQL, MariaDB | MySQL, MariaDB, PostgreSQL | Flat files, database optional |
| Adding extensions | Zip in the admin panel | Directory or zip in the admin panel | Package upload in the admin panel | Composer |
| Content types without code | The Content types module | Registered in code | Custom fields for articles, users and contacts | Collections and blueprints in the control panel |
| Multilingual content | In the core, three languages | Not in the core, through plugins | In the core | In Pro |
| Extensions available | Six bundled modules, three themes | Public plugin directory | Public extension directory | Addon marketplace |

Checked in December 2026 against the official documentation: [WordPress requirements](https://wordpress.org/about/requirements/), [license](https://wordpress.org/about/license/), [plugins](https://wordpress.org/documentation/article/manage-plugins/), [post types](https://developer.wordpress.org/plugins/post-types/registering-custom-post-types/) and [languages](https://developer.wordpress.org/advanced-administration/wordpress/multilingual/); [Joomla requirements](https://manual.joomla.org/docs/get-started/technical-requirements/), [license](https://tm.joomla.org/joomla-license-faq.html), [features](https://www.joomla.org/core-features.html) and [package installer](https://github.com/joomla/joomla-cms/tree/HEAD/plugins/installer/packageinstaller); [Statamic requirements](https://statamic.dev/requirements), [licensing](https://statamic.dev/licensing), [pricing](https://statamic.com/pricing), [storage](https://statamic.dev/tips/storing-content-in-a-database) and [addons](https://statamic.dev/addons).

**Choose Universal CMS** if you want to build on Laravel and Filament but the site has to live on ordinary hosting. **Choose one of the others** if you need a large catalog of ready-made extensions today.

## Write a module in 5 minutes

This module adds a `/hello` page and a block on the home page. Create a `hello` folder with five files.

`hello/module.json`

```json
{
    "name": "hello",
    "title": "Hello",
    "description": "A greeting page and a block on the home page.",
    "version": "1.0.0",
    "requires": { "cms": "^0.1" },
    "provider": "Modules\\Hello\\HelloServiceProvider"
}
```

`hello/src/HelloServiceProvider.php`

```php
<?php

namespace Modules\Hello;

use App\Cms\Hooks;
use App\Cms\Modules\ModuleServiceProvider;

class HelloServiceProvider extends ModuleServiceProvider
{
    public function bootModule(Hooks $hooks): void
    {
        $hooks->addFilter('home.blocks', fn (array $blocks) => [
            ...$blocks,
            fn () => view('hello::block'),
        ]);
    }
}
```

`hello/routes/web.php`

```php
<?php

use Illuminate\Support\Facades\Route;

Route::view('hello', 'hello::page');
```

`hello/resources/views/page.blade.php`

```blade
@extends('theme::layouts.app')

@section('title', 'Hello')

@section('content')
    <h1>Hello from a module!</h1>
@endsection
```

`hello/resources/views/block.blade.php`

```blade
<section class="content">
    <h2>Hello</h2>
    <p><a href="{{ url('hello') }}">Open the module page →</a></p>
</section>
```

Zip the `hello` folder, open **System → Modules → Install from zip**, upload it and press **Enable**. While developing, put the folder into `modules/` and run `php artisan cms:module enable hello`.

New hooks in 0.1.3:

- `admin.resources`: add admin sections that depend on data;
- `content-types.fields`: add a kind of field for content types;
- `entry.saving`, `entry.saved`, `entry.deleted`: react to entries of content types;
- `translation.saved`, `translation.deleted`: react to translations;
- `site.alternates`: change the addresses of the open page in other languages;
- `content.changed`: react to any change of what visitors see;
- `page_cache.skip`, `page_cache.until`: keep a request away from ready pages, say when they get old;
- `api.resources`: add a section to the REST API;
- `cms.updated`: do something after an update of the CMS.

New hooks in 0.1.2:

- `theme.head`: add tags to the `<head>` of every page without changing the theme;
- `robots.txt`: change the text of `/robots.txt`;
- `search.results`: let the site search find the records of your module.

Migrations, admin sections, permissions, translations, themes and the full list of hooks are described in [Modules and themes](docs/extending.md).

## Roadmap

- Visual block-based page editor
- A frozen module API and version 1.0: the proposal is in [The stable API](docs/api-v1.md)

## Contributing

Bug reports, ideas and pull requests are welcome in English and Russian. [CONTRIBUTING.md](CONTRIBUTING.md) explains how to set up the project and what to check before a pull request. Please report vulnerabilities privately, see [SECURITY.md](SECURITY.md).

## Author and license

Created by Bakhtiyor ([@tbmcompanygroup-bot](https://github.com/tbmcompanygroup-bot)). Released under the [MIT license](LICENSE).
