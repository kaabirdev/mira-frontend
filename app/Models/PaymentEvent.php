<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentEvent extends Model
{
    protected $fillable = [
        'gateway_id', 'payment_id', 'gateway_code', 'event_id', 'event_type',
        'status', 'signature_valid', 'payload', 'error', 'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'signature_valid' => 'boolean',
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    public function gateway()
    {
        return $this->belongsTo(PaymentGateway::class, 'gateway_id');
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }
}
