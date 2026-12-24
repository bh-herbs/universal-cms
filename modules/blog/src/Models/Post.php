<?php

namespace Modules\Blog\Models;

use App\Cms\Content\CleanHtml;
use App\Cms\Content\HasRevisions;
use App\Cms\Content\Translatable;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class Post extends Model
{
    use HasRevisions, Translatable {
        revisionText as protected fieldText;
    }

    protected $table = 'blog_posts';

    protected $fillable = [
        'title', 'slug', 'excerpt', 'body', 'cover', 'category_id', 'user_id',
        'status', 'published_at', 'meta_title', 'meta_description',
    ];

    /** @return array<string, string> статус => название */
    public static function statuses(): array
    {
        return [
            'draft' => __('blog::blog.statuses.draft'),
            'published' => __('blog::blog.statuses.published'),
        ];
    }

    public function translatable(): array
    {
        return ['title', 'slug', 'excerpt', 'body', 'meta_title', 'meta_description'];
    }

    public function revisable(): array
    {
        return array_map(fn (string $key) => __('blog::blog.posts.'.$key), [
            'title' => 'title', 'slug' => 'slug', 'excerpt' => 'excerpt', 'body' => 'body', 'status' => 'status', 'published_at' => 'published_at',
            'category_id' => 'category', 'cover' => 'cover', 'meta_title' => 'meta_title', 'meta_description' => 'meta_description',
        ]);
    }

    protected function revisionText(string $key, mixed $value): string
    {
        return match (true) {
            $key === 'category_id' => (string) Category::query()->whereKey($value)->value('name'),
            $key === 'published_at' && $value !== null => cms_date(Carbon::parse($value), __('admin.formats.datetime')),
            default => $this->fieldText($key, $value),
        };
    }

    protected function casts(): array
    {
        return [
            'body' => CleanHtml::class,
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Post $post) {
            if ($post->status === 'published' && ! $post->published_at) {
                $post->published_at = now();
            }
        });
    }

    /** Опубликованные записи, дата публикации которых уже наступила. */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published')->where('published_at', '<=', now())->inLanguage();
    }

    public function revisionPermission(): string
    {
        return 'blog.manage';
    }

    public function previewResponse(): Response
    {
        return response()->view('blog::show', ['post' => $this]);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->afterQuery(Category::localizeAll(...));
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function url(): string
    {
        return route('blog.show', $this->slug);
    }

    public function coverUrl(): ?string
    {
        return $this->cover ? Storage::disk('uploads')->url($this->cover) : null;
    }
}
