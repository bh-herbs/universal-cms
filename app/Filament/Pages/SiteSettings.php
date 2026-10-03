<?php

namespace App\Filament\Pages;

use App\Cms\Hooks;
use App\Cms\Settings;
use App\Cms\Themes\ThemeManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Настройки сайта. Модули добавляют свои поля через фильтр "admin.settings.fields".
 */
class SiteSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Сайт';

    protected static ?string $navigationLabel = 'Настройки';

    protected static ?string $title = 'Настройки сайта';

    protected static ?string $slug = 'settings';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('settings.manage');
    }

    public function mount(): void
    {
        $this->form->fill(app(Settings::class)->all() + [
            'theme' => app(ThemeManager::class)->active(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $fields = [
            Section::make('Сайт')
                ->schema([
                    TextInput::make('site_name')
                        ->label('Название сайта')
                        ->required()
                        ->maxLength(255),
                    Textarea::make('site_description')
                        ->label('Описание сайта')
                        ->helperText('Используется в мета-теге description на страницах без своего описания.')
                        ->rows(2),
                ]),
            Section::make('Внешний вид')
                ->schema([
                    Select::make('theme')
                        ->label('Тема')
                        ->options(fn () => collect(app(ThemeManager::class)->all())
                            ->map(fn (array $theme) => $theme['title'].' '.$theme['version'])
                            ->all())
                        ->required(),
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
                        Action::make('save')->label('Сохранить')->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        app(Settings::class)->set($this->form->getState());

        Notification::make()->title('Настройки сохранены')->success()->send();
    }
}
