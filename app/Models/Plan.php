<?php

namespace App\Models;

use App\Support\Payments\Money;
use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $fillable = [
        'slug', 'name', 'description', 'price', 'yearly_price', 'currency',
        'daily_limit', 'features', 'is_active', 'is_default', 'show_on_landing', 'show_on_pricing', 'sort',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'yearly_price' => 'integer',
            'daily_limit' => 'integer',
            'features' => 'array',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'show_on_landing' => 'boolean',
            'show_on_pricing' => 'boolean',
            'sort' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (Plan $plan): void {
            if ($plan->is_default) {
                static::query()->where('id', '!=', $plan->id)->update(['is_default' => false]);
            }
        });
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort')->orderBy('id');
    }

    public function scopeOnLanding($query)
    {
        return $query->where('show_on_landing', true)->orderBy('sort')->orderBy('id');
    }

    public function scopeOnPricing($query)
    {
        return $query->where('show_on_pricing', true)->orderBy('sort')->orderBy('id');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }

    public function isFree(): bool
    {
        return (int) $this->price === 0 && (int) ($this->yearly_price ?? 0) === 0;
    }

    public function priceFor(string $cycle): int
    {
        if ($cycle === 'year') {
            $yearly = (int) ($this->yearly_price ?? 0);

            return $yearly > 0 ? $yearly : (int) $this->price * 12;
        }

        return (int) $this->price;
    }

    public function priceLabel(string $cycle = 'month'): string
    {
        return Money::format($this->priceFor($cycle), $this->currency);
    }

    public function featureList(): array
    {
        $features = $this->features;

        return is_array($features) ? array_values(array_filter(array_map('strval', $features))) : [];
    }
}
