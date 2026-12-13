<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medical_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_id')->unique()->constrained('visits')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained('doctors')->nullOnDelete();
            $table->text('subjective')->nullable();
            $table->text('objective')->nullable();
            $table->text('assessment')->nullable();
            $table->text('plan')->nullable();
            $table->json('vital_signs')->nullable();
            $table->string('primary_icd10', 20)->nullable()->index();
            $table->string('primary_icd10_display', 255)->nullable();
            $table->json('secondary_icd10')->nullable();
            $table->json('procedures_icd9')->nullable();
            $table->text('nursing_notes')->nullable();
            $table->text('allergy_notes')->nullable();
            $table->text('referral_note')->nullable();
            $table->boolean('informed_consent_signed')->default(false);
            $table->boolean('is_locked')->default(false)->index();
            $table->foreignId('signed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('signed_at')->nullable();
            $table->string('electronic_signature_hash', 128)->nullable();
            $table->string('satusehat_condition_id', 80)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('medical_record_addendums', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medical_record_id')->constrained('medical_records')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name', 120)->nullable();
            $table->string('reason', 255);
            $table->text('note');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medical_record_addendums');
        Schema::dropIfExists('medical_records');
    }
};
