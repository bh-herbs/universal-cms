<?php

namespace App\Filament\Pages;

use App\Cms\Modules\Module;
use App\Cms\Modules\ModuleManager;
use App\Cms\UploadLimit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;
use Throwable;
use UnitEnum;

class Modules extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPuzzlePiece;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    public static function getNavigationLabel(): string
    {
        return __('admin.modules.title');
    }

    public function getTitle(): string
    {
        return __('admin.modules.title');
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('modules.manage');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    protected function manager(): ModuleManager
    {
        return app(ModuleManager::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => collect($this->manager()->all())
                ->map(fn (Module $module) => [
                    'name' => $module->name,
                    'title' => $module->title(),
                    'version' => $module->version(),
                    'description' => $module->description(),
                    'enabled' => $this->manager()->isEnabled($module->name),
                    'core' => $module->isCore(),
                    'failed' => isset($this->manager()->failures()[$module->name]),
                    'problems' => implode('; ', array_filter([
                        ...$this->manager()->compatibilityProblems($module),
                        $this->manager()->failures()[$module->name] ?? null,
                    ])),
                ])
                ->all())
            ->columns([
                TextColumn::make('title')
                    ->label(__('admin.modules.module'))
                    ->description(fn (array $record) => $record['description'])
                    ->wrap(),
                TextColumn::make('version')->label(__('admin.modules.version')),
                TextColumn::make('enabled')
                    ->label(__('admin.modules.status'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state, array $record) => match (true) {
                        $record['failed'] => __('admin.modules.failed'),
                        $state => __('admin.modules.enabled'),
                        default => __('admin.modules.disabled'),
                    })
                    ->color(fn (bool $state, array $record) => match (true) {
                        $record['failed'] => 'danger',
                        $state => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('problems')
                    ->label(__('admin.modules.compatibility'))
                    ->placeholder('OK')
                    ->color('danger')
                    ->wrap(),
            ])
            ->recordActions([
                Action::make('enable')
                    ->label(__('admin.modules.enable'))
                    ->icon(Heroicon::OutlinedPlay)
                    ->color('success')
                    ->visible(fn (array $record) => ! $record['enabled'])
                    ->disabled(fn (array $record) => filled($record['problems']))
                    ->action(fn (array $record) => $this->run(fn () => $this->manager()->enable($record['name']), __('admin.modules.was_enabled'))),
                Action::make('disable')
                    ->label(__('admin.modules.disable'))
                    ->icon(Heroicon::OutlinedPause)
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(fn (array $record) => $record['enabled'] && ! $record['core'])
                    ->action(fn (array $record) => $this->run(fn () => $this->manager()->disable($record['name']), __('admin.modules.was_disabled'))),
                Action::make('uninstall')
                    ->label(__('admin.modules.uninstall'))
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('admin.modules.uninstall_warning'))
                    ->visible(fn (array $record) => ! $record['enabled'] && ! $record['core'])
                    ->action(fn (array $record) => $this->run(fn () => $this->manager()->uninstall($record['name'], deleteFiles: true), __('admin.modules.was_uninstalled'))),
            ])
            ->headerActions([
                Action::make('upload')
                    ->label(__('admin.modules.upload'))
                    ->icon(Heroicon::OutlinedArrowUpTray)
                    ->schema([
                        FileUpload::make('archive')
                            ->label(__('admin.modules.archive'))
                            ->disk('local')
                            ->directory('module-uploads')
                            ->acceptedFileTypes(['application/zip', 'application/x-zip-compressed'])
                            ->helperText(UploadLimit::hint())
                            ->required(),
                    ])
                    ->action(function (array $data) {
                        $path = Storage::disk('local')->path($data['archive']);

                        try {
                            $this->run(fn () => $this->manager()->installFromZip($path), __('admin.modules.was_installed'));
                        } finally {
                            Storage::disk('local')->delete($data['archive']);
                        }
                    }),
            ]);
    }

    protected function run(callable $operation, string $success): void
    {
        try {
            $operation();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title($success)->success()->send();

        // Перезагружаем страницу, чтобы меню админки отразило новые разделы модулей.
        $this->redirect(static::getUrl());
    }
}
