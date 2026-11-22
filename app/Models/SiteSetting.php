<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['group', 'key', 'value'])]
class SiteSetting extends Model
{
    public static function seed(array $rows): void
    {
        foreach ($rows as $row) {
            static::updateOrCreate(
                ['key' => $row['key']],
                ['group' => $row['group'], 'value' => $row['value']],
            );
        }
    }
}
