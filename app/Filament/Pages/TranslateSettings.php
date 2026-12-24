<?php

namespace App\Filament\Pages;

use App\Cms\Locales;
use App\Cms\Settings;
use App\Cms\Themes\ThemeManager;
use App\Cms\Themes\ThemeSettings;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Livewire\Attributes\Locked;

/** Название сайта, описание и тексты темы на другом языке. Пустое поле: на сайте останется текст основного языка. */
class TranslateSettings extends Page
{
    protected const KEYS = ['site_name', 'site_description'];

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'settings/translate';

    #[Locked]
    public string $locale = '';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function getRoutePath(Panel $panel): string
    {
        return parent::getRoutePath($panel).'/{locale}';
    }

    public static function canAccess(): bool
    {
        return SiteSettings::canAccess();
    }

    public function getTitle(): string
    {
        return __('languages.title', ['title' => __('admin.settings.title'), 'language' => app(Locales::class)->all()[$this->locale]]);
    }

    public function mount(string $locale): void
    {
        abort_unless(isset(app(Locales::class)->translations()[$locale]), 404);

        $this->locale = $locale;
        $values = app(Settings::class)->all();
        $this->form->fill(array_combine($this->keys(), array_map(fn (string $key) => $values[Settings::translatedKey($key, $locale)] ?? null, $this->keys())));
    }

    /** @return array<int, string> */
    protected function keys(): array
    {
        return [...self::KEYS, 'theme_'.app(ThemeManager::class)->active()];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make(__('admin.settings.site'))
                ->description(__('languages.settings_hint'))
                ->schema([
                    TextInput::make('site_name')->label(__('admin.settings.site_name'))->placeholder(cms_setting('site_name'))->maxLength(255),
                    Textarea::make('site_description')->label(__('admin.settings.site_description'))->placeholder(cms_setting('site_description'))->rows(2),
                ]),
            ...app(ThemeSettings::class)->components(translation: true),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([
                    Action::make('save')->label(__('admin.settings.save'))->submit('save'),
                    Action::make('back')->label(__('languages.back'))->color('gray')->url(SiteSettings::getUrl()),
                ])]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        app(Settings::class)->set(array_combine(
            array_map(fn (string $key) => Settings::translatedKey($key, $this->locale), $this->keys()),
            array_map(fn (string $key) => $data[$key] ?? null, $this->keys()),
        ));

        Notification::make()->success()->title(__('admin.settings.saved'))->send();
    }
}
