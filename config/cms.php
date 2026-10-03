<?php

return [
    // Версия ядра. Модули указывают совместимость с ней в module.json ("requires.cms").
    'version' => '0.1.0',

    // Принудительно считать CMS установленной (используется в тестах).
    'installed' => env('CMS_INSTALLED'),

    // Список включённых модулей через запятую вместо таблицы cms_modules (используется в тестах).
    'modules_override' => env('CMS_MODULES'),

    'modules_path' => base_path('modules'),
    'themes_path' => base_path('themes'),

    // Модули, которые установщик включает по умолчанию.
    'default_modules' => ['pages', 'blog'],

    'default_theme' => 'default',

    // Файл базы, если в установщике выбран SQLite.
    'sqlite_path' => env('CMS_SQLITE_PATH', database_path('database.sqlite')),
];
