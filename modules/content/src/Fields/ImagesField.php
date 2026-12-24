<?php

namespace Modules\Content\Fields;

use App\Cms\UploadLimit;
use App\Models\Media;
use Filament\Actions\Action;
use Filament\Forms\Components\Field as FormField;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Modules\Content\Field;
use Modules\Content\MediaPool;

/** Галерея: несколько картинок из медиатеки. В записи хранятся их id, шаблон получает файлы с методом url(). */
class ImagesField extends FieldType
{
    protected const MAX = 60;

    protected const FOUND = 20;

    public function key(): string
    {
        return 'images';
    }

    public function label(): string
    {
        return __('content::content.kinds.images');
    }

    public function component(string $name, Field $field): FormField
    {
        return $this->picker($name, multiple: true);
    }

    public function clean(mixed $value, Field $field, mixed $old = null): mixed
    {
        return array_slice(self::ids($value), 0, self::MAX) ?: null;
    }

    public function mediaIds(mixed $stored, Field $field): array
    {
        return self::ids($stored);
    }

    /** @return Collection<int, Media> */
    public function value(mixed $stored, Field $field): mixed
    {
        return app(MediaPool::class)->images(self::ids($stored));
    }

    public function render(mixed $value, Field $field): string
    {
        $images = collect($value instanceof Media ? [$value] : $value)->map(fn (Media $media) => $this->image($media))->implode('');

        return $images === '' ? '' : '<div class="entry-images">'.$images.'</div>';
    }

    protected function image(Media $media): string
    {
        return '<img src="'.e($media->url()).'" alt="'.e((string) $media->alt).'" loading="lazy">';
    }

    /** @return array<int, int> */
    public static function ids(mixed $value): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($id) => is_numeric($id) ? (int) $id : 0,
            is_array($value) ? $value : [$value],
        ), fn (int $id) => $id > 0)));
    }

    /** Выбор из медиатеки с кнопкой загрузки новых картинок. */
    protected function picker(string $name, bool $multiple): Select
    {
        $images = fn () => Media::query()->where('mime_type', 'like', 'image/%');
        $labels = fn (Collection $media): array => $media->mapWithKeys(fn (Media $item) => [$item->id => $this->optionLabel($item)])->all();

        return Select::make($name)
            ->multiple($multiple)
            ->reorderable($multiple)
            ->maxItems($multiple ? self::MAX : null)
            ->allowHtml()
            ->searchable()
            ->options(fn () => $labels($images()->latest('id')->limit(self::FOUND)->get()))
            ->getSearchResultsUsing(fn (string $search) => $labels($images()->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')->latest('id')->limit(self::FOUND)->get()))
            ->getOptionLabelUsing(fn ($value) => $labels($images()->findMany(self::ids($value)))[$value] ?? null)
            ->getOptionLabelsUsing(fn (array $values) => $labels($images()->findMany(self::ids($values))))
            ->hintAction(Action::make('upload')
                ->label(__('content::content.upload.action'))
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->modalSubmitActionLabel(__('content::content.upload.action'))
                ->schema([
                    FileUpload::make('files')
                        ->label(__('content::content.upload.files'))
                        ->multiple($multiple)
                        ->maxFiles($multiple ? 20 : 1)
                        ->maxParallelUploads(2)
                        ->disk('uploads')
                        ->directory(fn () => 'media/'.date('Y/m'))
                        ->visibility('public')
                        ->storeFileNamesIn('names')
                        ->acceptedFileTypes(Media::IMAGE_TYPES)
                        ->helperText(UploadLimit::hint())
                        ->required(),
                ])
                ->action(function (array $data, Select $component) use ($multiple): void {
                    $ids = [];

                    foreach ((array) $data['files'] as $path) {
                        $ids[] = Media::query()->create([
                            'path' => $path,
                            'name' => is_array($data['names'] ?? null) ? $data['names'][$path] ?? basename($path) : $data['names'] ?? basename($path),
                            'user_id' => auth()->id(),
                        ])->id;
                    }

                    $component->state($multiple ? [...self::ids($component->getState()), ...$ids] : $ids[0] ?? null);
                    $component->callAfterStateUpdated();
                }));
    }

    protected function optionLabel(Media $media): string
    {
        return '<span style="display:flex;align-items:center;gap:8px"><img src="'.e($media->url()).'" alt="" loading="lazy" style="width:40px;height:40px;object-fit:cover;border-radius:4px"><span>'.e($media->name).'</span></span>';
    }

    public function convertsFrom(): array
    {
        return ['image'];
    }

    public function convertFrom(mixed $stored, Field $from, Field $to): mixed
    {
        return $this->clean($stored, $to);
    }

    public function canList(): bool
    {
        return false;
    }

    public function describe(mixed $stored, Field $field): string
    {
        $names = Media::query()->whereKey(self::ids($stored))->pluck('name', 'id');

        return implode("\n", array_map(fn (int $id) => $names[$id] ?? '#'.$id, self::ids($stored)));
    }

    public function forApi(mixed $stored, Field $field): mixed
    {
        return app(MediaPool::class)->images(self::ids($stored))->map(self::imageForApi(...))->all();
    }

    /** @return array<string, mixed> */
    protected static function imageForApi(Media $media): array
    {
        return ['url' => url($media->url()), 'alt' => (string) $media->alt];
    }
}
