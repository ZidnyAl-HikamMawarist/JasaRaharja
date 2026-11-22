<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

class ImageService
{
    public const MAX_WIDTH = 1280;

    public const MAX_HEIGHT = 1280;

    /**
     * Menyimpan gambar yang sudah dikompresi ke WebP + thumbnail.
     *
     * @return string path relatif terhadap disk publik
     */
    public function store(UploadedFile $file, string $folder): string
    {
        $cleanFolder = trim($folder, '/');
        $slug = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'gambar';
        $name = $cleanFolder.'/'.now()->format('Y/m').'/'.$slug.'-'.Str::random(6).'.webp';

        $manager = ImageManager::usingDriver(GdDriver::class);
        $image = $manager->decodePath($file->getRealPath());

        $main = $image->scaleDown(self::MAX_WIDTH, self::MAX_HEIGHT)
            ->encodeUsingFormat(Format::WEBP, quality: 82);
        Storage::disk('public')->put($name, (string) $main);

        $thumb = $image->scaleDown(480, 480)
            ->encodeUsingFormat(Format::WEBP, quality: 78);
        Storage::disk('public')->put($this->thumbPath($name), (string) $thumb);

        return $name;
    }

    /**
     * Path thumbnail diturunkan dari path utama agar mudah dihapus.
     */
    public function thumbPath(string $mainPath): string
    {
        return preg_replace('#^(.+)/([^/]+)$#', '$1/thumbnails/$2', $mainPath) ?: $mainPath;
    }

    public function url(?string $path): ?string
    {
        return filled($path) ? asset('storage/'.$path) : null;
    }

    public function thumbUrl(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        $thumb = $this->thumbPath($path);

        return Storage::disk('public')->exists($thumb)
            ? asset('storage/'.$thumb)
            : $this->url($path);
    }

    public function delete(?string $path): void
    {
        if (blank($path)) {
            return;
        }

        Storage::disk('public')->delete([$path, $this->thumbPath($path)]);
    }
}
