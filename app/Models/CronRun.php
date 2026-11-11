<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CronRun extends Model
{
    public $timestamps = false;

    protected $fillable = ['task', 'status', 'output', 'duration_ms', 'ran_at'];

    protected function casts(): array
    {
        return ['ran_at' => 'datetime'];
    }
}
