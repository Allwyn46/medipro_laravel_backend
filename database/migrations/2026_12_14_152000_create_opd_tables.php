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
        Schema::create('opd_visits', function (Blueprint $table) {
            $table->id();
            $table->string('visit_number', 40)->unique();
            $table->unsignedInteger('token_number');
            $table->date('visit_date');
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('doctor_id')->constrained('doctors')->cascadeOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->string('visit_type', 30)->default('new');
            $table->string('arrival_channel', 30)->default('walk_in');
            $table->string('queue_status', 40)->default('registered');
            $table->unsignedTinyInteger('priority_order')->default(10);
            $table->string('chief_complaint_brief', 500)->nullable();
            $table->boolean('is_free_followup')->default(false);
            $table->string('fee_override_reason', 255)->nullable();
            $table->decimal('consultation_fee', 10, 2)->default(0);
            $table->unsignedSmallInteger('expected_wait_minutes')->nullable();
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('triaged_at')->nullable();
            $table->timestamp('consultation_started_at')->nullable();
            $table->timestamp('consultation_ended_at')->nullable();
            $table->timestamps();

            $table->index(['visit_date', 'doctor_id', 'queue_status']);
            $table->index(['lead_id', 'visit_date']);
        });

        Schema::create('opd_triage_vitals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opd_visit_id')->unique()->constrained('opd_visits')->cascadeOnDelete();
            $table->decimal('weight_kg', 5, 2)->nullable();
            $table->decimal('height_cm', 5, 2)->nullable();
            $table->decimal('bmi', 5, 2)->nullable();
            $table->unsignedSmallInteger('bp_systolic')->nullable();
            $table->unsignedSmallInteger('bp_diastolic')->nullable();
            $table->unsignedSmallInteger('pulse_bpm')->nullable();
            $table->decimal('temperature_c', 4, 1)->nullable();
            $table->unsignedTinyInteger('spo2_percent')->nullable();
            $table->unsignedTinyInteger('respiratory_rate')->nullable();
            $table->text('chief_complaint')->nullable();
            $table->boolean('is_red_flag')->default(false);
            $table->string('red_flag_notes', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('opd_consultations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opd_visit_id')->unique()->constrained('opd_visits')->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('doctor_id')->constrained('doctors')->cascadeOnDelete();
            $table->text('history_of_present_illness')->nullable();
            $table->text('past_history')->nullable();
            $table->text('allergies')->nullable();
            $table->text('current_medications')->nullable();
            $table->text('clinical_examination')->nullable();
            $table->string('provisional_diagnosis', 500)->nullable();
            $table->string('final_diagnosis', 500)->nullable();
            $table->string('icd_code', 30)->nullable();
            $table->text('advice')->nullable();
            $table->text('diet_instructions')->nullable();
            $table->date('follow_up_date')->nullable();
            $table->text('referral_notes')->nullable();
            $table->text('procedures_done')->nullable();
            $table->text('certificates_notes')->nullable();
            $table->text('private_notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index('follow_up_date');
        });

        Schema::create('opd_prescription_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opd_consultation_id')->constrained('opd_consultations')->cascadeOnDelete();
            $table->foreignId('inventory_item_id')->nullable()->constrained('inventory_items')->nullOnDelete();
            $table->string('medicine_name', 255);
            $table->string('generic_name', 255)->nullable();
            $table->string('dose', 100)->nullable();
            $table->string('frequency', 100)->nullable();
            $table->unsignedSmallInteger('duration_days')->nullable();
            $table->unsignedInteger('qty_base')->default(1);
            $table->json('dosage_slots')->nullable();
            $table->string('food_timing', 30)->nullable();
            $table->string('instructions', 500)->nullable();
            $table->foreignId('linked_dispense_transaction_id')->nullable()->constrained('dispense_transactions')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('opd_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number', 40)->unique();
            $table->foreignId('opd_visit_id')->constrained('opd_visits')->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained('doctors')->nullOnDelete();
            $table->string('bill_phase', 30)->default('consultation');
            $table->json('line_items');
            $table->decimal('total_amount', 10, 2)->default(0);
            $table->string('payment_status', 20)->default('Paid');
            $table->string('payment_method', 50)->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('collected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['opd_visit_id', 'bill_phase']);
            $table->index('payment_status');
        });

        Schema::create('opd_investigations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opd_visit_id')->constrained('opd_visits')->cascadeOnDelete();
            $table->foreignId('opd_consultation_id')->nullable()->constrained('opd_consultations')->nullOnDelete();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->string('item_type', 30)->default('lab');
            $table->string('name', 255);
            $table->string('instructions', 500)->nullable();
            $table->decimal('fee', 10, 2)->default(0);
            $table->string('status', 30)->default('ordered');
            $table->text('result_summary')->nullable();
            $table->foreignId('result_document_id')->nullable()->constrained('lead_documents')->nullOnDelete();
            $table->foreignId('opd_invoice_id')->nullable()->constrained('opd_invoices')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('follow_up_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opd_visit_id')->constrained('opd_visits')->cascadeOnDelete();
            $table->foreignId('opd_consultation_id')->nullable()->constrained('opd_consultations')->nullOnDelete();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->date('follow_up_date');
            $table->string('channel', 20)->default('email');
            $table->string('status', 30)->default('pending');
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['opd_visit_id', 'follow_up_date', 'channel'], 'followup_unique_visit_date_channel');
            $table->index(['follow_up_date', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('follow_up_reminders');
        Schema::dropIfExists('opd_investigations');
        Schema::dropIfExists('opd_invoices');
        Schema::dropIfExists('opd_prescription_items');
        Schema::dropIfExists('opd_consultations');
        Schema::dropIfExists('opd_triage_vitals');
        Schema::dropIfExists('opd_visits');
    }
};
