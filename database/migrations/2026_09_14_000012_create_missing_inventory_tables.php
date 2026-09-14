<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Compatibility for databases that contained only the legacy suppliers table.
        if (! Schema::hasTable('spare_parts')) {
            Schema::create('spare_parts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('supplier_id')->nullable();
                $table->string('sku', 80)->unique();
                $table->string('name');
                $table->string('unit', 20)->default('pcs');
                $table->decimal('purchase_price', 14, 2)->default(0);
                $table->decimal('selling_price', 14, 2)->default(0);
                $table->integer('stock')->default(0);
                $table->unsignedInteger('minimum_stock')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('inventory_movements')) {
            Schema::create('inventory_movements', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('spare_part_id');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->string('type', 30);
                $table->integer('quantity');
                $table->string('reference_type', 50)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->text('note')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('spare_parts');
    }
};
