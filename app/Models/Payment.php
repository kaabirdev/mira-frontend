<?php

namespace App\Models;

use App\Support\Payments\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Payment extends Model
{
    protected $fillable = [
        'uuid', 'reference', 'user_id', 'project_id', 'plan_id', 'gateway_id', 'gateway_code',
        'gateway_order_id', 'gateway_payment_id', 'amount', 'currency', 'base_amount', 'base_currency',
        'exchange_rate', 'plan_name', 'billing_cycle', 'status', 'refunded_amount', 'failure_reason',
        'idempotency_key', 'attempts', 'metadata', 'gateway_response', 'customer', 'paid_at', 'expires_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (Payment $payment): void {
            $payment->uuid ??= (string) Str::uuid();
            if (! $payment->reference) {
                $payment->reference = 'MIR'.now()->format('ymd').strtoupper(Str::random(10));
            }
        });
    }

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'base_amount' => 'integer',
            'refunded_amount' => 'integer',
            'attempts' => 'integer',
            'exchange_rate' => 'decimal:8',
            'metadata' => 'array',
            'gateway_response' => 'array',
            'customer' => 'array',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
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

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    public function gateway()
    {
        return $this->belongsTo(PaymentGateway::class, 'gateway_id');
    }

    public function refunds()
    {
        return $this->hasMany(Refund::class);
    }

    public function invoice()
    {
        return $this->hasOne(Invoice::class);
    }

    public function subscription()
    {
        return $this->hasOne(Subscription::class);
    }

    public function events()
    {
        return $this->hasMany(PaymentEvent::class);
    }

    public function isPaid(): bool
    {
        return in_array($this->status, ['paid', 'partially_refunded', 'refunded'], true);
    }

    public function isRefundable(): bool
    {
        return in_array($this->status, ['paid', 'partially_refunded'], true)
            && $this->refundableAmount() > 0;
    }

    public function refundableAmount(): int
    {
        return max(0, (int) $this->amount - (int) $this->refunded_amount);
    }

    public function formattedAmount(): string
    {
        return Money::format($this->amount, $this->currency);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'paid' => 'Paid',
            'partially_refunded' => 'Partially refunded',
            'refunded' => 'Refunded',
            'failed' => 'Failed',
            'cancelled' => 'Cancelled',
            'expired' => 'Expired',
            'processing' => 'Processing',
            default => 'Pending',
        };
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            'paid' => 'success',
            'partially_refunded', 'processing', 'pending' => 'warning',
            'refunded' => 'neutral',
            'failed', 'cancelled', 'expired' => 'danger',
            default => 'neutral',
        };
    }
}
