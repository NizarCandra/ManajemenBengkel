<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceAssignment extends Model
{
    use HasFactory;

    protected $fillable = [
        'service_booking_id',
        'mechanic_id',
        'pickup_scheduled_at',
        'service_scheduled_at',
        'delivery_scheduled_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'pickup_scheduled_at' => 'datetime',
            'service_scheduled_at' => 'datetime',
            'delivery_scheduled_at' => 'datetime',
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
}
