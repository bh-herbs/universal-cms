<?php

return [
    // Версия ядра. Модули указывают совместимость с ней в module.json ("requires.cms").
    'version' => '0.1.3',

    // Откуда скачивать новые версии: ссылка на странице обновления.
    'releases_url' => 'https://github.com/bh-herbs/universal-cms/releases',

    // Принудительно считать CMS установленной (используется в тестах).
    'installed' => env('CMS_INSTALLED'),

    // Список включённых модулей через запятую вместо таблицы cms_modules (используется в тестах).
    'modules_override' => env('CMS_MODULES'),

    'modules_path' => base_path('modules'),
    'themes_path' => base_path('themes'),

    // Модули, которые установщик включает по умолчанию.
    'default_modules' => ['pages', 'blog'],

    'default_theme' => 'default',

    // Языки интерфейса сайта и админки: папки в lang/ ядра, модулей и тем.
    'locales' => [
        'en' => 'English',
        'ru' => 'Русский',
        'uz' => 'O‘zbekcha',
    ],

    'php' => [
        // Ниже этой версии установщик не запускается.
        'minimum' => '8.4.1',

        // Версии с последними исправлениями безопасности (выпуск PHP от 19 ноября 2026) по веткам.
        // На более старых патч-версиях установщик и админка показывают предупреждение.
        'secure' => [
            '8.4' => '8.4.28',
            '8.5' => '8.5.13',
        ],
    ],

    // Файл базы, если в установщике выбран SQLite.
    'sqlite_path' => env('CMS_SQLITE_PATH', database_path('database.sqlite')),
];
