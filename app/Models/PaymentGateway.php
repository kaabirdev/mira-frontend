<?php

namespace App\Models;

use App\Support\Payments\GatewayManager;
use Illuminate\Database\Eloquent\Model;

class PaymentGateway extends Model
{
    protected $fillable = [
        'code', 'name', 'is_enabled', 'mode', 'currency', 'exchange_rate',
        'credentials', 'settings', 'sort',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'exchange_rate' => 'decimal:8',
            'credentials' => 'encrypted:array',
            'settings' => 'array',
            'sort' => 'integer',
        ];
    }

    public function driver(): \App\Support\Payments\GatewayDriver
    {
        return GatewayManager::driver($this);
    }

    public function isConfigured(): bool
    {
        try {
            return $this->driver()->isConfigured();
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function supportsWebhook(): bool
    {
        try {
            return $this->driver()->supportsWebhook();
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function webhookUrl(): string
    {
        return url('/payments/webhook/'.$this->code);
    }

    public function returnUrl(): string
    {
        return url('/payments/return/'.$this->code);
    }
}
