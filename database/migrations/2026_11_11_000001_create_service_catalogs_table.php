<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('service_catalogs')) {
            Schema::table('service_catalogs', function (Blueprint $table) {
                if (! Schema::hasColumn('service_catalogs', 'labor_price')) $table->decimal('labor_price', 14, 2)->default(0);
                if (! Schema::hasColumn('service_catalogs', 'spare_part_id')) $table->foreignId('spare_part_id')->nullable()->constrained()->nullOnDelete();
                if (! Schema::hasColumn('service_catalogs', 'spare_part_quantity')) $table->unsignedInteger('spare_part_quantity')->default(0);
            });
            return;
        }

        Schema::create('service_catalogs', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->decimal('labor_price', 14, 2)->default(0);
            $table->foreignId('spare_part_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('spare_part_quantity')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // The base service catalog belongs to the earlier configuration migration.
    }
};
