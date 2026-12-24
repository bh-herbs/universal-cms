<?php

namespace Modules\Content;

use App\Models\Media;
use Illuminate\Support\Collection;

/**
 * Файлы медиатеки, которые уже понадобились на этой странице. Список записей загружает картинки одним запросом.
 */
class MediaPool
{
    /** @var array<int, Media|null> */
    protected array $media = [];

    /** @param  array<int, int>  $ids */
    public function load(array $ids): void
    {
        $missing = array_values(array_unique(array_filter($ids, fn (int $id) => ! array_key_exists($id, $this->media))));

        if ($missing) {
            $this->media += Media::query()->findMany($missing)->keyBy('id')->all() + array_fill_keys($missing, null);
        }
    }

    /**
     * Картинки по списку id. Удалённые файлы и не картинки пропускаются.
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, Media>
     */
    public function images(array $ids): Collection
    {
        $this->load($ids);

        return collect($ids)->map(fn (int $id) => $this->media[$id])->filter(fn (?Media $media) => $media?->isImage())->values();
    }
}
