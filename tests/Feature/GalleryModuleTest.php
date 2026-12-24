<?php

namespace Tests\Feature;

use App\Models\Media;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Gallery\Filament\Resources\Albums\Pages\CreateAlbum;
use Modules\Gallery\Filament\Resources\Albums\Pages\EditAlbum;
use Modules\Gallery\Filament\Resources\Albums\RelationManagers\PhotosRelationManager;
use Modules\Gallery\GalleryServiceProvider;
use Modules\Gallery\Metadata;
use Modules\Gallery\Models\Album;
use Modules\Gallery\Models\Photo;
use Modules\Gallery\Orientation;
use Modules\Pages\Models\Page;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class GalleryModuleTest extends TestCase
{
    use RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'search', 'gallery'];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('uploads', ['url' => 'http://localhost/uploads']);
    }

    /** Альбом с фотографиями из готовых файлов: имя => содержимое. */
    protected function album(array $files = [], array $attributes = []): Album
    {
        $album = Album::query()->create($attributes + ['title' => 'Лето', 'slug' => 'summer']);

        foreach ($files as $name => $content) {
            Storage::disk('uploads')->put('media/'.$name, $content);
            $album->addMedia([Media::query()->create(['path' => 'media/'.$name, 'name' => $name])->id]);
        }

        return $album;
    }

    /**
     * JPEG, левая половина которого красная, а правая синяя.
     * $orientation добавляет EXIF с поворотом и меткой, которая изображает координаты съёмки.
     */
    protected function jpeg(int $width = 800, int $height = 400, ?int $orientation = null, string $order = 'II'): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, imagecolorallocate($image, 255, 0, 0));
        imagefilledrectangle($image, intdiv($width, 2), 0, $width, $height, imagecolorallocate($image, 0, 0, 255));
        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = ob_get_clean();

        if ($orientation === null) {
            return $jpeg;
        }

        [$short, $long] = $order === 'II' ? ['v', 'V'] : ['n', 'N'];
        $tiff = $order.pack($short, 42).pack($long, 8).pack($short, 1).pack($short, 0x0112).pack($short, 3).pack($long, 1).pack($short, $orientation).pack($short, 0).pack($long, 0).'GPS 41.31 69.24';
        $exif = "Exif\0\0".$tiff;

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    }

    /** Файл копии, которую отдал сайт. */
    protected function preview(Photo $photo, string $size = 'small'): string
    {
        $url = $this->get("/gallery/preview/{$photo->id}/{$size}")->assertRedirectContains('/uploads/gallery-previews/')->headers->get('Location');

        return Storage::disk('uploads')->path(substr($url, strlen('http://localhost/uploads/')));
    }

    protected function color(\GdImage $image, float $x, float $y): string
    {
        $color = imagecolorsforindex($image, imagecolorat($image, (int) (imagesx($image) * $x), (int) (imagesy($image) * $y)));

        return $color['red'] > $color['blue'] ? 'red' : 'blue';
    }

    public function test_album_page_and_shortcode_show_photos_in_order(): void
    {
        $album = $this->album(['a.jpg' => $this->jpeg(), 'b.jpg' => $this->jpeg(), 'c.jpg' => $this->jpeg()]);
        [$a, $b, $c] = $album->photos()->get()->all();
        $a->update(['position' => 3, 'caption' => 'Море & <песок>']);
        $b->update(['position' => 1]);
        $c->update(['position' => 2]);
        Page::query()->create(['title' => 'Фото', 'slug' => 'photos', 'status' => 'published', 'body' => '<p>[gallery summer]</p><p>[gallery draft]</p>']);
        $this->album(attributes: ['slug' => 'draft', 'title' => 'Черновик', 'status' => 'draft']);

        foreach (['/gallery/summer', '/photos'] as $url) {
            $this->get($url)->assertOk()
                ->assertSeeInOrder(array_map(fn (Photo $photo) => "/gallery/preview/{$photo->id}/small", [$b, $c, $a]))
                ->assertSee('<figcaption>Море &amp; &lt;песок&gt;</figcaption>', false)
                ->assertSee('alt="Море &amp; &lt;песок&gt;"', false)
                ->assertSee('Фото 1 из 3')
                ->assertDontSee('[gallery');
        }

        $this->get('/gallery')->assertOk()->assertSee('Лето')->assertDontSee('Черновик');
        $this->get('/gallery/draft')->assertNotFound();
        $this->get('/sitemap.xml')->assertSee('/gallery/summer')->assertDontSee('/gallery/draft');
        $this->get('/search?q='.urlencode('лето'))->assertSee('/gallery/summer');
    }

    public function test_script_is_printed_once_for_several_albums(): void
    {
        $this->album(['a.jpg' => $this->jpeg()]);
        Page::query()->create(['title' => 'Фото', 'slug' => 'photos', 'status' => 'published', 'body' => '<p>[gallery summer]</p><p>[gallery summer]</p>']);

        $html = $this->get('/photos')->getContent();
        $this->assertSame(2, substr_count($html, 'data-gallery '));
        $this->assertSame(1, substr_count($html, '<script>'));
    }

    public function test_preview_is_smaller_and_then_served_as_a_file(): void
    {
        $photo = $this->album(['a.jpg' => $this->jpeg(2000, 1000)])->photos()->sole();

        $this->assertSame([640, 320], array_slice(getimagesize($this->preview($photo)), 0, 2));
        $this->assertSame([1600, 800], array_slice(getimagesize($this->preview($photo, 'large')), 0, 2));
        $this->assertCount(2, Storage::disk('uploads')->files('gallery-previews'), 'Временных файлов не осталось');

        $this->get('/gallery/summer')->assertSee('/uploads/gallery-previews/')->assertDontSee('/gallery/preview/');
    }

    public function test_small_photo_is_not_enlarged(): void
    {
        $photo = $this->album(['a.jpg' => $this->jpeg(100, 50)])->photos()->sole();

        $this->assertSame([100, 50], array_slice(getimagesize($this->preview($photo)), 0, 2));
    }

    /** Где красная половина после поворота: снимок 800×400, слева красный. */
    #[TestWith([1, 'II', 'left'])]
    #[TestWith([2, 'II', 'right'])]
    #[TestWith([3, 'MM', 'right'])]
    #[TestWith([4, 'II', 'left'])]
    #[TestWith([5, 'MM', 'top'])]
    #[TestWith([6, 'II', 'top'])]
    #[TestWith([7, 'II', 'bottom'])]
    #[TestWith([8, 'MM', 'bottom'])]
    public function test_exif_is_removed_and_orientation_is_applied(int $orientation, string $order, string $red): void
    {
        $jpeg = $this->jpeg(orientation: $orientation, order: $order);
        $this->assertStringContainsString('GPS 41.31', $jpeg);
        $photo = $this->album(['phone.jpg' => $jpeg])->photos()->sole();
        $portrait = $orientation >= 5;
        $this->assertSame($portrait ? [400, 800] : [800, 400], [$photo->width, $photo->height]);

        foreach (['small', 'large'] as $size) {
            $file = $this->preview($photo, $size);
            $this->assertStringNotContainsString('GPS', file_get_contents($file));
            $this->assertStringNotContainsString('Exif', file_get_contents($file));
            $this->assertSame(1, Orientation::read($file));

            $image = imagecreatefromjpeg($file);
            $this->assertSame($portrait, imagesy($image) > imagesx($image));
            [$x, $y] = ['left' => [.1, .5], 'right' => [.9, .5], 'top' => [.5, .1], 'bottom' => [.5, .9]][$red];
            $this->assertSame('red', $this->color($image, $x, $y));
            $this->assertSame('blue', $this->color($image, 1 - $x, 1 - $y));
        }
    }

    public function test_broken_exif_does_not_break_the_preview(): void
    {
        $jpeg = $this->jpeg(orientation: 6);

        foreach ([9, 20, 24, 40] as $length) {
            $cut = substr($jpeg, 0, 6)."Exif\0\0".random_bytes($length);
            $file = tempnam(sys_get_temp_dir(), 'exif');
            file_put_contents($file, $cut);
            $this->assertContains(Orientation::read($file), range(1, 8));
            unlink($file);
        }
    }

    public function test_transparent_png_stays_transparent(): void
    {
        $image = imagecreatetruecolor(900, 900);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);
        $photo = $this->album(['logo.png' => ob_get_clean()])->photos()->sole();

        $preview = imagecreatefromstring(file_get_contents($this->preview($photo)));
        $this->assertSame(127, imagecolorsforindex($preview, imagecolorat($preview, 5, 5))['alpha']);
    }

    public function test_original_is_shown_without_gd(): void
    {
        config(['gallery.without_gd' => true]);
        $photo = $this->album(['a.jpg' => $this->jpeg()])->photos()->sole();

        $this->get('/gallery/summer')->assertOk()->assertSee('src="http://localhost/uploads/media/a.jpg"', false)->assertDontSee('/gallery/preview/');
        $this->get("/gallery/preview/{$photo->id}/small")->assertRedirect('http://localhost/uploads/media/a.jpg');
        $this->actingAs($this->admin())->get('/admin/albums/'.$photo->album_id.'/edit')->assertOk();
    }

    public function test_broken_and_huge_photos_are_shown_as_they_are(): void
    {
        // Файл с правильным началом, но без картинки внутри, и фото, которое не поместится в память.
        $album = $this->album(['broken.jpg' => substr($this->jpeg(), 0, 300), 'huge.jpg' => $this->jpeg(), 'missing.jpg' => $this->jpeg()]);
        [$broken, $huge, $missing] = $album->photos()->get()->all();
        $broken->update(['width' => 800, 'height' => 400]);
        $huge->update(['width' => 30000, 'height' => 20000]);
        Storage::disk('uploads')->delete('media/missing.jpg');

        foreach ([$broken, $huge, $missing] as $photo) {
            $this->get("/gallery/preview/{$photo->id}/small")->assertRedirect($photo->media->url());
        }

        // Вторая попытка не нужна: страница сразу ссылается на оригинал.
        $this->get('/gallery/summer')->assertOk()->assertSee('src="http://localhost/uploads/media/huge.jpg"', false)->assertDontSee('/small');
        $this->assertSame([], Storage::disk('uploads')->files('gallery-previews'));
    }

    public function test_preview_address_serves_only_known_photos(): void
    {
        $photo = $this->album(['a.jpg' => $this->jpeg()], ['status' => 'draft'])->photos()->sole();

        $this->get('/gallery/preview/999/small')->assertNotFound();
        $this->get("/gallery/preview/{$photo->id}/huge")->assertNotFound();
        $this->get("/gallery/preview/{$photo->id}/small")->assertNotFound();
        $this->actingAs($this->userWithPermissions(['admin.access', 'gallery.manage']));
        $this->preview($photo);
    }

    public function test_album_is_filled_in_admin(): void
    {
        $this->actingAs($this->userWithPermissions(['admin.access', 'gallery.manage']));
        $this->get('/admin/albums')->assertOk();
        $this->get('/admin/albums/create')->assertOk();
        Livewire::test(CreateAlbum::class)->fillForm(['title' => 'Работы', 'slug' => 'works'])->call('create')->assertHasNoFormErrors();
        Livewire::test(CreateAlbum::class)->fillForm(['title' => 'Работы', 'slug' => 'preview'])->call('create')->assertHasFormErrors(['slug']);

        $album = Album::query()->sole();
        $media = Media::query()->create(['path' => tap('media/old.jpg', fn ($path) => Storage::disk('uploads')->put($path, $this->jpeg())), 'name' => 'old.jpg']);
        $document = Media::query()->create(['path' => tap('media/a.txt', fn ($path) => Storage::disk('uploads')->put($path, 'текст')), 'name' => 'a.txt']);
        $photos = Livewire::test(PhotosRelationManager::class, ['ownerRecord' => $album, 'pageClass' => EditAlbum::class]);

        $photos->callTableAction('choose', data: ['media' => [$media->id]])->assertHasNoTableActionErrors()->assertNotified('Добавлено фото: 1');
        $photos->callTableAction('upload', data: ['files' => [UploadedFile::fake()->createWithContent('new.jpg', $this->jpeg())]])->assertHasNoTableActionErrors();
        $this->assertSame(['old.jpg', 'new.jpg'], $album->photos()->with('media')->get()->pluck('media.name')->all());
        $this->assertFalse($album->photos()->where('media_id', $document->id)->exists());

        [$old, $new] = $album->photos()->get()->all();
        $photos->call('updateTableColumnState', 'caption', (string) $old->id, 'Подпись');
        $this->assertSame('Подпись', $old->refresh()->caption);
        $photos->call('reorderTable', [(string) $new->id, (string) $old->id]);
        $this->assertSame([$new->id, $old->id], $album->photos()->pluck('id')->all());

        // Фото удаляют из альбома, файл остаётся; удалили файл, исчезло и фото вместе с копиями.
        $this->preview($new);
        $this->preview($old);
        $photos->callTableAction('delete', $old);
        $this->assertModelExists($media);
        $this->assertCount(1, Storage::disk('uploads')->files('gallery-previews'));
        $new->media->delete();
        $this->assertSame(0, $album->photos()->count());
        $this->assertSame([], Storage::disk('uploads')->files('gallery-previews'));
    }

    /** Загружает файлы в новый альбом через админку. @return array<string, string> имя => содержимое сохранённого файла */
    protected function uploadInAdmin(array $files, bool $strip): array
    {
        $this->setting([GalleryServiceProvider::STRIP_SETTING => $strip]);
        $this->actingAs($this->admin());
        $album = Album::query()->create(['title' => 'Фото', 'slug' => 'photos-'.uniqid()]);

        Livewire::test(PhotosRelationManager::class, ['ownerRecord' => $album, 'pageClass' => EditAlbum::class])
            ->callTableAction('upload', data: ['files' => array_map(fn (string $name) => UploadedFile::fake()->createWithContent($name, $files[$name]), array_keys($files))])
            ->assertHasNoTableActionErrors();

        return $album->photos()->with('media')->get()->mapWithKeys(function (Photo $photo): array {
            $content = Storage::disk('uploads')->get($photo->media->path);
            $this->assertSame(strlen($content), $photo->media->size);

            return [$photo->media->name => $content];
        })->all();
    }

    /** Снимок, в который телефон записал всё, что мог. */
    protected function phonePhoto(int $orientation): string
    {
        $jpeg = $this->jpeg(orientation: $orientation);
        $segment = fn (string $marker, string $content) => "\xFF".$marker.pack('n', strlen($content) + 2).$content;
        $extra = $segment("\xE1", "http://ns.adobe.com/xap/1.0/\0<x:xmpmeta>GPS-XMP</x:xmpmeta>")
            .$segment("\xE2", "ICC_PROFILE\0\x01\x01цветовой профиль")
            .$segment("\xE2", "MPF\0GPS-MPF")
            .$segment("\xED", "Photoshop 3.0\0GPS-IPTC")
            .$segment("\xFE", 'GPS в комментарии');

        // Второй снимок со своим EXIF после конца картинки: так делают HDR и «живые фото».
        return substr($jpeg, 0, 2).$extra.substr($jpeg, 2).$this->jpeg(orientation: 3);
    }

    #[TestWith([1])]
    #[TestWith([6])]
    public function test_shooting_data_is_cut_out_of_the_original(int $orientation): void
    {
        $photo = $this->phonePhoto($orientation);
        $clean = $this->uploadInAdmin(['phone.jpg' => $photo], strip: true)['phone.jpg'];

        foreach (['GPS', 'xmpmeta', 'MPF', 'Photoshop'] as $trace) {
            $this->assertStringContainsString($trace, $photo);
            $this->assertStringNotContainsString($trace, $clean);
        }

        $this->assertStringContainsString('цветовой профиль', $clean);
        $this->assertSame($orientation !== 1, str_contains($clean, 'Exif'));
        file_put_contents($file = tempnam(sys_get_temp_dir(), 'exif'), $clean);
        $this->assertSame($orientation, Orientation::read($file));
        unlink($file);

        // Картинка та же до последнего пикселя: её не пересжимали.
        $before = imagecreatefromstring($this->jpeg());
        $after = imagecreatefromstring($clean);
        foreach ([[0, 0], [399, 10], [400, 200], [799, 399]] as [$x, $y]) {
            $this->assertSame(imagecolorat($before, $x, $y), imagecolorat($after, $x, $y));
        }

        $size = Photo::query()->sole();
        $this->assertSame($orientation === 6 ? [400, 800] : [800, 400], [$size->width, $size->height]);
    }

    public function test_originals_are_not_changed_by_default(): void
    {
        $photo = $this->phonePhoto(6);
        $this->assertSame($photo, $this->uploadInAdmin(['phone.jpg' => $photo], strip: false)['phone.jpg']);
    }

    public function test_shooting_data_is_cut_out_of_png_and_webp(): void
    {
        $image = imagecreatefromstring($this->jpeg(100, 50));
        $render = function (callable $write) use ($image): string {
            ob_start();
            $write($image);

            return ob_get_clean();
        };
        $tiff = substr(Orientation::toTiff(6), 0).'GPS 41.31';
        $chunk = fn (string $type, string $content) => pack('N', strlen($content)).$type.$content.pack('N', crc32($type.$content));
        $png = $render(imagepng(...));
        $png = substr($png, 0, 33).$chunk('eXIf', $tiff).$chunk('tEXt', "Comment\0GPS").substr($png, 33);

        $webp = substr($render(imagewebp(...)), 12);
        $riff = fn (string $type, string $content) => $type.pack('V', strlen($content)).$content.(strlen($content) % 2 ? "\0" : '');
        $body = 'WEBP'.$riff('VP8X', "\x0C\0\0\0".substr(pack('V', 99), 0, 3).substr(pack('V', 49), 0, 3)).$webp.$riff('EXIF', $tiff).$riff('XMP ', '<x>GPS</x>');
        $webp = 'RIFF'.pack('V', strlen($body)).$body;

        foreach ($this->uploadInAdmin(['a.png' => $png, 'b.webp' => $webp], strip: true) as $name => $clean) {
            $this->assertStringNotContainsString('GPS', $clean, $name);
            $this->assertStringContainsString(Orientation::toTiff(6), $clean, $name);
            $this->assertSame([100, 50], array_slice(getimagesizefromstring($clean), 0, 2), $name);
            $this->assertSame('red', $this->color(imagecreatefromstring($clean), .1, .5), $name);
        }
    }

    public function test_file_that_cannot_be_cleaned_is_kept_and_reported(): void
    {
        // Блок обещает больше данных, чем есть в файле. Начало картинки при этом читается.
        $jpeg = $this->jpeg(orientation: 6);
        $broken = substr($jpeg, 0, -2)."\xFF\xE5\xFF\xFFхвост";
        $files = ['phone <1>.jpg' => $broken, 'good.jpg' => $jpeg];

        $saved = $this->uploadInAdmin($files, strip: true);
        $this->assertSame($broken, $saved['phone <1>.jpg']);
        $this->assertStringNotContainsString('GPS', $saved['good.jpg']);
        Notification::assertNotified(Notification::make()
            ->title('Из некоторых фото не удалось убрать данные съёмки')
            ->body('phone &lt;1&gt;.jpg<br>'.e(__('gallery::gallery.photos.not_cleaned_hint')))
            ->warning()
            ->persistent());
        $this->assertSame([], array_filter(Storage::disk('uploads')->allFiles(), fn (string $file) => str_ends_with($file, '.tmp')));
    }

    public function test_cleaning_does_not_take_more_memory_than_php_has(): void
    {
        $file = Storage::disk('uploads')->path('big.jpg');
        Storage::disk('uploads')->put('big.jpg', $photo = $this->jpeg(orientation: 6));
        $limit = ini_get('memory_limit');

        try {
            ini_set('memory_limit', (string) (memory_get_usage(true) + 4 * 1024 * 1024));
            $this->assertFalse(Metadata::strip($file));
        } finally {
            ini_set('memory_limit', $limit);
        }

        $this->assertSame($photo, file_get_contents($file));
        $this->assertTrue(Metadata::strip($file));
    }

    public function test_access_needs_the_module_permission(): void
    {
        $album = $this->album();
        $this->actingAs($this->userWithPermissions(['admin.access', 'media.manage']));

        $this->get('/admin/albums')->assertForbidden();
        $this->get("/admin/albums/{$album->id}/edit")->assertForbidden();
    }
}
