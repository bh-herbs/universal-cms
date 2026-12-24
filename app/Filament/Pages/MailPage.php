<?php

namespace App\Filament\Pages;

use App\Cms\Mail\MailSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Throwable;
use UnitEnum;

/**
 * Почта: через какой сервер сайт отправляет письма.
 */
class MailPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $slug = 'mail';

    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('admin.mail.label');
    }

    public function getTitle(): string
    {
        return __('admin.mail.title');
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('settings.manage');
    }

    public function mount(): void
    {
        $this->form->fill(app(MailSettings::class)->values() + [
            'mailer' => app(MailSettings::class)->envConfigured() ? 'env' : 'none', 'port' => 587, 'encryption' => 'tls', 'from_address' => auth()->user()->email,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $smtp = fn (Get $get): bool => $get('mailer') === 'smtp';

        return $schema
            ->components([
                Section::make()
                    ->description(__('admin.mail.description'))
                    ->schema([
                        Select::make('mailer')
                            ->label(__('admin.mail.mailer'))
                            ->options(fn () => [
                                'none' => __('admin.mail.none'),
                                'smtp' => 'SMTP',
                                ...(app(MailSettings::class)->envConfigured() ? ['env' => __('admin.mail.env')] : []),
                            ])
                            ->selectablePlaceholder(false)
                            ->live()
                            ->required(),
                        TextInput::make('host')->label(__('admin.mail.host'))->placeholder('mail.example.com')
                            ->regex('/^[A-Za-z0-9.\-:\[\]]+$/')->maxLength(255)->required($smtp)->visible($smtp),
                        TextInput::make('port')->label(__('admin.mail.port'))->integer()->minValue(1)->maxValue(65535)->required($smtp)->visible($smtp),
                        Select::make('encryption')
                            ->label(__('admin.mail.encryption'))
                            ->options(['tls' => __('admin.mail.tls'), 'ssl' => __('admin.mail.ssl'), 'none' => __('admin.mail.no_encryption')])
                            ->selectablePlaceholder(false)
                            ->required($smtp)
                            ->visible($smtp),
                        TextInput::make('username')->label(__('admin.mail.username'))->autocomplete(false)->maxLength(255)->visible($smtp),
                        TextInput::make('password')
                            ->label(__('admin.mail.password'))
                            ->password()
                            ->autocomplete('new-password')
                            ->maxLength(255)
                            ->placeholder(fn () => app(MailSettings::class)->hasPassword() ? __('admin.mail.password_saved') : null)
                            ->helperText(fn () => app(MailSettings::class)->passwordIsLost() ? __('admin.mail.password_lost') : __('admin.mail.password_hint'))
                            ->visible($smtp),
                        TextInput::make('from_address')->label(__('admin.mail.from_address'))->helperText(__('admin.mail.from_hint'))
                            ->email()->maxLength(255)->required($smtp)->visible($smtp),
                        TextInput::make('from_name')->label(__('admin.mail.from_name'))->placeholder(cms_setting('site_name'))->maxLength(255)->visible($smtp),
                    ])
                    ->columns(2),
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
                        $this->testAction(),
                    ]),
                ]),
        ]);
    }

    public function testAction(): Action
    {
        return Action::make('test')
            ->label(__('admin.mail.test'))
            ->color('gray')
            ->modalDescription(__('admin.mail.test_description'))
            ->modalSubmitActionLabel(__('admin.mail.test_submit'))
            ->schema([
                TextInput::make('to')->label(__('admin.mail.test_to'))->email()->required()->default(fn () => auth()->user()->email),
            ])
            ->action(function (array $data): void {
                $this->store();
                $this->sendTest($data['to']);
            });
    }

    public function save(): void
    {
        $this->store();

        Notification::make()->title(__('admin.settings.saved'))->success()->send();
    }

    protected function store(): void
    {
        app(MailSettings::class)->save($this->form->getState());

        // Пароль не должен оставаться в состоянии страницы, которое уходит в браузер.
        $this->data['password'] = null;
    }

    protected function sendTest(string $to): void
    {
        if (! MailSettings::configured()) {
            Notification::make()->title(__('admin.mail.not_configured'))->warning()->send();

            return;
        }

        try {
            Mail::raw(__('admin.mail.test_body', ['site' => cms_setting('site_name'), 'url' => url('/')]), fn (Message $message) => $message
                ->to($to)
                ->subject(__('admin.mail.test_subject', ['site' => cms_setting('site_name')])));
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title(__('admin.mail.test_failed'))->body(e(mb_substr($e->getMessage(), 0, 500)))->danger()->persistent()->send();

            return;
        }

        Notification::make()->title(__('admin.mail.test_sent', ['to' => $to]))->success()->send();
    }
}
