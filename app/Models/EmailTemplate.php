<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class EmailTemplate extends Model
{
    protected $fillable = [
        'key', 'name', 'category', 'locale', 'description', 'subject', 'body',
        'variables', 'is_enabled', 'is_system', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'variables' => 'array',
            'is_enabled' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('is_enabled', true);
    }

    public function variablesList(): array
    {
        return array_values(array_filter(array_map('trim', (array) $this->variables)));
    }

    public function updatedBy()
    {
        return $this->belongsTo(Admin::class, 'updated_by');
    }
}
