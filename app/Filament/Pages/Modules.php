<?php

namespace App\Filament\Pages;

use App\Cms\Modules\Module;
use App\Cms\Modules\ModuleManager;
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

    protected static string|UnitEnum|null $navigationGroup = 'Система';

    protected static ?string $navigationLabel = 'Модули';

    protected static ?string $title = 'Модули';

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
                    'problems' => implode('; ', $this->manager()->compatibilityProblems($module)),
                ])
                ->all())
            ->columns([
                TextColumn::make('title')
                    ->label('Модуль')
                    ->description(fn (array $record) => $record['description'])
                    ->wrap(),
                TextColumn::make('version')->label('Версия'),
                TextColumn::make('enabled')
                    ->label('Состояние')
                    ->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? 'Включён' : 'Выключен')
                    ->color(fn (bool $state) => $state ? 'success' : 'gray'),
                TextColumn::make('problems')
                    ->label('Совместимость')
                    ->placeholder('OK')
                    ->color('danger')
                    ->wrap(),
            ])
            ->recordActions([
                Action::make('enable')
                    ->label('Включить')
                    ->icon(Heroicon::OutlinedPlay)
                    ->color('success')
                    ->visible(fn (array $record) => ! $record['enabled'])
                    ->disabled(fn (array $record) => filled($record['problems']))
                    ->action(fn (array $record) => $this->run(fn () => $this->manager()->enable($record['name']), 'Модуль включён')),
                Action::make('disable')
                    ->label('Отключить')
                    ->icon(Heroicon::OutlinedPause)
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(fn (array $record) => $record['enabled'] && ! $record['core'])
                    ->action(fn (array $record) => $this->run(fn () => $this->manager()->disable($record['name']), 'Модуль отключён')),
                Action::make('uninstall')
                    ->label('Удалить')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Таблицы и данные модуля будут удалены из базы, файлы модуля будут удалены с сервера.')
                    ->visible(fn (array $record) => ! $record['enabled'] && ! $record['core'])
                    ->action(fn (array $record) => $this->run(fn () => $this->manager()->uninstall($record['name'], deleteFiles: true), 'Модуль удалён')),
            ])
            ->headerActions([
                Action::make('upload')
                    ->label('Установить из zip')
                    ->icon(Heroicon::OutlinedArrowUpTray)
                    ->schema([
                        FileUpload::make('archive')
                            ->label('Архив модуля')
                            ->disk('local')
                            ->directory('module-uploads')
                            ->acceptedFileTypes(['application/zip', 'application/x-zip-compressed'])
                            ->required(),
                    ])
                    ->action(function (array $data) {
                        $path = Storage::disk('local')->path($data['archive']);

                        try {
                            $this->run(fn () => $this->manager()->installFromZip($path), 'Модуль установлен. Включите его в списке.');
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
