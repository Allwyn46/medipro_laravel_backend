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
        Schema::table('dispense_items', function (Blueprint $table) {
            $table->string('food_timing', 20)->nullable()->after('line_total');
            $table->json('dosage_slots')->nullable()->after('food_timing');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dispense_items', function (Blueprint $table) {
            $table->dropColumn(['food_timing', 'dosage_slots']);
        });
    }
};
