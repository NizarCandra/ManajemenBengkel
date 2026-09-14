<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_bookings', function (Blueprint $table) {
            $table->id();
            $table->string('booking_code')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('service_date');
            $table->time('service_time');
            $table->string('service');
            $table->text('complaint');
            $table->string('pickup_type', 20)->default('self');
            $table->text('pickup_address')->nullable();
            $table->time('pickup_time')->nullable();
            $table->text('note')->nullable();
            $table->string('complaint_photo_path')->nullable();
            $table->string('status', 50)->default('Menunggu konfirmasi bengkel');
            $table->timestamps();

            $table->index(['user_id', 'service_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_bookings');
    }
};
