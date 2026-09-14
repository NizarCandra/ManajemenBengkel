<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ServiceBooking extends Model
{
    use HasFactory;

    protected $fillable = [
        'booking_code', 'user_id', 'vehicle_id', 'service_date', 'service_time', 'service',
        'complaint', 'pickup_type', 'pickup_address', 'pickup_time', 'note',
        'complaint_photo_path', 'initial_mileage', 'final_mileage', 'status',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignment(): HasOne
    {
        return $this->hasOne(ServiceAssignment::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function progresses(): HasMany
    {
        return $this->hasMany(ServiceProgress::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }
}
