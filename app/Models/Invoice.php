<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use HasFactory;

    protected $fillable = [
        'invoice_number',
        'service_booking_id',
        'cashier_id',
        'labor_total',
        'parts_total',
        'pickup_delivery_fee',
        'discount_total',
        'discount_type',
        'discount_value',
        'grand_total',
        'paid_total',
        'status',
        'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'labor_total' => 'decimal:2',
            'parts_total' => 'decimal:2',
            'pickup_delivery_fee' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'discount_value' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'paid_total' => 'decimal:2',
            'issued_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function servicePartRequests(): HasMany
    {
        return $this->hasMany(ServicePartRequest::class);
    }
}
