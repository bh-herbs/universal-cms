<?php

namespace App\Filament\Pages;

use App\Cms\Cache\PageCache;
use App\Cms\Hooks;
use App\Cms\Locales;
use App\Cms\Mail\MailSettings;
use App\Cms\Settings;
use App\Cms\Themes\ThemeManager;
use App\Cms\Themes\ThemeSettings;
use App\Cms\TrustedProxies;
use App\Http\Controllers\ApiController;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use UnitEnum;

/**
 * Настройки сайта. Модули добавляют свои поля через фильтр "admin.settings.fields".
 */
class SiteSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Site';

    protected static ?string $slug = 'settings';

    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.label');
    }

    public function getTitle(): string
    {
        return __('admin.settings.title');
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('settings.manage');
    }

    public function mount(): void
    {
        // Настройки почты сюда не попадают: состояние страницы уходит в браузер, а там пароль, хоть и зашифрованный.
        $this->form->fill(Arr::except(app(Settings::class)->all(), MailSettings::KEY) + [
            'theme' => app(ThemeManager::class)->active(),
            'locale' => app(Locales::class)->current(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $fields = [
            Section::make(__('admin.settings.site'))
                ->schema([
                    TextInput::make('site_name')
                        ->label(__('admin.settings.site_name'))
                        ->required()
                        ->maxLength(255),
                    Textarea::make('site_description')
                        ->label(__('admin.settings.site_description'))
                        ->helperText(__('admin.settings.site_description_hint'))
                        ->rows(2),
                    Select::make('locale')
                        ->label(__('admin.settings.locale'))
                        ->helperText(__('admin.settings.locale_hint'))
                        ->options(fn () => app(Locales::class)->all())
                        ->live()
                        ->rule(fn () => function (string $attribute, mixed $value, Closure $fail): void {
                            if ($value !== app(Locales::class)->default() && app(Locales::class)->hasTranslations()) {
                                $fail(__('languages.main_fixed'));
                            }
                        })
                        ->required(),
                    Select::make('timezone')
                        ->label(__('admin.settings.timezone'))
                        ->helperText(__('admin.settings.timezone_hint'))
                        ->options(fn () => array_combine(timezone_identifiers_list(), timezone_identifiers_list()))
                        ->searchable()
                        ->placeholder('UTC'),
                    CheckboxList::make('languages')
                        ->label(__('languages.extra'))
                        ->helperText(__('languages.extra_hint'))
                        ->options(fn (Get $get) => array_diff_key(app(Locales::class)->all(), [(string) $get('locale') => 1]))
                        ->rule(fn () => function (string $attribute, mixed $value, Closure $fail): void {
                            foreach (array_diff((array) $value, array_keys(app(Locales::class)->languages())) as $locale) {
                                if ($taken = app(Locales::class)->takenBy($locale)) {
                                    $fail(__('languages.address_taken', ['address' => $taken]));
                                }
                            }
                        }),
                ]),
            Section::make(__('admin.settings.appearance'))
                ->schema([
                    Select::make('theme')
                        ->label(__('admin.settings.theme'))
                        ->options(fn () => collect(app(ThemeManager::class)->all())
                            ->map(fn (array $theme) => $theme['title'].' '.$theme['version'])
                            ->all())
                        ->required(),
                ]),
            ...app(ThemeSettings::class)->components(),
            Section::make(__('revisions.versions'))
                ->schema([
                    TextInput::make('revisions_limit')
                        ->label(__('revisions.limit'))
                        ->helperText(__('revisions.limit_help'))
                        ->integer()->minValue(1)->maxValue(500)->placeholder('50'),
                ]),
            Section::make(__('admin.settings.speed'))
                ->schema([
                    Toggle::make('page_cache')
                        ->label(__('admin.settings.page_cache'))
                        ->helperText(__('admin.settings.page_cache_hint')),
                ]),
            Section::make(__('admin.settings.api'))
                ->schema([
                    Toggle::make('api_enabled')
                        ->label(__('admin.settings.api_enabled'))
                        ->helperText(__('admin.settings.api_hint', ['url' => url('api/v1')])),
                    TextInput::make('api_rate_limit')
                        ->label(__('admin.settings.api_limit'))
                        ->integer()->minValue(1)->maxValue(10000)->placeholder((string) ApiController::RATE_LIMIT),
                ]),
            Section::make(__('admin.settings.proxy'))
                ->description(fn () => app(TrustedProxies::class)->hint(request()))
                ->schema([
                    Toggle::make('proxy_cloudflare')
                        ->label(__('admin.settings.proxy_cloudflare'))
                        ->helperText(__('admin.settings.proxy_cloudflare_hint')),
                    Textarea::make('proxy_addresses')
                        ->label(__('admin.settings.proxy_addresses'))
                        ->helperText(__('admin.settings.proxy_addresses_hint'))
                        ->placeholder("127.0.0.1\n10.0.0.0/8")
                        ->rows(3)
                        ->maxLength(2000)
                        ->rule(fn () => function (string $attribute, mixed $value, Closure $fail): void {
                            foreach (TrustedProxies::parse($value) as $address) {
                                if (! TrustedProxies::isValid($address)) {
                                    $fail(__('admin.settings.proxy_invalid', ['address' => $address]));
                                }
                            }
                        }),
                ]),
        ];

        return $schema
            ->components(app(Hooks::class)->filter('admin.settings.fields', $fields))
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label(__('admin.settings.save'))->submit('save'),
                    ]),
                ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        $languages = app(Locales::class)->translations();

        return [
            Action::make('clearPages')
                ->label(__('admin.settings.page_cache_clear'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->visible(fn () => app(PageCache::class)->isEnabled())
                ->action(function (): void {
                    app(PageCache::class)->flush();
                    Notification::make()->title(__('admin.settings.page_cache_cleared'))->success()->send();
                }),
            ActionGroup::make(array_map(fn (string $locale, string $name) => Action::make('translate_'.$locale)
                ->label($name)
                ->url(TranslateSettings::getUrl(['locale' => $locale])), array_keys($languages), $languages))
                ->label(__('languages.translations'))
                ->icon(Heroicon::OutlinedLanguage)
                ->color('gray')
                ->button()
                ->visible($languages !== []),
        ];
    }

    public function save(): void
    {
        $locales = app(Locales::class);
        $previous = [$locales->languages(), app(ThemeManager::class)->active()];

        app(Settings::class)->set($this->form->getState());
        $locales->apply();

        Notification::make()->title(__('admin.settings.saved'))->success()->send();

        // Подписи страницы уже выведены на прежнем языке, а поля принадлежат прежней теме, поэтому открываем её заново.
        if ([$locales->languages(), app(ThemeManager::class)->active()] !== $previous) {
            $this->redirect(static::getUrl());
        }
    }
}
