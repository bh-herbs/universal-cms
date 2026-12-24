<?php

namespace Modules\Content;

use App\Cms\Locales;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * Единственная проверка описания типа: через неё проходят и форма в админке, и импорт JSON, и типы из модулей.
 * Неизвестные ключи запрещены, вид поля ищется только в реестре FieldTypes.
 */
class TypeSchema
{
    public const MAX_FIELDS = 100;

    /** Значок в меню админки: только из этого списка. */
    public const ICONS = [
        'home', 'building-office', 'building-storefront', 'map-pin', 'calendar-days', 'ticket', 'users', 'user', 'academic-cap',
        'briefcase', 'wrench-screwdriver', 'truck', 'shopping-bag', 'shopping-cart', 'gift', 'banknotes', 'heart', 'star', 'trophy',
        'camera', 'film', 'musical-note', 'book-open', 'newspaper', 'document-text', 'chat-bubble-left-right', 'question-mark-circle',
        'light-bulb', 'puzzle-piece', 'globe-alt', 'cube', 'rectangle-stack',
    ];

    public const DEFAULT_ICON = 'rectangle-stack';

    public const KEY = '/^[a-z][a-z0-9_]*$/';

    public const SLUG = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    protected const FIELD_KEYS = ['key', 'type', 'label', 'hint', 'required', 'settings', 'filter', 'list', 'removed'];

    public function __construct(protected FieldTypes $kinds, protected Locales $locales) {}

    /**
     * Проверяет описание и приводит его к виду, в котором оно хранится.
     *
     * @param  array<string, mixed>  $data
     * @return array{key: string, slug: string, title: string, singular: string, icon: string, has_archive: bool, per_page: int, home_count: int, in_api: bool, fields: array<int, array<string, mixed>>}
     */
    public function check(array $data): array
    {
        $this->onlyKeys($data, ['key', 'slug', 'title', 'singular', 'icon', 'has_archive', 'per_page', 'home_count', 'in_api', 'fields'], __('content::content.type'));

        $clean = $this->validate($data, [
            'key' => ['required', 'string', 'max:50', 'regex:'.self::KEY],
            'slug' => ['required', 'string', 'max:100', 'regex:'.self::SLUG],
            'title' => ['required', 'string', 'max:255'],
            'singular' => ['required', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'in:'.implode(',', self::ICONS)],
            'has_archive' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
            'home_count' => ['nullable', 'integer', 'between:0,12'],
            'in_api' => ['nullable', 'boolean'],
            'fields' => ['present', 'array', 'list', 'max:'.self::MAX_FIELDS],
            'fields.*' => ['array'],
        ], __('content::content.type'));

        return [
            'key' => $clean['key'],
            'slug' => $clean['slug'],
            'title' => trim($clean['title']),
            'singular' => trim($clean['singular']),
            'icon' => $clean['icon'] ?? self::DEFAULT_ICON,
            'has_archive' => (bool) ($clean['has_archive'] ?? true),
            'per_page' => (int) ($clean['per_page'] ?? 12),
            'home_count' => (int) ($clean['home_count'] ?? 0),
            'in_api' => (bool) ($clean['in_api'] ?? false),
            'fields' => $this->fields($data['fields']),
        ];
    }

