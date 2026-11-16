<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('service_bookings', 'booking_source')) {
            Schema::table('service_bookings', function (Blueprint $table) {
                $table->string('booking_source', 20)->default('online')->after('booking_code');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('service_bookings', 'booking_source')) {
            Schema::table('service_bookings', function (Blueprint $table) {
                $table->dropColumn('booking_source');
            });
        }
    }
};