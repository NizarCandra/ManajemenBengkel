<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workshop_pricing_rules', function (Blueprint $table) {
            $table->id();
            $table->decimal('pickup_delivery_fee', 14, 2)->default(30000);
            $table->string('discount_type', 12)->default('none');
            $table->decimal('discount_value', 14, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workshop_pricing_rules');
    }
};
