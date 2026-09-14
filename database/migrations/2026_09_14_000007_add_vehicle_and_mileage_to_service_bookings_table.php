<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('service_bookings', 'vehicle_id')) {
            return;
        }

        Schema::table('service_bookings', function (Blueprint $table) {
            $table->foreignId('vehicle_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $table->unsignedInteger('initial_mileage')->nullable()->after('pickup_time');
            $table->unsignedInteger('final_mileage')->nullable()->after('initial_mileage');
        });
    }

    public function down(): void
    {
        Schema::table('service_bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vehicle_id');
            $table->dropColumn(['initial_mileage', 'final_mileage']);
        });
    }
};
