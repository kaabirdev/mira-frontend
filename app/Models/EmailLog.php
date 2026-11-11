<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['to_email', 'template_key', 'subject', 'status', 'error', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
