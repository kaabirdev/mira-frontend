<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $fillable = ['key', 'value', 'group', 'type', 'label', 'description', 'is_public', 'sort'];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function getTypedValueAttribute(): mixed
    {
        return match ($this->type) {
            'boolean' => filter_var($this->value, FILTER_VALIDATE_BOOL),
            'integer' => (int) $this->value,
            'json' => json_decode((string) $this->value, true) ?: [],
            default => $this->value,
        };
    }
}
