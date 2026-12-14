<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceWorkRequest extends Model
{
    protected $fillable = [
        'service_booking_id',
        'mechanic_id',
        'service_catalog_id',
        'invoice_id',
        'service_name',
        'diagnosis',
        'labor_price',
        'spare_part_id',
        'part_name',
        'quantity',
        'unit_price',
        'status',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'labor_price' => 'decimal:2',
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'decided_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
    }

    public function mechanic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mechanic_id');
    }

    public function serviceCatalog(): BelongsTo
    {
        return $this->belongsTo(ServiceCatalog::class);
    }

    public function sparePart(): BelongsTo
    {
        return $this->belongsTo(SparePart::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
