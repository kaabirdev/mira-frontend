<?php

namespace App\Models;

use App\Support\Payments\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Invoice extends Model
{
    protected $fillable = [
        'uuid', 'number', 'user_id', 'payment_id', 'status', 'subtotal', 'total',
        'currency', 'line_items', 'billing_name', 'billing_email', 'issued_at', 'paid_at', 'email_sent_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (Invoice $invoice): void {
            $invoice->uuid ??= (string) Str::uuid();
        });
    }

    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'total' => 'integer',
            'line_items' => 'array',
            'issued_at' => 'datetime',
            'paid_at' => 'datetime',
            'email_sent_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function formattedTotal(): string
    {
        return Money::format($this->total, $this->currency);
    }
}
