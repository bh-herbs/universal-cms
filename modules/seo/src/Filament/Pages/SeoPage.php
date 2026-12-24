<?php

namespace Modules\Seo\Filament\Pages;

use App\Cms\Settings;
use App\Models\Media;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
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
 * Настройки SEO: картинка для соцсетей и robots.txt.
 */
class SeoPage extends Page
{
    protected const KEYS = ['seo_image', 'seo_twitter', 'seo_robots'];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlassCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Site';

    protected static ?int $navigationSort = 50;

    protected static ?string $slug = 'seo';

    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('seo::seo.title');
    }

    public function getTitle(): string
    {
        return __('seo::seo.title');
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('seo.manage');
    }

    public function mount(): void
    {
        $this->form->fill(collect(self::KEYS)->mapWithKeys(fn (string $key) => [$key => cms_setting($key)])->all());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('seo::seo.social.title'))
                    ->description(__('seo::seo.social.description'))
                    ->schema([
                        FileUpload::make('seo_image')
                            ->label(__('seo::seo.social.image'))
                            ->helperText(__('seo::seo.social.image_hint'))
                            // Соцсети не показывают SVG и другие форматы.
                            ->acceptedFileTypes(array_values(array_intersect(Media::IMAGE_TYPES, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'])))
                            ->disk('uploads')
                            ->directory('seo')
                            ->visibility('public'),
                        TextInput::make('seo_twitter')
                            ->label(__('seo::seo.social.twitter'))
                            ->placeholder('@example')
                            ->regex('/^@\w{1,15}$/'),
                    ]),
                Section::make('robots.txt')
                    ->description(__('seo::seo.robots.description', ['url' => url('robots.txt')]))
                    ->schema([
                        Textarea::make('seo_robots')
                            ->hiddenLabel()
                            ->placeholder("User-agent: *\nDisallow:\n\nSitemap: ".route('sitemap'))
                            ->helperText(fn () => match (true) {
                                self::hasStaticFile() => __('seo::seo.robots.static_file'),
                                request()->getBasePath() !== '' => __('seo::seo.robots.subfolder'),
                                default => __('seo::seo.robots.hint'),
                            })
                            ->rows(10)
                            ->maxLength(20000)
                            ->extraInputAttributes(['style' => 'font-family: monospace']),
                    ]),
            ])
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
                        $this->removeStaticFileAction(),
                    ]),
                ]),
        ]);
    }

    /** До версии 0.1.2 robots.txt был файлом: веб-сервер отдаёт его сам, и текст из админки не виден. */
    public function removeStaticFileAction(): Action
    {
        return Action::make('removeStaticFile')
            ->label(__('seo::seo.robots.remove'))
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription(fn () => __('seo::seo.robots.remove_warning', ['text' => mb_substr((string) @file_get_contents(public_path('robots.txt')), 0, 500)]))
            ->visible(fn () => self::hasStaticFile())
            ->action(function (): void {
                $removed = @unlink(public_path('robots.txt'));

                Notification::make()
                    ->title(__($removed ? 'seo::seo.robots.removed' : 'seo::seo.robots.not_removed'))
                    ->status($removed ? 'success' : 'danger')
                    ->send();
            });
    }

    public static function hasStaticFile(): bool
    {
        return is_file(public_path('robots.txt'));
    }

    public function save(): void
    {
        app(Settings::class)->set(array_intersect_key($this->form->getState(), array_flip(self::KEYS)));

        Notification::make()->title(__('admin.settings.saved'))->success()->send();
    }
}
