<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mechanic_profiles')) {
            return;
        }

        Schema::create('mechanic_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('phone', 30)->nullable();
            $table->string('specialty', 100)->nullable();
            $table->string('availability_status', 30)->default('available');
            $table->decimal('service_commission_rate', 5, 2)->default(0);
            $table->decimal('pickup_delivery_commission', 14, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mechanic_profiles');
    }
};
