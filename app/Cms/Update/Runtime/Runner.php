<?php

namespace App\Cms\Update\Runtime;

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Http\Request;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Обновление CMS при закрытом сайте. Подключается из storage/framework/maintenance.php раньше Laravel и отвечает на
 * все запросы: администратору, который начал обновление, показывает ход работы, остальным страницу "сайт обновляется".
 *
 * Работа разбита на шаги, а шаги на порции в несколько секунд: браузер администратора просит следующую порцию.
 * Место, на котором остановились, лежит в state.json, поэтому после обрыва работа продолжается.
 */
final class Runner
{
    public const STEPS = [
        'update' => ['wait', 'database', 'files', 'migrate', 'finish', 'check', 'complete'],
        'undo' => ['undoFiles', 'undoDatabase', 'undoComplete'],
    ];

    /** Если столько секунд не выполнен ни один шаг, следующий посетитель запускает возврат к прежней версии. */
    public const TIMEOUT = 900;

    /** Возврат, который бросили на середине, посетители продолжают раньше. */
    private const UNDO_TIMEOUT = 60;

    /** Столько секунд ждём, пока закончатся запросы, начатые до закрытия сайта. */
    private const WAIT = 8;

    private const PORTION = 5.0;

    private const TRIES = 3;

    /** Эти шаги после обрыва не повторяем: неизвестно, что успела сделать миграция. */
    private const ONCE = ['migrate', 'finish'];

    private State $state;

    private float $started;

    private bool $working = false;

    public function __construct(private string $base, string $directory)
    {
        $this->state = new State($directory);
        $this->started = microtime(true);
    }

    /** Отвечает на запрос и заканчивает работу скрипта. Возвращается, только если обновление уже закончено. */
    public function handle(): void
    {
        if (! in_array($this->state->get('stage'), ['update', 'undo', 'stuck'], true)) {
            $this->open();

            return;
        }

        $mine = is_string($_COOKIE['cms_update'] ?? null) && hash_equals((string) $this->state->get('key'), hash('sha256', $_COOKIE['cms_update']));
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        header('X-Cms-Update: 1');

        if ($mine && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_SERVER['HTTP_X_CMS_UPDATE'])) {
            $_SERVER['HTTP_X_CMS_UPDATE'] === 'cancel' && $this->state->locked(fn () => $this->state->get('stage') === 'update' && $this->undo($this->text('cancelled')));
            $_SERVER['HTTP_X_CMS_UPDATE'] === 'retry' && $this->state->locked(fn () => $this->state->get('stage') === 'stuck' && $this->undo((string) $this->state->get('reason')));
            $this->step();
            header('Content-Type: application/json');
            exit(json_encode($this->progress(), JSON_UNESCAPED_UNICODE));
        }

        if ($mine) {
            header('Content-Type: text/html; charset=UTF-8');
            exit($this->page());
        }

        // Запустить сайт в этом же запросе нельзя: часть Laravel уже загружена. Страница откроется сама через пару секунд.
        $refresh = $this->resumeAbandoned() ? 2 : 30;

