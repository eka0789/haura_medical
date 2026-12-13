<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('medical_record_no', 32)->unique();
            $table->string('nik', 32)->nullable()->unique();
            $table->string('bpjs_no', 32)->nullable()->index();
            $table->string('name', 150)->index();
            $table->date('birth_date')->nullable();
            $table->string('gender', 16)->default('unknown'); // male, female, other, unknown
            $table->string('phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->string('blood_type', 8)->nullable();
            $table->json('allergies')->nullable();
            $table->string('emergency_contact_name', 120)->nullable();
            $table->string('emergency_contact_phone', 40)->nullable();
            $table->string('satusehat_patient_id', 80)->nullable()->index();
            $table->boolean('is_unidentified')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->string('visit_no', 40)->unique();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->string('visit_type', 20)->index(); // RAJAL, RANAP, IGD
            $table->foreignId('poliklinik_id')->nullable()->constrained('polikliniks')->nullOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained('doctors')->nullOnDelete();
            $table->foreignId('insurer_id')->nullable()->constrained('insurers')->nullOnDelete();
            $table->string('status', 30)->default('REGISTERED')->index(); // REGISTERED, TRIAGE, IN_EXAMINATION, OBSERVATION, PHARMACY, BILLING, COMPLETED, CANCELLED
            $table->string('triage_level', 20)->nullable()->index(); // MERAH, KUNING, HIJAU, HITAM
            $table->string('queue_no', 30)->nullable();
            $table->string('no_sep', 60)->nullable()->index();
            $table->string('chief_complaint', 255)->nullable();
            $table->string('satusehat_encounter_id', 80)->nullable();
            $table->string('disposition', 40)->nullable(); // PULANG, RAWAT_INAP, RUJUK, MENINGGAL
            $table->timestamp('registered_at')->index();
            $table->timestamp('completed_at')->nullable();
            $table->string('cancelled_reason', 255)->nullable();
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('inpatient_admissions', function (Blueprint $table) {
            $table->id();
            $table->string('admission_no', 40)->unique();
            $table->foreignId('visit_id')->unique()->constrained('visits')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('room_id')->constrained('rooms')->restrictOnDelete();
            $table->foreignId('bed_id')->constrained('beds')->restrictOnDelete();
            $table->foreignId('attending_doctor_id')->nullable()->constrained('doctors')->nullOnDelete();
            $table->string('care_class', 30);
            $table->string('status', 30)->default('ADMITTED')->index(); // ADMITTED, DISCHARGED, DECEASED, CANCELLED
            $table->timestamp('admitted_at');
            $table->timestamp('discharged_at')->nullable();
            $table->string('discharge_disposition', 60)->nullable();
            $table->text('discharge_summary')->nullable();
            $table->foreignId('admitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('discharged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('bed_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inpatient_admission_id')->constrained('inpatient_admissions')->cascadeOnDelete();
            $table->foreignId('from_bed_id')->constrained('beds')->restrictOnDelete();
            $table->foreignId('to_bed_id')->constrained('beds')->restrictOnDelete();
            $table->string('reason', 255);
            $table->foreignId('transferred_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('transferred_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bed_transfers');
        Schema::dropIfExists('inpatient_admissions');
        Schema::dropIfExists('visits');
        Schema::dropIfExists('patients');
    }
};
