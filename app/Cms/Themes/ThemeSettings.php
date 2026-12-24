<?php

namespace App\Cms\Themes;

use App\Cms\Content\Links;
use App\Cms\Hooks;
use App\Cms\Locales;
use App\Cms\Settings;
use App\Cms\Subfolder;
use App\Cms\UploadLimit;
use App\Models\Media;
use Closure;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

/**
 * Тексты и картинки темы, которые владелец меняет в настройках сайта. Тема описывает их в theme.json
 * необязательным ключом "settings": разделы с полями. Значения каждой темы хранятся отдельно и не теряются,
 * когда тему меняют на другую и обратно.
 */
class ThemeSettings
{
    /** @var array<string, array> тема => разделы: шаблон спрашивает десятки значений, а файл читаем один раз */
    protected array $sections = [];

    public function __construct(
        protected ThemeManager $themes,
        protected Settings $settings,
        protected Hooks $hooks,
    ) {}

    /**
     * Значение, готовое для шаблона: у картинки это адрес файла, у ссылки адрес с учётом папки сайта,
     * у блока ("shortcode") HTML, у списка массив таких же значений. Пустое поле: null, пустой список: [].
     */
    public function get(string $name): mixed
    {
        $field = collect($this->sections())->flatMap(fn (array $section) => $section['fields'])->firstWhere('name', $name);
        $values = $this->settings->get($this->key());

        return $field ? $this->value($field, is_array($values) ? $values[$name] ?? null : null) : null;
    }

    /**
     * Поля активной темы для страницы настроек. translation: те же поля для другого языка. Картинки у языков общие,
     * а в пустом поле видно, что останется на сайте.
     *
     * @return array<int, Section>
     */
    public function components(bool $translation = false): array
    {
        $values = $this->settings->get($this->key());
        $sections = [];

        foreach ($this->sections() as $section) {
            $fields = $translation ? array_filter($section['fields'], fn (array $field) => $field['type'] !== 'image') : $section['fields'];

            if ($fields) {
                $sections[] = Section::make($section['title'])
                    ->description($section['description'] ?? null)
                    ->statePath($this->key())
                    ->collapsible()
                    ->schema(array_map(function (array $field) use ($translation, $values): Component {
                        $component = $this->component($field);
                        $value = is_array($values) ? $values[$field['name']] ?? null : null;

                        return $translation && is_string($value) && ($component instanceof TextInput || $component instanceof Textarea)
                            ? $component->placeholder($value)
                            : $component;
                    }, array_values($fields)));
            }
        }

        return $sections;
    }

    /** @return array<int, array{title: string, fields: array<int, array<string, mixed>>}> */
    public function sections(): array
    {
        return $this->sections[$this->themes->active()] ??= $this->readSections();
    }

    protected function readSections(): array
    {
        $sections = $this->themes->all()[$this->themes->active()]['settings'] ?? [];
        $texts = Locales::manifestTexts($this->themes->path());

        return array_values(array_filter(array_map(function ($section) use ($texts): ?array {
            $fields = $this->fields(is_array($section) ? $section['fields'] ?? [] : [], $texts);

            return $fields ? [
                'title' => $this->translate($section['title'] ?? '', $texts),
                'description' => $this->translate($section['description'] ?? '', $texts) ?: null,
                'fields' => $fields,
            ] : null;
        }, is_array($sections) ? $sections : [])));
    }

    protected function key(): string
    {
        return 'theme_'.$this->themes->active();
    }

    /** Ошибка в theme.json чужой темы не должна закрывать страницу настроек, поэтому непонятное пропускаем. */
    protected function fields(mixed $fields, array $texts): array
    {
        return array_values(array_filter(array_map(function ($field) use ($texts): ?array {
            if (! is_array($field) || ! is_string($field['name'] ?? null) || ! preg_match('/^[a-z][a-z0-9_]*$/', $field['name'])) {
                return null;
            }

            return [
                'name' => $field['name'],
                'type' => is_string($field['type'] ?? null) ? $field['type'] : 'text',
                'label' => $this->translate($field['label'] ?? $field['name'], $texts),
                'hint' => $this->translate($field['hint'] ?? '', $texts) ?: null,
                'max' => is_int($field['max'] ?? null) ? $field['max'] : null,
                'fields' => $this->fields($field['fields'] ?? [], $texts),
            ];
        }, is_array($fields) ? $fields : [])));
    }

    protected function translate(mixed $text, array $texts): string
    {
        return is_string($text) ? $texts[$text] ?? $text : '';
    }

    protected function component(array $field): Component
    {
        $name = $field['name'];

        return match ($field['type']) {
            'textarea' => Textarea::make($name)->label($field['label'])->helperText($field['hint'])->rows(3)->maxLength($field['max'] ?? 2000),
            'image' => FileUpload::make($name)->label($field['label'])->helperText($field['hint'] ?? UploadLimit::hint())
                ->acceptedFileTypes(Media::IMAGE_TYPES)->disk('uploads')->directory('theme')->visibility('public'),
            'url' => TextInput::make($name)->label($field['label'])->helperText($field['hint'])->maxLength(500)
                ->rule(fn () => fn (string $attribute, $value, Closure $fail) => Links::isSafe((string) $value) || $fail(__('admin.menus.url_forbidden'))),
            'list' => Repeater::make($name)->label($field['label'])->helperText($field['hint'])
                ->schema(array_map($this->component(...), $field['fields']))
                ->defaultItems(0)->maxItems($field['max'] ?? 20)->reorderableWithButtons()->collapsible()
                ->itemLabel(fn (array $state) => ($first = $field['fields'][0]['name'] ?? null) && is_string($state[$first] ?? null) ? $state[$first] : null),
            default => TextInput::make($name)->label($field['label'])->helperText($field['hint'])->maxLength($field['max'] ?? 255),
        };
    }

    protected function value(array $field, mixed $value): mixed
    {
        if ($field['type'] === 'list') {
            return array_values(array_map(
                fn (array $item) => collect($field['fields'])->mapWithKeys(fn (array $child) => [$child['name'] => $this->value($child, $item[$child['name']] ?? null)])->all(),
                array_filter(is_array($value) ? $value : [], 'is_array'),
            ));
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return match ($field['type']) {
            'image' => Storage::disk('uploads')->url($value),
            'url' => Links::isSafe($value) ? Subfolder::link($value) : null,
            'shortcode' => $this->block($value),
            default => trim($value),
        };
    }

    /** Блок модуля по шорткоду. Модуль выключен или шорткод неверный: на сайте не показываем ничего. */
    protected function block(string $shortcode): ?HtmlString
    {
        $source = e(trim($shortcode));
        $html = trim((string) $this->hooks->filter('content.html', $source, null));

        return $html === '' || $html === $source ? null : new HtmlString($html);
    }
}
