<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->string('uhid', 32)->nullable()->unique()->after('id');
            $table->string('phone_normalized', 32)->nullable()->index()->after('phone');
            $table->date('dob')->nullable()->after('age');
            $table->string('gender', 20)->nullable()->after('dob');
            $table->text('address')->nullable()->after('blood_group');
            $table->string('emergency_contact_name', 120)->nullable()->after('address');
            $table->string('emergency_contact_phone', 50)->nullable()->after('emergency_contact_name');
            $table->string('abha_id', 32)->nullable()->after('emergency_contact_phone');
            $table->text('known_allergies')->nullable()->after('abha_id');
            $table->timestamp('treatment_consent_at')->nullable()->after('known_allergies');
            $table->foreignId('consent_recorded_by')->nullable()->after('treatment_consent_at')->constrained('users')->nullOnDelete();

            $table->string('email')->nullable()->change();
            $table->string('service')->nullable()->change();
            $table->string('doctor')->nullable()->change();
            $table->string('age', 20)->nullable()->change();
            $table->string('blood_group', 20)->nullable()->change();
        });

        Schema::table('doctors', function (Blueprint $table) {
            $table->string('qualification', 255)->nullable()->after('specialty');
            $table->string('registration_number', 100)->nullable()->after('qualification');
            $table->string('signature_path', 255)->nullable()->after('registration_number');
        });

        // Backfill UHID & normalized phone for existing patient records
        DB::table('leads')
            ->orderBy('id')
            ->get(['id', 'phone', 'uhid', 'created_at'])
            ->each(function (object $lead): void {
                $year = ! empty($lead->created_at)
                    ? date('Y', strtotime((string) $lead->created_at))
                    : date('Y');
                $uhid = $lead->uhid ?: sprintf('UHID-%s-%05d', $year, $lead->id);
                $normalized = preg_replace('/\D+/', '', (string) $lead->phone) ?: null;

                DB::table('leads')
                    ->where('id', $lead->id)
                    ->update([
                        'uhid' => $uhid,
                        'phone_normalized' => $normalized,
                    ]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('doctors', function (Blueprint $table) {
            $table->dropColumn(['qualification', 'registration_number', 'signature_path']);
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->dropForeign(['consent_recorded_by']);
            $table->dropColumn([
                'uhid',
                'phone_normalized',
                'dob',
                'gender',
                'address',
                'emergency_contact_name',
                'emergency_contact_phone',
                'abha_id',
                'known_allergies',
                'treatment_consent_at',
                'consent_recorded_by',
            ]);
        });
    }
};
