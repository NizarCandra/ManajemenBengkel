<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceCatalog extends Model
{
    protected $fillable = ['code', 'name', 'labor_price', 'spare_part_id', 'spare_part_quantity', 'is_active'];

    protected function casts(): array
    {
        return ['labor_price' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function sparePart(): BelongsTo
    {
        return $this->belongsTo(SparePart::class);
    }
}
