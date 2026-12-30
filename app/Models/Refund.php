<?php

namespace App\Models;

use App\Support\Payments\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Refund extends Model
{
    protected $fillable = [
        'uuid', 'payment_id', 'admin_id', 'amount', 'currency', 'status',
        'gateway_refund_id', 'reason', 'idempotency_key', 'failure_reason', 'metadata', 'processed_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (Refund $refund): void {
            $refund->uuid ??= (string) Str::uuid();
            $refund->idempotency_key ??= 'rfd_'.Str::lower(Str::random(24));
        });
    }

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'metadata' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function admin()
    {
        return $this->belongsTo(Admin::class);
    }

    public function formattedAmount(): string
    {
        return Money::format($this->amount, $this->currency);
    }
}
