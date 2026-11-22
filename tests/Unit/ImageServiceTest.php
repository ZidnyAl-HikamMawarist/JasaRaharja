<?php

namespace Tests\Unit;

use App\Services\ImageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageServiceTest extends TestCase
{
    public function test_stores_webp_main_and_thumbnail_and_deletes_both(): void
    {
        Storage::fake('public');

        $service = new ImageService;
        $file = UploadedFile::fake()->image('Kegiatan Kantor.png', 1600, 1200);

        $path = $service->store($file, 'berita');
        $thumb = $service->thumbPath($path);

        $this->assertStringStartsWith('berita/', $path);
        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists($path);
        Storage::disk('public')->assertExists($thumb);

        $this->assertStringContainsString('/thumbnails/', (string) $service->thumbUrl($path));

        $service->delete($path);
        Storage::disk('public')->assertMissing($path);
        Storage::disk('public')->assertMissing($thumb);
    }

    public function test_thumb_url_falls_back_to_main_url_when_thumbnail_missing(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('galeri/legacy.jpg', 'binary');

        $service = new ImageService;

        $this->assertSame(
            asset('storage/galeri/legacy.jpg'),
            $service->thumbUrl('galeri/legacy.jpg')
        );
    }
}
