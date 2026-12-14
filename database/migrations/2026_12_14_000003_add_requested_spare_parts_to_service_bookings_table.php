<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('service_bookings', 'requested_spare_part_ids')) {
                $table->json('requested_spare_part_ids')->nullable()->after('service_catalog_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('service_bookings', function (Blueprint $table) {
            if (Schema::hasColumn('service_bookings', 'requested_spare_part_ids')) {
                $table->dropColumn('requested_spare_part_ids');
            }
        });
    }
};
