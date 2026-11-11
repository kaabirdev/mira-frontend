<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UsageDaily extends Model
{
    protected $table = 'usage_daily';

    protected $fillable = ['project_id', 'date', 'units', 'accepted', 'failed', 'notifications_count'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'units' => 'integer',
            'accepted' => 'integer',
            'failed' => 'integer',
            'notifications_count' => 'integer',
        ];
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }
}
