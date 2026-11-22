<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['name', 'slug', 'sort_order'])]
class GalleryCategory extends Model
{
    public function photos(): HasMany
    {
        return $this->hasMany(GalleryPhoto::class, 'gallery_category_id');
    }

    public static function booted(): void
    {
        static::saving(function (GalleryCategory $category) {
            if (blank($category->slug) || ($category->isDirty('name') && ! $category->isDirty('slug'))) {
                $category->slug = static::uniqueSlug($category->name, $category->id);
            } else {
                $category->slug = static::uniqueSlug($category->slug, $category->id);
            }
        });
    }

    public static function uniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'kategori';
        $slug = $base;
        $i = 2;

        while (static::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn (Builder $q) => $q->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
