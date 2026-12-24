# Contributing

**English** · [Русский](CONTRIBUTING.ru.md)

Thank you for helping Universal CMS. This page has what you need to get a change accepted quickly. Issues and pull requests are welcome in English and Russian.

## Where to start

- **Found a bug?** Open an issue: what you did, what you expected, what happened, and your CMS and PHP versions.
- **Want a feature?** Open an issue first, so we can decide whether it belongs in the core or in a module. The core stays small: almost everything new is better as a module.
- **Found a vulnerability?** Do not write about it in a public issue, see [SECURITY.md](SECURITY.md).

## Development setup

To look around, `docker compose up` is enough (see the [README](README.md)). For development you need PHP 8.4.1+, Composer and the PHP extensions from the README; `pdo_sqlite` is enough for the tests.

```bash
git clone https://github.com/<owner>/universal-cms.git
cd universal-cms
composer install
cp .env.example .env && php artisan key:generate
php artisan cms:install     # SQLite by default
php artisan serve           # site at http://127.0.0.1:8000, admin panel at /admin
```

`scripts/build-release.sh` builds the hosting archive in `build/`. `scripts/test-hosting.sh` installs it on an imitation of shared hosting (Docker) and checks the site in a browser.

## Before a pull request

```bash
vendor/bin/pint             # code style (Laravel)
php artisan test            # all tests must pass
```

GitHub Actions runs the same checks for every pull request, on SQLite, MySQL and MariaDB.

## Rules

1. One task per pull request. Small ones are reviewed faster.
2. Cover new behaviour with a test in `tests/Feature`.
3. Do not break the module API (hooks, `module.json`, `ModuleServiceProvider`) without discussing it in an issue: other people's modules depend on it.
4. Remember the hosting: the CMS must work on ordinary PHP hosting without SSH, Composer, Node.js or Redis on the server. Do not add dependencies that need them.
5. Do not write interface texts in the code. Put them into `lang/` in English, Russian and Uzbek: a test checks that every language has the same keys. If you do not speak one of the languages, say so in the pull request and we will help.
6. Do not commit `.env`, databases, uploaded files or the `vendor` folder.

## Your own module or theme

A module does not have to be part of this repository: publish it separately and install it from a zip in the admin panel. See [Modules and themes](docs/extending.md).

## License

By opening a pull request you agree that your code is released under the [MIT license](LICENSE), like the rest of the project.
