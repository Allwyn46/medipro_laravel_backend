<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('leads')
            ->where('payment_status', 'Partially Paid')
            ->get(['id', 'value', 'paid_amount'])
            ->each(function (object $lead): void {
                $isFullyPaid = (float) $lead->paid_amount >= (float) $lead->value && (float) $lead->value > 0;
                DB::table('leads')
                    ->where('id', $lead->id)
                    ->update([
                        'payment_status' => $isFullyPaid ? 'Paid' : 'Pending',
                        'paid_amount' => $isFullyPaid ? (float) $lead->value : 0.0,
                    ]);
            });

        DB::table('dispense_transactions')
            ->where('payment_status', 'Partially Paid')
            ->get(['id', 'total_amount', 'paid_amount'])
            ->each(function (object $tx): void {
                $isFullyPaid = (float) $tx->paid_amount >= (float) $tx->total_amount && (float) $tx->total_amount > 0;
                DB::table('dispense_transactions')
                    ->where('id', $tx->id)
                    ->update([
                        'payment_status' => $isFullyPaid ? 'Paid' : 'Pending',
                    ]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Converting binary Paid/Pending statuses back to Partially Paid is non-deterministic.
    }
};
