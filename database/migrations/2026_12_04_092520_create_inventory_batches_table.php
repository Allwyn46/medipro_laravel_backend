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
        Schema::create('inventory_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->string('batch_number', 100);
            $table->date('expiry_date')->nullable()->index();
            $table->unsignedInteger('qty_received_base');
            $table->unsignedInteger('qty_remaining_base')->index();
            $table->decimal('unit_cost_base', 10, 4)->default(0);
            $table->string('supplier_name')->nullable();
            $table->string('invoice_ref', 100)->nullable();
            $table->timestamp('received_at');
            $table->foreignId('received_by')->constrained('users');
            $table->boolean('is_quarantined')->default(false)->index();
            $table->timestamps();

            $table->index(['item_id', 'expiry_date', 'qty_remaining_base'], 'batches_fefo_lookup_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_batches');
    }
};
