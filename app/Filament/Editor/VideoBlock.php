<?php

namespace App\Filament\Editor;

use App\Cms\Content\Video;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;

/** Кнопка «Видео» в редакторе. В базе видео хранится обычным тегом iframe. */
class VideoBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'video';
    }

    public static function getLabel(): string
    {
        return __('admin.video.label');
    }

    public static function getIcon(): BackedEnum
    {
        return Heroicon::OutlinedFilm;
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action->schema([
            TextInput::make('url')
                ->label(__('admin.video.url'))
                ->helperText(__('admin.video.hint'))
                ->placeholder('https://www.youtube.com/watch?v=...')
                ->required()
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (Video::embedUrl((string) $value) === null) {
                        $fail(__('admin.video.forbidden'));
                    }
                })
                ->dehydrateStateUsing(fn (?string $state): ?string => Video::embedUrl((string) $state)),
        ]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return e($config['url'] ?? '');
    }

    public static function toHtml(array $config, array $data): string
    {
        return Video::iframe((string) ($config['url'] ?? ''), (string) ($config['title'] ?? ''));
    }
}
