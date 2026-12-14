<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_work_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mechanic_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('service_catalog_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('spare_part_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('service_name');
            $table->text('diagnosis');
            $table->decimal('labor_price', 14, 2);
            $table->string('part_name')->nullable();
            $table->unsignedInteger('quantity')->default(0);
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->string('status', 20)->default('pending');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['service_booking_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_work_requests');
    }
};
