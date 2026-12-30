<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Subscription extends Model
{
    protected $fillable = [
        'uuid', 'user_id', 'project_id', 'plan_id', 'payment_id', 'plan_name',
        'status', 'billing_cycle', 'starts_at', 'ends_at', 'cancel_at', 'cancelled_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (Subscription $subscription): void {
            $subscription->uuid ??= (string) Str::uuid();
        });
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'cancel_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }
}
