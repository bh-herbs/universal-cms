<?php

namespace Modules\Content;

use App\Cms\Modules\Module;
use App\Cms\Modules\ModuleManager;
use App\Cms\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\Content\Models\ContentType;
use Throwable;

/**
 * Типы, которые модуль приносит с собой: modules/<модуль>/content-types/*.json, те же файлы, что даёт экспорт.
 * Новая версия модуля только добавляет поля и варианты: что владелец переименовал или скрыл, так и остаётся.
 */
class ModuleTypes
{
    protected const SETTING = 'content.module_types';

    public function __construct(protected ModuleManager $modules, protected TypeTransfer $transfer, protected TypeSchema $schema, protected Settings $settings) {}

    /** Проверяет файлы модулей, только когда набор включённых модулей или их версии изменились. */
    public function sync(): void
    {
        $modules = $this->modules->enabled();
        $versions = json_encode(array_map(fn (Module $module) => $module->version(), $modules));

        if ($this->settings->get(self::SETTING) === $versions || ! Cache::add('cms.content.module-types', 1, 30)) {
            return;
        }

        try {
            foreach ($modules as $module) {
                foreach (glob($module->path.'/content-types/*.json') ?: [] as $file) {
                    try {
                        $this->install($module->name, $this->transfer->read((string) file_get_contents($file)));
                    } catch (Throwable $e) {
                        // Ошибка в файле одного модуля не должна мешать ни сайту, ни остальным типам.
                        report($e);
                    }
                }
            }

            $this->settings->set([self::SETTING => $versions]);
        } finally {
            Cache::forget('cms.content.module-types');
        }
    }

    /** @param  array<string, mixed>  $data */
    protected function install(string $module, array $data): void
    {
        $type = ContentType::query()->where('key', $data['key'])->first();

        if ($type && $type->module !== $module) {
            logger()->warning("Тип контента \"{$data['key']}\" из модуля \"{$module}\" не добавлен: на сайте уже есть свой с таким ключом.");

            return;
        }

        if ($type) {
            $fields = $this->transfer->merge($type->fields, $data['fields'], onlyAdd: true);

            if ($fields != $type->fields) {
                $type->update(['fields' => $fields]);
            }

            return;
        }

        $slug = $data['slug'];

        for ($n = 2; ContentType::query()->where('slug', $data['slug'])->exists() || $this->schema->addressTaken($data['slug']); $n++) {
            $data['slug'] = Str::limit($slug, 95, '').'-'.$n;
        }

        (new ContentType($data))->forceFill(['module' => $module])->save();
    }
}
