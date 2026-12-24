# Universal CMS

[English](README.md) · **Русский**

Модульная CMS на Laravel и Filament для обычного PHP-хостинга. Ядро маленькое, всё остальное подключается модулями.

- **Ядро:** пользователи и роли с правами, модули, темы, меню, медиафайлы, настройки, карта сайта, веб-установщик.
- **Модули в комплекте:** «Страницы» (любую можно сделать главной) и «Блог» (рубрики, отложенная публикация, RSS). Включаются отдельно: типы контента (свои виды записей без кода), формы, SEO, поиск, галерея. Описание на английском: [docs/modules.md](docs/modules.md).
- **Темы:** Default, Landing (одна страница для малого бизнеса) и Corporate (услуги, о компании, новости, контакты). Чистый CSS без сборки, тексты и картинки темы меняются в настройках сайта.
- **Языки:** сайт может быть сразу на английском, русском и узбекском, с переводами страниц, записей, меню и своих типов: [docs/languages.md](docs/languages.md). Админка на тех же трёх языках.
- **История и черновики:** кто, что и когда изменил, сравнение и возврат, черновик рядом с опубликованной версией, просмотр и публикация в назначенное время: [docs/revisions.md](docs/revisions.md).
- **REST API:** опубликованные страницы, записи и меню в JSON, только чтение, выключен, пока вы его не включите: [docs/api.md](docs/api.md).
- **Готовые страницы:** файловый кэш для гостей, сбрасывается при любом изменении содержимого: [docs/hosting.md](docs/hosting.md#ready-pages).
- **Обновление из админки:** загрузите zip новой версии, CMS сделает копию базы, заменит файлы и сама вернётся назад при ошибке: [docs/updating.md](docs/updating.md).

Подробная документация на английском.

![Главная админки](docs/screenshots/admin-dashboard.png)

## Попробовать на своём компьютере

```bash
git clone https://github.com/bh-herbs/universal-cms.git
cd universal-cms
CMS_LOCALE=ru docker compose up
```

Сайт откроется на <http://localhost:8000>, админка на `/admin`: `admin@example.com` / `password`. Это демо только для своего компьютера. `docker compose stop` сохраняет данные, `docker compose down` удаляет. Другой порт: `CMS_PORT=8090`.

## Требования к хостингу

- PHP 8.4.1+ с расширениями pdo, mbstring, openssl, tokenizer, xml, ctype, json, fileinfo, zip, intl. Рекомендуются версии с исправлениями безопасности от 19 ноября 2026: 8.4.28+ или 8.5.13+ (установщик и админка предупредят, если версия старее)
- MySQL 8+ или MariaDB 10.6+ (для небольших сайтов подойдёт SQLite)
- Node.js, Redis, SSH и composer на сервере **не нужны**

## Установка на хостинг

1. Скачайте архив `universal-cms-<версия>.zip` из раздела [Releases](https://github.com/bh-herbs/universal-cms/releases). Если его там ещё нет, соберите на своём компьютере командой `scripts/build-release.sh`. Зависимости уже внутри.
2. Загрузите и распакуйте его через файловый менеджер хостинга.
3. Направьте домен на папку `public/`. Если хостинг этого не позволяет, оставьте корень сайта на папке CMS: файл `.htaccess` в корне сам перенаправит запросы в `public/`.
4. Создайте базу данных в панели хостинга и откройте сайт в браузере. Мастер установки проверит хостинг, спросит доступ к базе и данные администратора.
5. Админка находится по адресу `/admin`.

CMS работает и в подпапке (`example.com/cms`). Проверенные варианты размещения, лимиты и ограничения описаны в [docs/hosting.md](docs/hosting.md) (на английском).

Установка из консоли (VPS, автоматизация): заполните `DB_*` в `.env` и выполните `php artisan cms:install`.

## Устройство

```
app/Cms/                ядро: модули, темы, хуки, права, настройки, установщик
app/Filament/           разделы админки ядра
lang/{язык}/            переводы ядра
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

Чтобы раздел попал в группу меню ядра, укажите `$navigationGroup`: `'Content'`, `'Site'` или `'System'`. В меню группа показывается на языке сайта. Прежние русские названия тоже работают.

Если модель хранит HTML из редактора, добавьте преобразование `'body' => App\Cms\Content\CleanHtml::class`: оно убирает скрипты и другую опасную разметку при сохранении и при чтении, а форматирование оставляет. Свою разметку (например, видео) добавляйте в хуке `content.html`, он работает после очистки.

Новые хуки в 0.1.3:

- `admin.resources`: разделы админки, которые зависят от данных;
- `content-types.fields`: свой вид поля для типов контента;
- `entry.saving`, `entry.saved`, `entry.deleted`: события записей своих типов;
- `translation.saved`, `translation.deleted`: события переводов;
- `site.alternates`: изменить адреса открытой страницы на других языках;
- `content.changed`: изменилось то, что видят посетители;
- `page_cache.skip`, `page_cache.until`: не брать готовую страницу; когда готовые страницы устареют;
- `api.resources`: свой раздел REST API;
- `cms.updated`: действия после обновления CMS.

Новые хуки в 0.1.2:

- `theme.head`: добавить теги в `<head>` всех страниц, не меняя тему;
- `robots.txt`: изменить текст `/robots.txt`;
- `search.results`: отдать записи модуля поиску по сайту.

Переводы модуля: `lang/{язык}/файл.php`, в коде `__('shop::файл.ключ')`. Название, описание и права из `module.json` переводятся в `lang/{язык}.json`, ключ — текст из манифеста. Без этого файла показывается текст из `module.json`.

Модули включают, отключают, удаляют и ставят из zip в админке (Система → Модули) или командой `php artisan cms:module {list|enable|disable|uninstall|install} {имя или путь к zip}`. Отключение сохраняет данные, удаление стирает таблицы модуля.

### Хуки

| Хук | Тип | Для чего |
|---|---|---|
| `front.resolve` | фильтр | ответить на адрес сайта: `fn ($response, string $path) => $response ?? ...` |
| `home.blocks` | фильтр | добавить блоки на стандартную главную темы |
| `sitemap.urls` | фильтр | добавить адреса в `/sitemap.xml` |
| `search.results` | фильтр | ответить на поисковый запрос: `fn (array $results, SearchQuery $query) => [...$results, ...]` |
| `robots.txt` | фильтр | изменить текст `/robots.txt` |
| `theme.head` | фильтр | добавить теги в `<head>` каждой страницы: `fn (string $html, array $meta) => ...` |
| `admin.settings.fields` | фильтр | добавить поля на страницу настроек |
| `permissions` | фильтр | изменить список прав |
| `content.html` | фильтр | обработать HTML страницы или записи перед выводом |
| `install.menu_items` | фильтр | добавить пункты в главное меню при установке |
| `cms.installed` | событие | создать стартовый контент при установке |
| `module.enabled`, `module.disabled`, `module.uninstalled` | события | реакция на изменения модулей |
| `cms.updated` | событие | CMS обновили из админки, сайт ещё закрыт: `fn (string $from, string $to) => ...` |
| `content.changed` | событие | изменилось то, что видят посетители |
| `entry.saving`, `entry.saved`, `entry.deleted` | события | записи своих типов |
| `translation.saved`, `translation.deleted` | события | переводы |
| `site.alternates` | фильтр | адреса открытой страницы на других языках |
| `content-types.fields` | фильтр | свой вид поля для типов контента |
| `admin.resources` | фильтр | разделы админки, которые зависят от данных |
| `api.resources` | фильтр | свой раздел REST API |
| `page_cache.skip`, `page_cache.until` | фильтры | не брать готовую страницу; когда готовые страницы устареют сами |

Аргументы всех хуков и правила совместимости: [docs/api-v1.md](docs/api-v1.md).

### Тема

```
themes/my-theme/
  theme.json              название, версия, места для меню ("menus"), поля для владельца ("settings")
  views/layouts/app.blade.php
  views/home.blade.php    главная, если в настройках не выбрана страница
  views/404.blade.php
  views/modules/blog/...  переопределение шаблонов модуля blog
  assets/                 CSS, JS, картинки: {{ theme_asset('style.css') }}
  lang/                   переводы: __('theme-my-theme::файл.ключ')
```

В `<head>` макета подключите `@include('theme::partials.head')`: он выводит заголовок, описание и теги модулей.

Недостающие шаблоны берутся из темы `default`. Помощники для шаблонов: `cms_setting()`, `cms_menu('main')`, `cms_entries('event')`, `cms_languages()`, `cms_date()`, `cms_filter()`, `theme_asset()`, `theme_setting()`.

Необязательный ключ `settings` в `theme.json` описывает тексты и картинки темы, которые владелец меняет в настройках сайта. Формат описан в [docs/extending.md](docs/extending.md#texts-and-pictures-of-a-theme).

## Разработка

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan cms:install     # по умолчанию SQLite
php artisan serve
php artisan test
scripts/build-release.sh    # архив для хостинга в build/
```

## Что дальше

- Заморозка API модулей и версия 1.0: предложение в [docs/api-v1.md](docs/api-v1.md)
- Визуальный редактор страниц из блоков

## Участие в разработке

Проект открытый, доработки приветствуются. Как настроить окружение и отправить pull request, написано в [CONTRIBUTING.ru.md](CONTRIBUTING.ru.md). Об уязвимостях сообщайте приватно, см. [SECURITY.md](SECURITY.md).

## Автор и лицензия

Автор проекта: Бахтиёр ([@tbmcompanygroup-bot](https://github.com/tbmcompanygroup-bot)).

[MIT](LICENSE). Код можно свободно использовать, менять и распространять, в том числе в коммерческих проектах.
