<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable([
    'asset_code', 'asset_category_id', 'asset_condition_id', 'name', 'brand_spec',
    'location', 'acquisition_value', 'acquisition_date', 'condition_status', 'notes',
])]
class Asset extends Model
{
    public const STATUSES = ['baik', 'servis', 'rusak'];

    public const STATUS_LABELS = [
        'baik' => 'Baik',
        'servis' => 'Perlu Servis',
        'rusak' => 'Rusak Berat',
    ];

    protected function casts(): array
    {
        return [
            'acquisition_date' => 'date',
            'acquisition_value' => 'decimal:2',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id');
    }

    public function condition(): BelongsTo
    {
        return $this->belongsTo(AssetCondition::class, 'asset_condition_id');
    }

    public static function booted(): void
    {
        static::saving(function (Asset $asset) {
            $asset->condition_status = in_array($asset->condition_status, self::STATUSES, true)
                ? $asset->condition_status
                : 'baik';

            $matching = AssetCondition::firstOrCreate(
                ['slug' => $asset->condition_status],
                ['name' => self::STATUS_LABELS[$asset->condition_status] ?? ucfirst($asset->condition_status)]
            );
            $asset->asset_condition_id = $matching->id;
        });
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        $cutoffDate = now()->subYears(5)->toDateString();

        return $query
            ->when($filters['q'] ?? null, fn (Builder $q, $term) => $q->where(function (Builder $sub) use ($term) {
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], (string) $term);
                $like = '%'.$escaped.'%';
                $sub->where('name', 'like', $like)
                    ->orWhere('asset_code', 'like', $like)
                    ->orWhere('brand_spec', 'like', $like)
                    ->orWhere('location', 'like', $like);
            }))
            ->when($filters['category'] ?? null, fn (Builder $q, $id) => $q->where('asset_category_id', $id))
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('condition_status', $status))
            ->when($filters['location'] ?? null, function (Builder $q, $loc) {
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], (string) $loc);

                return $q->where('location', 'like', '%'.$escaped.'%');
            })
            ->when(($filters['lelang'] ?? null) === 'siap', fn (Builder $q) => $q->whereNotNull('acquisition_date')->whereDate('acquisition_date', '<=', $cutoffDate))
            ->when(($filters['lelang'] ?? null) === 'aktif', fn (Builder $q) => $q->where(function (Builder $sub) use ($cutoffDate) {
                $sub->whereNull('acquisition_date')->orWhereDate('acquisition_date', '>', $cutoffDate);
            }));
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->condition_status] ?? ucfirst((string) $this->condition_status);
    }

    public static function generateCode(AssetCategory|int|null $category = null): string
    {
        $year = now()->year;
        $catCode = 'GEN';

        if ($category instanceof AssetCategory) {
            $catCode = strtoupper($category->code);
        } elseif (is_int($category)) {
            $catCode = strtoupper(AssetCategory::find($category)?->code ?? 'GEN');
        }

        $prefix = "JR-TSK-{$catCode}-{$year}-";

        $codes = static::where('asset_code', 'like', $prefix.'%')
            ->pluck('asset_code');

        $maxSeq = 0;
        $pattern = '/^'.preg_quote($prefix, '/').'(\d+)$/';
        foreach ($codes as $code) {
            if (preg_match($pattern, (string) $code, $matches) === 1) {
                $maxSeq = max($maxSeq, (int) $matches[1]);
            }
        }

        $next = $maxSeq + 1;
        do {
            $candidate = $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('asset_code', $candidate)->exists());

        return $candidate;
    }

    public static function slugAsset(string $value): string
    {
        return Str::slug($value) ?: 'aset';
    }
}
