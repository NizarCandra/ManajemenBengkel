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

    protected function casts(): array
    {
        return ['requested_spare_part_ids' => 'array'];
    }

    protected $fillable = [
        'booking_code', 'booking_source', 'user_id', 'customer_name', 'customer_phone', 'customer_email', 'vehicle_id', 'service_catalog_id', 'requested_spare_part_ids', 'service_date', 'service_time', 'service',
        'complaint', 'pickup_type', 'pickup_address', 'pickup_time', 'note',
        'complaint_photo_path', 'initial_mileage', 'final_mileage', 'status',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getCustomerDisplayNameAttribute(): string
    {
        return $this->customer_name ?: ($this->user?->name ?? 'Customer tanpa akun');
    }

    public function getCustomerDisplayContactAttribute(): ?string
    {
        return $this->customer_phone ?: $this->customer_email ?: $this->user?->email;
    }

    public function assignment(): HasOne
    {
        return $this->hasOne(ServiceAssignment::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function serviceCatalog(): BelongsTo
    {
        return $this->belongsTo(ServiceCatalog::class);
    }

    public function progresses(): HasMany
    {
        return $this->hasMany(ServiceProgress::class);
    }

    public function partRequests(): HasMany
    {
        return $this->hasMany(ServicePartRequest::class);
    }

    public function serviceWorkRequests(): HasMany
    {
        return $this->hasMany(ServiceWorkRequest::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function nextStatuses(): array
    {
        return match ($this->status) {
            'Menunggu mekanik jemput' => ['Mekanik menuju lokasi'],
            'Mekanik menuju lokasi' => ['Kendaraan dijemput', 'Sedang dikerjakan'],
            'Kendaraan dijemput' => ['Sampai bengkel', 'Sedang dikerjakan'],
            'Menunggu servis' => ['Sampai bengkel', 'Sedang dikerjakan'],
            'Sampai bengkel' => ['Sedang dikerjakan'],
            'Sedang dikerjakan' => ['QC selesai', 'Sudah selesai'],
            'QC selesai' => ['Sudah selesai'],
            'Sudah selesai' => $this->pickup_type === 'pickup' ? ['Menunggu mekanik antar'] : [],
            'Menunggu mekanik antar' => ['Mekanik menuju rumah'],
            'Mekanik menuju rumah' => ['Kendaraan diantar'],
            'Kendaraan diantar' => ['Selesai'],
            default => [],
        };
    }
}
