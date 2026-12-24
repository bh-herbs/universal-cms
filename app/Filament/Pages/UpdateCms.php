<?php

namespace App\Filament\Pages;

use App\Cms\Update\UpdateProblem;
use App\Cms\Update\Updater;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Renderless;
use UnitEnum;

/** Обновление CMS из zip-архива. */
class UpdateCms extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $slug = 'update';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.update';

    public static function getNavigationLabel(): string
    {
        return __('update.label');
    }

    public function getTitle(): string
    {
        return __('update.title');
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('cms.update');
    }

    /** Права могли отобрать, пока страница открыта. */
    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    /** @return array{received: int, chunk: int}|array{problem: string} */
    #[Renderless]
    public function startUpload(string $name, int $size, string $stamp): array
    {
        return $this->guarded(fn (Updater $updater) => ['received' => $updater->startUpload($name, $size, $stamp), 'chunk' => Updater::chunkSize()]);
    }

    /** @return array{problem?: string} */
    public function finishUpload(): array
    {
        return $this->guarded(function (Updater $updater): array {
            $updater->finishUpload();

            return [];
        });
    }

    /** @return array{percent?: int, more?: bool, problem?: string} */
    public function work(): array
    {
        return $this->guarded(function (Updater $updater): array {
            $percent = $updater->work();
            $more = $updater->hasWork();
            $more && $this->skipRender();

            return ['percent' => $percent, 'more' => $more];
        });
    }

    protected function guarded(Closure $callback): array
    {
        try {
            return $callback(app(Updater::class));
        } catch (UpdateProblem $e) {
            Notification::make()->danger()->title($e->getMessage())->persistent()->send();

            return ['problem' => $e->getMessage()];
        }
    }

    public function beginAction(): Action
    {
        return Action::make('begin')
            ->label(__('update.begin'))
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->disabled(fn () => app(Updater::class)->problems() !== [])
            ->requiresConfirmation()
            ->modalHeading(__('update.begin'))
            ->modalDescription(__('update.begin_hint'))
            ->action(function (): void {
                $this->guarded(function (Updater $updater): array {
                    $updater->begin(static::getUrl());
                    $this->redirect(url('/').'?cms-update=1');

                    return [];
                });
            });
    }

    public function forgetAction(): Action
    {
        return Action::make('forget')
            ->label(fn () => __(app(Updater::class)->hasBackup() ? 'update.delete_backup' : 'update.forget'))
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription(fn () => app(Updater::class)->hasBackup() ? __('update.delete_backup_hint') : null)
            ->action(fn () => $this->guarded(function (Updater $updater): array {
                $updater->forget();

                return [];
            }));
    }

    protected function getViewData(): array
    {
        $updater = app(Updater::class);

        return [
            'stage' => $updater->stage(),
            'state' => $updater->state(),
            'info' => $updater->state()->get('info'),
            'problems' => $updater->problems(),
            'warnings' => $updater->stage() === 'ready' ? $updater->warnings() : [],
            'hasWork' => $updater->hasWork(),
            'hasBackup' => $updater->hasBackup(),
            'log' => $updater->isFinished() ? $updater->log() : [],
        ];
    }
}
