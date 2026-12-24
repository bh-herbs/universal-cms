<?php

namespace Modules\Forms;

use App\Cms\Content\Shortcodes;
use App\Cms\Hooks;
use App\Cms\Modules\ModuleServiceProvider;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Request;
use Modules\Forms\Http\Controllers\SubmitController;
use Modules\Forms\Http\Middleware\RetryNotifications;
use Modules\Forms\Models\Form;
use Symfony\Component\HttpKernel\Exception\HttpException;

class FormsServiceProvider extends ModuleServiceProvider
{
    public function bootModule(Hooks $hooks, Kernel $kernel): void
    {
        $hooks->addFilter('content.html', fn (string $html) => Shortcodes::replace(
            $html,
            'form',
            fn (string $slug) => (string) Form::query()->active()->where('slug', $slug)->first()?->render(),
        ));

        $hooks->addFilter('home.blocks', fn (array $blocks) => [
            ...$blocks,
            fn () => view('forms::home', ['forms' => Form::query()->active()->where('on_home', true)->orderBy('id')->get()]),
        ]);

        $hooks->addFilter('admin.settings.fields', fn (array $fields) => [
            ...$fields,
            Section::make(__('forms::forms.title'))
                ->schema([
                    TextInput::make('forms_rate_limit')
                        ->label(__('forms::forms.settings.rate_limit'))
                        ->helperText(__('forms::forms.settings.rate_limit_hint', ['default' => SubmitController::RATE_LIMIT]))
                        ->integer()
                        ->minValue(1)
                        ->maxValue(1000)
                        ->placeholder((string) SubmitController::RATE_LIMIT),
                ]),
        ]);

        $this->keepInputWhenSessionExpires();
        $this->retryNotifications($kernel);
    }

    /** Повторы неудавшихся уведомлений: через cron (schedule:run), а если его нет, во время посещений сайта. */
    protected function retryNotifications(Kernel $kernel): void
    {
        // Вызов, а не команда: для команды нужен proc_open, который на хостинге часто отключён.
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule
            ->call(fn () => app(Notifier::class)->notifyDue(limit: 100, seconds: 45))
            ->name('forms:notifications')
            ->everyMinute());

        $kernel->appendMiddlewareToGroup('web', RetryNotifications::class);
    }

    /** Страница с формой долго была открыта, и сессия истекла: возвращаем посетителя к форме вместе с тем, что он ввёл. */
    protected function keepInputWhenSessionExpires(): void
    {
        $handler = $this->app->make(ExceptionHandler::class);

        if ($handler instanceof Handler) {
            $handler->renderable(fn (HttpException $e, Request $request) => $e->getStatusCode() === 419 && $request->routeIs('forms.submit')
                ? SubmitController::back((string) $request->route('slug'))
                    ->withInput($request->except('_token', '_password'))
                    ->withErrors(['form' => __('forms::forms.errors.expired')], SubmitController::errorBag((string) $request->route('slug')))
                : null);
        }
    }
}
