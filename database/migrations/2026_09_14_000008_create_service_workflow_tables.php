<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('service_assignments')) {
            return;
        }

        Schema::create('service_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_booking_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('mechanic_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('pickup_scheduled_at')->nullable();
            $table->dateTime('service_scheduled_at')->nullable();
            $table->dateTime('delivery_scheduled_at')->nullable();
            $table->string('status', 40)->default('assigned');
            $table->timestamps();
        });

        Schema::create('service_progresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 60);
            $table->text('note')->nullable();
            $table->decimal('progress_percent', 5, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('handover_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_booking_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->foreignId('mechanic_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('mileage')->nullable();
            $table->text('vehicle_condition')->nullable();
            $table->string('photo_path')->nullable();
            $table->timestamp('handed_over_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('handover_records');
        Schema::dropIfExists('service_progresses');
        Schema::dropIfExists('service_assignments');
    }
};
