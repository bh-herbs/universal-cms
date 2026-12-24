<?php

namespace Modules\Content\Filament\Resources\ContentTypes\Pages;

use App\Cms\Filament\TranslatesRecord;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\Content\Field;
use Modules\Content\Fields\FieldType;
use Modules\Content\FieldTypes;
use Modules\Content\Filament\Resources\ContentTypes\ContentTypeResource;
use Modules\Content\InvalidSchema;
use Modules\Content\Models\ContentType;
use Modules\Content\SchemaTask;
use Modules\Content\TypeTransfer;

class EditContentType extends EditRecord
{
    use ChecksSchema, TranslatesRecord;

    protected static string $resource = ContentTypeResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['fields'] = $this->fieldsForForm($data['fields'] ?? []);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->checkSchema(['key' => $this->getRecord()->key] + $data);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }

    /** Проверки, которым нужна прежняя версия типа: занятый ключ скрытого поля, незаконченная работа. */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return parent::handleRecordUpdate($record, $data);
        } catch (InvalidSchema $e) {
            throw ValidationException::withMessages(['data.fields' => $e->getMessage()]);
        }
    }

    /** Страница сама продолжает работу с записями, пока та не закончится. */
    public function continueTask(): void
    {
        if (app(SchemaTask::class)->run($this->getRecord(), 5)) {
            Notification::make()->success()->title(__('content::content.task.done'))->send();
            $this->redirect($this->getRedirectUrl());
        }
    }

    protected function convertAction(): Action
    {
        $kinds = app(FieldTypes::class);
        $type = fn (): ContentType => $this->getRecord();
        $to = fn (Get $get): array => collect($kinds->all())
            ->filter(fn (FieldType $kind) => in_array($type()->activeFields()[(string) $get('field')]->type ?? null, $kind->convertsFrom(), true))
            ->map(fn (FieldType $kind) => $kind->label())
            ->all();

        return Action::make('convert')
            ->label(__('content::content.convert.action'))
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->modalDescription(__('content::content.convert.hint'))
            ->schema([
                Select::make('field')
                    ->label(__('content::content.fields.field'))
                    ->options(fn () => array_map(fn (Field $field) => $field->label, $type()->activeFields()))
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('kind', null))
                    ->required(),
                Select::make('kind')
                    ->label(__('content::content.convert.kind'))
                    ->options($to)
                    ->live()
                    ->afterStateUpdated(function (Get $get, Set $set, ?string $state) use ($type): void {
                        // Варианты списка предлагаем из того, что уже введено.
                        $set('settings', $state === 'select' ? ['_' => '1', 'options' => array_map(
                            fn (string $label) => ['label' => $label, 'value' => null],
                            app(SchemaTask::class)->distinctValues($type(), (string) $get('field')),
                        )] : ['_' => '1']);
                    })
                    ->visible(fn (Get $get) => filled($get('field')))
                    ->helperText(fn (Get $get) => $to($get) ? null : __('content::content.convert.none'))
                    ->required(),
                ContentTypeResource::settingsGroup(fn (Get $get) => $get('../kind') ?? $get('kind')),
                TextEntry::make('preview')
                    ->label(__('content::content.convert.preview'))
                    ->state(fn (Get $get) => $this->convertPreview((string) $get('field'), (string) $get('kind'), $get('settings')))
                    ->visible(fn (Get $get) => filled($get('kind'))),
            ])
            ->action(fn (array $data) => $this->change(fn (SchemaTask $task, ContentType $type) => $task->convert(
                $type, $data['field'], $data['kind'], $this->settingsFromForm($data['kind'], $data['settings'] ?? []),
            )));
    }

    protected function convertPreview(string $field, string $kind, mixed $settings): string
    {
        try {
            $result = app(SchemaTask::class)->preview($this->getRecord(), $field, $kind, $this->settingsFromForm($kind, $settings));
        } catch (InvalidSchema $e) {
            return $e->getMessage();
        }

        return implode(' ', array_filter([
            __('content::content.convert.result', ['filled' => $result['filled'], 'good' => $result['filled'] - $result['lost']]),
            $result['lost'] ? __('content::content.convert.lost', ['count' => $result['lost'], 'samples' => implode('; ', $result['samples'])]) : null,
            $result['checked'] < $result['total'] ? __('content::content.convert.partly', ['checked' => $result['checked'], 'total' => $result['total']]) : null,
        ]));
    }

    protected function hiddenFieldAction(string $name): Action
    {
        return Action::make($name)
            ->label(__('content::content.'.$name.'.action'))
            ->modalDescription(__('content::content.'.$name.'.hint'))
            ->visible(fn () => app(SchemaTask::class)->hidden($this->getRecord()) !== [])
            ->schema([
                Select::make('field')
                    ->label(__('content::content.fields.hidden'))
                    ->options(fn () => app(SchemaTask::class)->hidden($this->getRecord()))
                    ->live()
                    ->helperText(fn (?string $state) => blank($state) ? null : __('content::content.fields.has_data', ['count' => app(SchemaTask::class)->count($this->getRecord(), $state)['filled']]))
                    ->required(),
            ]);
    }

    /** Меняет тип и открывает страницу заново: в форме были прежние поля. */
    protected function change(Closure $change): void
    {
        try {
            $change(app(SchemaTask::class), $this->getRecord());
        } catch (InvalidSchema $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            throw new Halt;
        }

        Notification::make()->success()->title(__('content::content.types.changed'))->send();
        $this->redirect($this->getRedirectUrl());
    }

    protected function getHeaderActions(): array
    {
        return [
            ...$this->translationActions(),
            ActionGroup::make([
                $this->convertAction(),
                $this->hiddenFieldAction('restore')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->action(fn (array $data) => $this->change(fn (SchemaTask $task, ContentType $type) => $task->restore($type, $data['field']))),
                $this->hiddenFieldAction('clear')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->action(fn (array $data) => $this->change(fn (SchemaTask $task, ContentType $type) => $task->clear($type, $data['field']))),
                Action::make('export')
                    ->label(__('content::content.export.action'))
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(fn (ContentType $record) => response()->streamDownload(
                        function () use ($record): void {
                            echo app(TypeTransfer::class)->export($record);
                        },
                        $record->key.'.json',
                        ['Content-Type' => 'application/json'],
                    )),
            ])->label(__('content::content.types.more'))->button()->color('gray')->icon(Heroicon::OutlinedEllipsisHorizontal),
            Action::make('open')
                ->label(__('content::content.types.open'))
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(fn (ContentType $record) => $record->url(), shouldOpenInNewTab: true)
                ->visible(fn (ContentType $record) => $record->has_archive),
            DeleteAction::make()
                ->before(function (DeleteAction $action, ContentType $record): void {
                    if ($problem = $record->deletionProblem()) {
                        Notification::make()->danger()->title($problem)->send();
                        $action->halt();
                    }
                }),
        ];
    }
}