    /**
     * @param  array<int, mixed>  $fields
     * @return array<int, array<string, mixed>>
     */
    public function fields(array $fields, bool $nested = false): array
    {
        $result = [];
        $used = array_filter(array_map(fn ($field) => is_array($field) && is_string($field['key'] ?? null) ? $field['key'] : null, $fields));

        foreach (array_values($fields) as $index => $field) {
            if (! is_array($field)) {
                throw new InvalidSchema(__('content::content.errors.field', ['field' => $index + 1]));
            }

            $name = __('content::content.errors.field_name', ['field' => is_string($field['label'] ?? null) && $field['label'] !== '' ? Str::limit($field['label'], 60) : $index + 1]);

            if (blank($field['key'] ?? null) && is_string($field['label'] ?? null)) {
                $field['key'] = self::keyFrom($field['label'], $used);
                $used[] = $field['key'];
            }

            $clean = $this->field($field, $name, $nested);

            if (isset($result[$clean['key']])) {
                throw new InvalidSchema(__('content::content.errors.duplicate', ['key' => $clean['key']]));
            }

            $result[$clean['key']] = $clean;
        }

        return array_values($result);
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>
     */
    protected function field(array $field, string $name, bool $nested): array
    {
        $this->onlyKeys($field, self::FIELD_KEYS, $name);

        $clean = $this->validate($field, [
            'key' => ['required', 'string', 'max:50', 'regex:'.self::KEY],
            'type' => ['required', 'string', 'max:50'],
            'label' => ['required', 'string', 'max:255'],
            'hint' => ['nullable', 'string', 'max:500'],
            'required' => ['nullable', 'boolean'],
            'filter' => ['nullable', 'boolean'],
            'list' => ['nullable', 'boolean'],
            'removed' => ['nullable', 'boolean'],
            'settings' => ['nullable', 'array'],
        ], $name);

        // Только ключ из реестра. Строка "App\\Models\\User" здесь просто неизвестный вид.
        $kind = $this->kinds->find($clean['type']);
        $settings = $field['settings'] ?? [];

        if ($kind === null) {
            // Поле выключенного модуля уже лежит в базе скрытым: описание не трогаем, но и новых таких не принимаем.
            throw new InvalidSchema($name.': '.__('content::content.errors.kind', ['type' => Str::limit($clean['type'], 60)]));
        }

        if ($nested && ! $kind->canRepeat()) {
            throw new InvalidSchema($name.': '.__('content::content.errors.nested'));
        }

        if ($nested || $kind->indexColumn() === null) {
            unset($clean['filter']);
        }

        if ($nested || ! $kind->canList()) {
            unset($clean['list']);
        }

        $rules = $kind->settingsRules();
        $this->onlyKeys($settings, array_unique(array_map(fn (string $key) => explode('.', $key)[0], array_keys($rules))), $name);
        $this->validate($settings, $rules, $name);

        return Field::fromArray(['settings' => $kind->cleanSettings($settings)] + $clean)->toArray();
    }

    /**
     * Занят ли адрес /slug чем-то, кроме типов контента: разделом модуля, папкой сайта, страницей или языком.
     */
    public function addressTaken(string $slug): bool
    {
        if ($this->locales->has($slug) || in_array($slug, ['admin', 'install', 'api', 'uploads', 'storage', 'up'], true) || file_exists(public_path($slug))) {
            return true;
        }

        $request = Request::create('/'.$slug);

        try {
            $route = Route::getRoutes()->match($request);

            if ($route instanceof LaravelRoute && $route->getName() !== 'front') {
                return true;
            }
        } catch (Throwable) {
            // Такого маршрута нет: адрес свободен.
        }

        return cms_filter('front.resolve', null, $slug, $request) !== null;
    }

    /** @param  array<int, string>  $used */
    public static function keyFrom(string $label, array $used = []): string
    {
        $base = trim(mb_substr(Str::slug($label, '_'), 0, 40), '_');
        $base = preg_match('/^[a-z]/', $base) ? $base : trim('field_'.$base, '_');

        for ($key = $base, $n = 2; in_array($key, $used, true); $n++) {
            $key = $base.'_'.$n;
        }

        return $key;
    }

    /** @param  array<int, string>  $allowed */
    protected function onlyKeys(array $data, array $allowed, string $name): void
    {
        if ($extra = array_diff(array_keys($data), $allowed)) {
            throw new InvalidSchema($name.': '.__('content::content.errors.extra', ['keys' => Str::limit(implode(', ', $extra), 100)]));
        }
    }

    /** @return array<string, mixed> */
    protected function validate(array $data, array $rules, string $name): array
    {
        $validator = Validator::make($data, $rules);

        if ($validator->fails()) {
            throw new InvalidSchema($name.': '.$validator->errors()->first());
        }

        return $validator->validated();
    }
}