        http_response_code(503);
        header('Retry-After: '.($refresh * 2));
        header('Content-Type: text/html; charset=UTF-8');
        exit($this->shell($this->text('closed'), '<p>'.$this->escape($this->text('closed_text')).'</p>', '<meta http-equiv="refresh" content="'.$refresh.'">'));
    }

    /**
     * Администратор закрыл страницу и не вернулся: сайт не должен остаться закрытым.
     *
     * @return bool в этом запросе что-то сделано
     */
    public function resumeAbandoned(): bool
    {
        $this->state->locked(function (): void {
            if ($this->state->get('stage') === 'update' && $this->idle() > self::TIMEOUT) {
                $this->undo($this->text('timeout'));
                $this->state->save(['abandoned' => true]);
            }
        });

        if ($this->state->get('stage') !== 'undo' || (! $this->state->get('abandoned') && $this->idle() <= self::UNDO_TIMEOUT)) {
            return false;
        }

        // Возвращать прежнюю версию больше некому, поэтому делаем сразу всё, на что хватит времени.
        $this->state->save(['abandoned' => true]);

        do {
            $this->step();
        } while ($this->state->get('stage') === 'undo' && ! $this->enough());

        return true;
    }

    /** Сколько секунд прошло с последнего выполненного шага. */
    private function idle(): int
    {
        return time() - (int) $this->state->get('heartbeat');
    }

    /** Выполняет следующую порцию работы. Если её уже делает другой запрос, ничего не делает. */
    public function step(): void
    {
        // Хостинг может запретить эти функции.
        function_exists('ignore_user_abort') && ignore_user_abort(true);
        function_exists('set_time_limit') && @set_time_limit(120);

        $this->state->locked(function (): void {
            $steps = self::STEPS[$this->state->get('stage')] ?? null;

            if (! $steps) {
                return;
            }

            $step = $steps[(int) $this->state->get('position')] ?? end($steps);
            $running = $this->state->get('running');
            $tries = $running ? (int) $running['tries'] + 1 : 0;

            // Прошлая порция не закончилась: её оборвал лимит времени, памяти или сам сервер.
            if ($running && ($tries >= self::TRIES || in_array($step, self::ONCE, true))) {
                $this->failed($step, $running['error'] ?? $this->text('interrupted'));

                return;
            }

            if ($running) {
                $this->state->save(['cursor' => DatabaseCopy::rewind((array) $this->state->get('cursor', []))]);
            }

            $this->state->save(['running' => ['step' => $step, 'tries' => $tries]]);
            $this->watchFatal();

            try {
                $cursor = (array) $this->state->get('cursor', []);
                $finished = $this->{$step}($cursor);
                $this->state->save(['running' => null, 'heartbeat' => time()] + ($finished
                    ? ['position' => (int) $this->state->get('position') + 1, 'cursor' => []]
                    : ['cursor' => $cursor]));
                $finished && $this->state->log("{$step}: done");
            } catch (Throwable $e) {
                $this->failed($step, $e->getMessage());
            } finally {
                $this->working = false;
            }
        });
    }

    /** Фатальную ошибку PHP не поймать: записываем её текст, а решение примет следующая порция. */
    private function watchFatal(): void
    {
        $this->working = true;

        register_shutdown_function(function (): void {
            $error = error_get_last();

            if ($this->working && $error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                $this->state->log('fatal: '.$error['message']);
                $this->state->save(['running' => ['error' => strtok($error['message'], "\n")] + (array) $this->state->get('running')]);
            }
        });
    }

    private function failed(string $step, string $reason): void
    {
        $this->state->log("{$step} failed: {$reason}");

        if ($this->state->get('stage') === 'update') {
            $this->undo($this->text('step_failed', ['step' => $this->text('steps.'.$step), 'reason' => $reason]));

            return;
        }

        // Возврат пробуем несколько раз, потом нужен человек.
        $tries = (int) ($this->state->get('running')['tries'] ?? 0);
        $this->state->save($tries + 1 >= self::TRIES
            ? ['stage' => 'stuck', 'problem' => $reason, 'running' => null, 'heartbeat' => time()]
            : ['running' => ['step' => $step, 'tries' => $tries, 'error' => $reason], 'heartbeat' => time()]);
    }

    private function undo(string $reason): void
    {
        $this->state->log('going back: '.$reason);
        $this->state->save(['stage' => 'undo', 'position' => 0, 'cursor' => [], 'running' => null, 'reason' => $reason, 'heartbeat' => time()]);
    }

    private function enough(): bool
    {
        return microtime(true) - $this->started > self::PORTION;
    }

    // Шаги обновления. Каждый возвращает true, когда закончен.

    /** @param  array<string, mixed>  $cursor */
    private function wait(array &$cursor): bool
    {
        $left = (int) $this->state->get('closed_at') + self::WAIT - time();
        $left > 0 && sleep(min(3, $left));

        return $left <= 3;
    }

    /** @param  array<string, mixed>  $cursor */
    private function database(array &$cursor): bool
    {
        return $this->databaseCopy()->backup($cursor, $this->enough(...));
    }

    /** @param  array<string, mixed>  $cursor */
    private function files(array &$cursor): bool
    {
        $items = (array) $this->state->get('items');

        for ($i = (int) ($cursor['item'] ?? 0); $i < count($items); $i++) {
            $this->replacement()->replace($items[$i]);
            $cursor['item'] = $i + 1;

            if ($this->enough()) {
                return false;
            }
        }

        $this->dropCaches();

        return true;
    }

    /** @param  array<string, mixed>  $cursor */
    private function migrate(array &$cursor): bool
    {
        $migrator = $this->laravel()->make('migrator');
        $files = $migrator->getMigrationFiles([...$migrator->paths(), $this->base.'/database/migrations']);
        ksort($files);

        foreach (array_diff_key($files, array_flip($migrator->getRepository()->getRan())) as $name => $file) {
            $this->state->save(['migrated' => true]);
            $this->state->log("migration {$name}");
            $migrator->requireFiles([$file]);
            $migrator->runPending([$file]);

            if ($this->enough()) {
                return false;
            }
        }

        return true;
    }

    /** @param  array<string, mixed>  $cursor */
    private function finish(array &$cursor): bool
    {
        // Что делать после обновления, знает новая версия.
        $app = $this->laravel();

        if (class_exists($class = 'App\Cms\Update\AfterUpdate')) {
            $app->make($class)->handle((string) $this->state->get('from'), (string) $this->state->get('to'));
        }

        return true;
    }

    /** @param  array<string, mixed>  $cursor */
    private function check(array &$cursor): bool
    {
        $app = $this->laravel();
        $known = (array) $this->state->get('failures');

        if ($broken = array_diff_key($app->make('App\Cms\Modules\ModuleManager')->failures(), array_flip($known))) {
            throw new RuntimeException(implode('; ', array_map(fn (string $name, string $reason) => "{$name}: {$reason}", array_keys($broken), $broken)));
        }

        // Файл "down" закрывает сайт для schedule:run, а проверочный запрос должен пройти.
        $app->instance(MaintenanceMode::class, new class implements MaintenanceMode
        {
            public function activate(array $payload): void {}

            public function deactivate(): void {}

            public function active(): bool
            {
                return false;
            }

            public function data(): array
            {
                return [];
            }
        });

        $paths = ['/', '/admin/login'];
        $path = $paths[(int) ($cursor['page'] ?? 0)];
        $url = (string) $this->state->get('url');
        // Как сделал бы Apache: иначе сайт в подпапке не узнает свою папку.
        $script = parse_url($url, PHP_URL_PATH).'/index.php';
        $response = $app->make(HttpKernel::class)->handle(Request::create($url.$path, server: ['SCRIPT_NAME' => $script, 'PHP_SELF' => $script, 'SCRIPT_FILENAME' => $this->base.'/public/index.php']));

        if ($response->getStatusCode() >= 500) {
            $e = $response->exception ?? null;

            throw new RuntimeException("{$path}: ".($e ? $e->getMessage() : 'HTTP '.$response->getStatusCode()));
        }

        $cursor['page'] = (int) ($cursor['page'] ?? 0) + 1;

        return $cursor['page'] >= count($paths);
    }

    /** @param  array<string, mixed>  $cursor */
    private function complete(array &$cursor): bool
    {
        $this->state->save(['stage' => 'done', 'finished_at' => time(), 'running' => null]);
        $this->open();

        return true;
    }

    // Возврат к прежней версии.

    /** @param  array<string, mixed>  $cursor */
    private function undoFiles(array &$cursor): bool
    {
        $items = (array) $this->state->get('items');

        for ($i = (int) ($cursor['item'] ?? count($items)); $i > 0; $i--) {
            $this->replacement()->restore($items[$i - 1]);
            $cursor['item'] = $i - 1;

            if ($this->enough()) {
                return false;
            }
        }

        $this->dropCaches();

        return true;
    }

    /** @param  array<string, mixed>  $cursor */
    private function undoDatabase(array &$cursor): bool
    {
        // До миграций базу никто не менял.
        return ! $this->state->get('migrated') || $this->databaseCopy()->restore($cursor, $this->enough(...));
    }

    /** @param  array<string, mixed>  $cursor */
    private function undoComplete(array &$cursor): bool
    {
        $this->dropCaches();
        $this->state->save(['stage' => 'undone', 'finished_at' => time(), 'running' => null]);
        $this->open();

        return true;
    }

    /** Открывает сайт. */
    private function open(): void
    {
        @unlink($this->base.'/storage/framework/maintenance.php');
        $this->state->get('was_down') || @unlink($this->base.'/storage/framework/down');
        function_exists('opcache_reset') && @opcache_reset();
        clearstatcache(true);
    }

    private function replacement(): Files
    {
        return new Files($this->base, $this->state->path('new'), $this->state->path('old'));
    }

    /** Кэш, собранный другой версией. Папки отодвигаем, а удалит их страница обновления. */
    private function dropCaches(): void
    {
        foreach (glob($this->base.'/bootstrap/cache/*.php') ?: [] as $file) {
            @unlink($file);
        }

        foreach (['cache/data', 'views', 'page-cache'] as $name) {
            $path = $this->base.'/storage/framework/'.$name;

            if (is_dir($path)) {
                Files::directory($this->state->path('trash'));
                @rename($path, $this->state->path('trash/'.str_replace('/', '-', $name).'-'.bin2hex(random_bytes(6))));
                @mkdir($path, 0755, true);
                @file_put_contents($path.'/.gitignore', "*\n!.gitignore\n");
            }
        }

        function_exists('opcache_reset') && @opcache_reset();
        clearstatcache(true);
    }

    private ?Application $app = null;

    private function laravel(): Application
    {
        if (! $this->app) {
            require_once $this->base.'/vendor/autoload.php';
            $this->app = require $this->base.'/bootstrap/app.php';
            $this->app->make(ConsoleKernel::class)->bootstrap();
        }

        return $this->app;
    }

    /** Подключение к базе по настройкам сайта. Модули и остальной код CMS при этом не загружаются. */
    private function databaseCopy(): DatabaseCopy
    {
        require_once $this->base.'/vendor/autoload.php';
        $app = require $this->base.'/bootstrap/app.php';
        $app->bootstrapWith([LoadEnvironmentVariables::class, LoadConfiguration::class]);
        $config = $app['config']->get('database.connections.'.$app['config']->get('database.default'));
        $connection = (new ConnectionFactory($app))->make($config, 'cms-update');
        /** @var PDO $pdo */
        $pdo = $connection->getPdo();
        $tables = (array) $this->state->get('tables');

        return new DatabaseCopy($pdo, $connection->getDriverName() === 'sqlite', (string) ($config['database'] ?? ''), $this->state->path('database'), $tables['own'] ?? [], $tables['new'] ?? []);
    }

    // Страницы.

    /** @param  array<string, string>  $values */
    private function text(string $key, array $values = []): string
    {
        $text = (string) ($this->state->get('texts')[$key] ?? $key);

        foreach ($values as $name => $value) {
            $text = str_replace(':'.$name, $value, $text);
        }

        return $text;
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE);
    }

    /** @return array<string, mixed> */
    private function progress(): array
    {
        $this->state->load();
        $stage = (string) $this->state->get('stage');
        $steps = self::STEPS[$stage] ?? [];
        $position = min((int) $this->state->get('position'), max(0, count($steps) - 1));

        return [
            'stage' => $stage,
            'step' => $steps ? $this->text('steps.'.$steps[$position]) : '',
            'percent' => $steps ? (int) round($position / count($steps) * 100) : 100,
            'title' => $this->text($stage === 'update' ? 'updating' : ($stage === 'stuck' ? 'stuck' : 'going_back')),
            'reason' => in_array($stage, ['undo', 'stuck'], true) ? (string) $this->state->get('reason') : '',
            'problem' => $stage === 'stuck' ? (string) $this->state->get('problem') : '',
            'back' => in_array($stage, ['done', 'undone'], true) ? $this->state->get('back') : null,
        ];
    }

    private function page(): string
    {
        $progress = $this->progress();
        $json = json_encode($progress, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
        $confirm = json_encode($this->text('cancel_confirm'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
        $back = json_encode((string) $this->state->get('back'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $body = '<progress id="bar" max="100" value="'.$progress['percent'].'"></progress><p id="step" role="status"></p><p id="reason"></p>'
            .'<p class="muted" id="hint">'.$this->escape($this->text('keep_open')).'</p>'
            .'<div id="stuck" hidden><p>'.$this->escape($this->text('stuck_text')).'</p><pre>'.$this->escape($this->state->directory).'</pre><button id="retry" type="button">'.$this->escape($this->text('retry')).'</button></div>'
            .'<button id="cancel" type="button">'.$this->escape($this->text('cancel')).'</button>';

        return $this->shell($progress['title'], $body, '', <<<JS
            const show = (state) => {
                document.querySelector('h1').textContent = document.title = state.title;
                bar.value = state.percent; bar.hidden = state.stage === 'stuck';
                step.textContent = state.step;
                reason.textContent = [state.reason, state.problem].filter(Boolean).join(' ');
                cancel.hidden = state.stage !== 'update';
                hint.hidden = stuck.hidden === false; stuck.hidden = state.stage !== 'stuck';
            };
            const [bar, step, reason, cancel, hint, stuck, retry] = ['bar', 'step', 'reason', 'cancel', 'hint', 'stuck', 'retry'].map((id) => document.getElementById(id));
            let order = 'step';
            const work = async () => {
                const now = order; order = 'step';
                try {
                    const answer = await fetch(location.href, {method: 'POST', headers: {'X-Cms-Update': now}});
                    // Сайт уже открыт, и отвечает он сам.
                    if (! answer.headers.has('X-Cms-Update') && answer.status < 500) { location.replace({$back}); return; }
                    const state = await answer.json();
                    if (state.back) { location.replace(state.back); return; }
                    failures = 0;
                    show(state);
                    if (state.stage === 'stuck') return;
                    setTimeout(work, 150);
                } catch (e) {
                    // Обрыв или ошибка сервера: следующая порция разберётся, что с этим делать.
                    if (++failures > 60) { location.reload(); return; }
                    setTimeout(work, 2000);
                }
            };
            let failures = 0;
            cancel.onclick = () => { if (confirm({$confirm})) { order = 'cancel'; cancel.hidden = true; } };
            retry.onclick = () => { order = 'retry'; stuck.hidden = true; work(); };
            show({$json});
            work();
            JS);
    }

    private function shell(string $title, string $body, string $head = '', string $script = ''): string
    {
        $lang = $this->escape((string) $this->state->get('lang', 'en'));
        $site = $this->escape((string) $this->state->get('site'));
        $title = $this->escape($title);
        $script = $script === '' ? '' : "<script>{$script}</script>";

        return <<<HTML
            <!DOCTYPE html>
            <html lang="{$lang}">
            <head>
                <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">{$head}
                <title>{$title}</title>
                <style>
                    :root { color-scheme: light dark; }
                    body { margin: 0; min-height: 100vh; display: grid; align-content: center; justify-items: center; font: 17px/1.55 system-ui, sans-serif; background: light-dark(#f6f5f1, #17191c); color: light-dark(#1f2328, #e9e7e1); }
                    main { box-sizing: border-box; width: min(560px, 100%); padding: 32px 20px; }
                    h1 { margin: 0 0 16px; font: 600 30px/1.2 Georgia, serif; overflow-wrap: anywhere; }
                    p { margin: 0 0 14px; overflow-wrap: anywhere; } .site, .muted { opacity: .7; font-size: 15px; }
                    progress { width: 100%; height: 10px; margin: 6px 0 14px; accent-color: #1f6f5c; }
                    button { padding: 10px 16px; font: inherit; color: inherit; background: none; border: 1px solid currentColor; border-radius: 6px; cursor: pointer; }
                    pre { overflow: auto; padding: 12px; background: light-dark(#e9e6dd, #24272b); }
                    [hidden] { display: none !important; }
                </style>
            </head>
            <body><main><p class="site">{$site}</p><h1>{$title}</h1>{$body}</main>{$script}</body>
            </html>
            HTML;
    }
}
