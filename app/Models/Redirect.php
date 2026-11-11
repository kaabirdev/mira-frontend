<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Redirect extends Model
{
    protected $fillable = ['from_path', 'to_path', 'status_code', 'hits', 'last_hit_at', 'is_active', 'note'];

    protected function casts(): array
    {
        return [
            'status_code' => 'integer',
            'hits' => 'integer',
            'last_hit_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public static function findFor(string $path): ?self
    {
        return static::query()
            ->where('is_active', true)
            ->where('from_path', trim($path, '/'))
            ->first();
    }
}
