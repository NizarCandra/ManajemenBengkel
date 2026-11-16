<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkshopPricingRule extends Model
{
    protected $fillable = ['pickup_delivery_fee', 'discount_type', 'discount_value', 'is_active'];

    protected function casts(): array
    {
        return ['pickup_delivery_fee' => 'decimal:2', 'discount_value' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function discountFor(float $subtotal): float
    {
        return match ($this->discount_type) {
            'percent' => round($subtotal * ((float) $this->discount_value / 100), 2),
            'fixed' => min($subtotal, (float) $this->discount_value),
            default => 0,
        };
    }
}
