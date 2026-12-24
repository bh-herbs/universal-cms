<?php

namespace Modules\Content;

use App\Cms\Api\ApiResource;
use Modules\Content\Models\Entry;

/** Записи своих типов в REST API: раздел "entries/{ключ типа}" у каждого типа, которому это разрешили. */
class EntryApi
{
    /** @return array<string, ApiResource> */
    public static function resources(): array
    {
        $resources = [];

        foreach (app(Types::class)->all() as $type) {
            if ($type->in_api) {
                $resources['entries/'.$type->key] = new ApiResource(
                    fn () => Entry::query()->ofType($type->key)->published()->latest('published_at')->orderByDesc('id'),
                    self::item(...),
                );
            }
        }

        return $resources;
    }

    /** @return array<string, mixed> */
    protected static function item(Entry $entry, bool $full): array
    {
        $fields = array_map(
            fn (Field $field) => $field->kind()->forApi($entry->data[$field->key] ?? null, $field),
            array_filter($entry->contentType()?->activeFields() ?? [], fn (Field $field) => $full || $field->list),
        );

        return [
            'id' => $entry->id, 'title' => $entry->title, 'slug' => $entry->slug, 'url' => $entry->url(),
            'published_at' => $entry->published_at->toIso8601String(), 'updated_at' => $entry->updated_at?->toIso8601String(),
            'fields' => (object) $fields,
        ] + ($full ? ['meta_title' => $entry->meta_title, 'meta_description' => $entry->meta_description] : []);
    }
}
