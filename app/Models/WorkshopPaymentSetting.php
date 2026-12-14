<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkshopPaymentSetting extends Model
{
    protected $fillable = [
        'bank_name',
        'bank_account_name',
        'bank_account_number',
        'qris_image_path',
    ];
}
