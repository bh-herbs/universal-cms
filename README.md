# Universal CMS

Модульная CMS на Laravel и Filament для обычного PHP-хостинга. Ядро маленькое, всё остальное подключается модулями.

- **Ядро:** пользователи и роли с правами, модули, темы, меню, медиафайлы, настройки, карта сайта, веб-установщик.
- **Модули в комплекте:** «Страницы» (любую можно сделать главной) и «Блог» (рубрики, отложенная публикация, RSS).
- **Тема по умолчанию:** чистый CSS без сборки и без JavaScript.

## Требования к хостингу

- PHP 8.4+ с расширениями pdo, mbstring, openssl, tokenizer, xml, ctype, json, fileinfo, zip, intl. Рекомендуются версии с исправлениями безопасности от 19 ноября 2026: 8.4.28+ или 8.5.13+ (установщик и админка предупредят, если версия старее)
- MySQL 8+ или MariaDB 10.6+ (для небольших сайтов подойдёт SQLite)
- Node.js, Redis, SSH и composer на сервере **не нужны**

## Установка на хостинг

1. Возьмите архив `universal-cms-<версия>.zip` (собирается командой `scripts/build-release.sh` и уже содержит все зависимости).
2. Загрузите и распакуйте его через файловый менеджер хостинга.
3. Направьте домен на папку `public/`. Если хостинг этого не позволяет, оставьте корень сайта на папке CMS: файл `.htaccess` в корне сам перенаправит запросы в `public/`.
4. Создайте базу данных в панели хостинга и откройте сайт в браузере. Мастер установки проверит хостинг, спросит доступ к базе и данные администратора.
5. Админка находится по адресу `/admin`.

Установка из консоли (VPS, автоматизация): заполните `DB_*` в `.env` и выполните `php artisan cms:install`.

## Устройство

```
app/Cms/                ядро: модули, темы, хуки, права, настройки, установщик
app/Filament/           разделы админки ядра
modules/{имя}/          модули
themes/{имя}/           темы
public/uploads/         загруженные файлы (без storage:link)
```

### Модуль

```
modules/shop/
  module.json             описание модуля (обязательно)
  src/                    PHP-классы, пространство имён Modules\Shop\
  src/Filament/Resources  разделы админки (подключаются автоматически)
  src/Filament/Pages
  src/Filament/Widgets
  database/migrations     миграции (выполняются при включении модуля)
  resources/views         шаблоны, доступны как shop::имя
  routes/web.php          маршруты сайта
  lang/                   переводы
```

`module.json`:

```json
{
    "name": "shop",
    "title": "Магазин",
    "description": "Каталог и заказы",
    "version": "1.0.0",
    "requires": {
        "cms": "^0.1",
        "modules": { "pages": "^1.0" }
    },
    "provider": "Modules\\Shop\\ShopServiceProvider",
    "permissions": {
        "shop.manage": "Магазин"
    }
}
```

Провайдер наследует `App\Cms\Modules\ModuleServiceProvider`. Стандартные папки он подключает сам, а свой код модуль добавляет в `bootModule()`:

```php
class ShopServiceProvider extends ModuleServiceProvider
{
    public function bootModule(Hooks $hooks): void
    {
        $hooks->addFilter('sitemap.urls', fn (array $urls) => [...$urls, ['loc' => url('/shop')]]);
    }
}
```

Раздел админки закрывается правом модуля: трейт `App\Cms\Filament\ChecksPermission` и свойство `protected static string $permission = 'shop.manage';`.

Модули включают, отключают, удаляют и ставят из zip в админке (Система → Модули) или командой `php artisan cms:module {list|enable|disable|uninstall|install} {имя или путь к zip}`. Отключение сохраняет данные, удаление стирает таблицы модуля.

### Хуки

| Хук | Тип | Для чего |
|---|---|---|
| `front.resolve` | фильтр | ответить на адрес сайта: `fn ($response, string $path) => $response ?? ...` |
| `home.blocks` | фильтр | добавить блоки на стандартную главную темы |
| `sitemap.urls` | фильтр | добавить адреса в `/sitemap.xml` |
| `admin.settings.fields` | фильтр | добавить поля на страницу настроек |
| `permissions` | фильтр | изменить список прав |
| `content.html` | фильтр | обработать HTML страницы или записи перед выводом |
| `install.menu_items` | фильтр | добавить пункты в главное меню при установке |
| `cms.installed` | событие | создать стартовый контент при установке |
| `module.enabled`, `module.disabled`, `module.uninstalled` | события | реакция на изменения модулей |

### Тема

```
themes/my-theme/
  theme.json              название, версия, места для меню ("menus")
  views/layouts/app.blade.php
  views/home.blade.php    главная, если в настройках не выбрана страница
  views/404.blade.php
  views/modules/blog/...  переопределение шаблонов модуля blog
  assets/                 CSS, JS, картинки: {{ theme_asset('style.css') }}
```

Недостающие шаблоны берутся из темы `default`. Помощники для шаблонов: `cms_setting()`, `cms_menu('main')`, `cms_filter()`, `theme_asset()`.

## Разработка

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan cms:install     # по умолчанию SQLite
php artisan serve
php artisan test
scripts/build-release.sh    # архив для хостинга в build/
```

## Что дальше (по плану из recommendations.md)

- Конструктор типов контента в админке
- Мультиязычный контент
- Ревизии и черновики изменений
- Визуальный редактор страниц из блоков
- Модули «Формы», «SEO», «Галерея», «Поиск», затем заморозка API модулей v1

## Участие в разработке

Проект открытый, доработки приветствуются. Как настроить окружение и отправить pull request, написано в [CONTRIBUTING.md](CONTRIBUTING.md). Об уязвимостях сообщайте приватно, см. [SECURITY.md](SECURITY.md).

## Автор и лицензия

Автор проекта: Бахтиёр ([@tbmcompanygroup-bot](https://github.com/tbmcompanygroup-bot)).

[MIT](LICENSE). Код можно свободно использовать, менять и распространять, в том числе в коммерческих проектах.
