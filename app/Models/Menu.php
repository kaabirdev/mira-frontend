<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Menu extends Model
{
    protected $fillable = ['key', 'name', 'location', 'items', 'is_active'];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function visibleItems(): array
    {
        return collect($this->items ?? [])
            ->filter(fn ($item) => ! empty($item['label']) && ($item['enabled'] ?? true))
            ->values()
            ->all();
    }
}
