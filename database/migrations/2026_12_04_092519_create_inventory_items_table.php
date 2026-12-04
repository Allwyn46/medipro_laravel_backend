<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 64)->unique();
            $table->string('name');
            $table->string('category', 32)->default('medicine')->index();
            $table->string('base_unit_name', 50)->default('unit');
            $table->string('pack_unit_name', 50)->nullable();
            $table->unsignedInteger('units_per_pack')->default(1);
            $table->decimal('selling_price_base', 10, 2)->default(0);
            $table->unsignedInteger('reorder_level_base')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_items');
    }
};
