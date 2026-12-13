<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            if (! Schema::hasColumn('patients', 'birth_place')) {
                $table->string('birth_place', 80)->nullable();
            }
            if (! Schema::hasColumn('patients', 'religion')) {
                $table->string('religion', 30)->nullable();
            }
            if (! Schema::hasColumn('patients', 'marital_status')) {
                $table->string('marital_status', 30)->nullable();
            }
            if (! Schema::hasColumn('patients', 'education')) {
                $table->string('education', 40)->nullable();
            }
            if (! Schema::hasColumn('patients', 'occupation')) {
                $table->string('occupation', 80)->nullable();
            }
            if (! Schema::hasColumn('patients', 'mother_name')) {
                $table->string('mother_name', 150)->nullable();
            }
            if (! Schema::hasColumn('patients', 'nationality')) {
                $table->string('nationality', 40)->default('WNI');
            }
            if (! Schema::hasColumn('patients', 'province_code')) {
                $table->string('province_code', 10)->nullable();
            }
            if (! Schema::hasColumn('patients', 'regency_code')) {
                $table->string('regency_code', 10)->nullable();
            }
            if (! Schema::hasColumn('patients', 'district_code')) {
                $table->string('district_code', 15)->nullable();
            }
            if (! Schema::hasColumn('patients', 'village_code')) {
                $table->string('village_code', 20)->nullable();
            }
            if (! Schema::hasColumn('patients', 'language_preference')) {
                $table->string('language_preference', 40)->default('Indonesia');
            }
            if (! Schema::hasColumn('patients', 'general_consent_signed')) {
                $table->boolean('general_consent_signed')->default(false);
            }
            if (! Schema::hasColumn('patients', 'general_consent_at')) {
                $table->timestamp('general_consent_at')->nullable();
            }
            if (! Schema::hasColumn('patients', 'satusehat_allergy_ids')) {
                $table->json('satusehat_allergy_ids')->nullable();
            }
        });

        Schema::table('medical_records', function (Blueprint $table) {
            if (! Schema::hasColumn('medical_records', 'satusehat_observation_ids')) {
                $table->json('satusehat_observation_ids')->nullable();
            }
            if (! Schema::hasColumn('medical_records', 'satusehat_procedure_ids')) {
                $table->json('satusehat_procedure_ids')->nullable();
            }
            if (! Schema::hasColumn('medical_records', 'satusehat_composition_id')) {
                $table->string('satusehat_composition_id', 80)->nullable();
            }
            if (! Schema::hasColumn('medical_records', 'tte_provider')) {
                $table->string('tte_provider', 30)->default('local_pki');
            }
            if (! Schema::hasColumn('medical_records', 'tte_certificate_id')) {
                $table->string('tte_certificate_id', 120)->nullable();
            }
        });

        Schema::table('prescription_items', function (Blueprint $table) {
            if (! Schema::hasColumn('prescription_items', 'satusehat_medication_request_id')) {
                $table->string('satusehat_medication_request_id', 80)->nullable();
            }
            if (! Schema::hasColumn('prescription_items', 'satusehat_medication_dispense_id')) {
                $table->string('satusehat_medication_dispense_id', 80)->nullable();
            }
        });

        Schema::table('doctors', function (Blueprint $table) {
            if (! Schema::hasColumn('doctors', 'str_number')) {
                $table->string('str_number', 80)->nullable();
            }
            if (! Schema::hasColumn('doctors', 'str_expires_at')) {
                $table->date('str_expires_at')->nullable();
            }
            if (! Schema::hasColumn('doctors', 'sip_expires_at')) {
                $table->date('sip_expires_at')->nullable();
            }
            if (! Schema::hasColumn('doctors', 'service_fee_pct')) {
                $table->decimal('service_fee_pct', 5, 2)->default(60.00);
            }
        });

        Schema::table('medicines', function (Blueprint $table) {
            if (! Schema::hasColumn('medicines', 'is_high_alert')) {
                $table->boolean('is_high_alert')->default(false);
            }
            if (! Schema::hasColumn('medicines', 'is_lasa')) {
                $table->boolean('is_lasa')->default(false);
            }
            if (! Schema::hasColumn('medicines', 'is_narcotic')) {
                $table->boolean('is_narcotic')->default(false);
            }
            if (! Schema::hasColumn('medicines', 'therapeutic_class')) {
                $table->string('therapeutic_class', 80)->nullable();
            }
            if (! Schema::hasColumn('medicines', 'max_daily_dose')) {
                $table->string('max_daily_dose', 80)->nullable();
            }
        });

        if (! Schema::hasTable('clinical_assessments')) {
            Schema::create('clinical_assessments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('visit_id')->constrained('visits')->restrictOnDelete();
                $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
                $table->foreignId('inpatient_admission_id')->nullable()->constrained('inpatient_admissions')->nullOnDelete();
                $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
                $table->string('assessment_type', 40)->default('AWAL_KEPERAWATAN')->index();
                $table->unsignedTinyInteger('pain_score')->default(0);
                $table->unsignedTinyInteger('fall_risk_score')->default(0);
                $table->unsignedTinyInteger('nutrition_score')->default(0);
                $table->unsignedTinyInteger('ews_score')->default(0);
                $table->string('ews_level', 20)->default('LOW')->index();
                $table->unsignedTinyInteger('gcs_score')->nullable();
                $table->integer('fluid_intake_ml')->nullable();
                $table->integer('fluid_output_ml')->nullable();
                $table->string('ventilator_mode', 60)->nullable();
                $table->string('diet_order', 120)->nullable();
                $table->json('vitals_json')->nullable();
                $table->text('findings')->nullable();
                $table->timestamp('recorded_at');
                $table->timestamps();

                $table->index(['visit_id', 'recorded_at']);
            });
        }

        if (! Schema::hasTable('medical_documents')) {
            Schema::create('medical_documents', function (Blueprint $table) {
                $table->id();
                $table->string('doc_no', 50)->unique();
                $table->foreignId('visit_id')->constrained('visits')->restrictOnDelete();
                $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
                $table->string('doc_type', 40)->index();
                $table->string('title', 180);
                $table->text('content_json');
                $table->string('signer_name', 150)->nullable();
                $table->string('witness_name', 150)->nullable();
                $table->timestamp('signed_at')->nullable();
                $table->string('signature_hash', 128)->nullable();
                $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('surgeries')) {
            Schema::create('surgeries', function (Blueprint $table) {
                $table->id();
                $table->string('surgery_no', 40)->unique();
                $table->foreignId('visit_id')->constrained('visits')->restrictOnDelete();
                $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
                $table->foreignId('inpatient_admission_id')->nullable()->constrained('inpatient_admissions')->nullOnDelete();
                $table->string('operating_room', 50);
                $table->string('schedule_type', 20)->default('ELEKTIF');
                $table->string('procedure_name', 200);
                $table->string('icd9cm_code', 30)->nullable();
                $table->foreignId('surgeon_id')->nullable()->constrained('doctors')->nullOnDelete();
                $table->foreignId('anesthesiologist_id')->nullable()->constrained('doctors')->nullOnDelete();
                $table->string('anesthesia_type', 40)->default('GENERAL');
                $table->string('status', 30)->default('SCHEDULED')->index();
                $table->json('who_checklist')->nullable();
                $table->timestamp('scheduled_at');
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->unsignedTinyInteger('aldrete_score')->nullable();
                $table->text('operative_report')->nullable();
                $table->text('anesthesia_notes')->nullable();
                $table->foreignId('tariff_id')->nullable()->constrained('tariffs')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('maternity_deliveries')) {
            Schema::create('maternity_deliveries', function (Blueprint $table) {
                $table->id();
                $table->string('delivery_no', 40)->unique();
                $table->foreignId('visit_id')->constrained('visits')->restrictOnDelete();
                $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
                $table->foreignId('obstetrician_id')->nullable()->constrained('doctors')->nullOnDelete();
                $table->string('gravida_para_abortus', 30);
                $table->unsignedTinyInteger('gestational_weeks')->nullable();
                $table->string('delivery_method', 40)->default('SPONTAN');
                $table->text('partograph_notes')->nullable();
                $table->timestamp('delivery_at');
                $table->string('baby_gender', 16)->nullable();
                $table->unsignedInteger('baby_weight_grams')->nullable();
                $table->unsignedInteger('baby_length_cm')->nullable();
                $table->unsignedTinyInteger('apgar_1m')->nullable();
                $table->unsignedTinyInteger('apgar_5m')->nullable();
                $table->foreignId('baby_patient_id')->nullable()->constrained('patients')->nullOnDelete();
                $table->string('status', 30)->default('COMPLETED');
                $table->string('complications', 255)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('casemix_claims')) {
            Schema::create('casemix_claims', function (Blueprint $table) {
                $table->id();
                $table->string('claim_no', 40)->unique();
                $table->foreignId('visit_id')->unique()->constrained('visits')->restrictOnDelete();
                $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
                $table->string('no_sep', 60)->nullable()->index();
                $table->string('care_type', 20)->default('RAJAL');
                $table->string('care_class', 20)->default('KELAS_3');
                $table->string('primary_icd10', 20)->nullable();
                $table->json('secondary_icd10')->nullable();
                $table->json('procedures_icd9')->nullable();
                $table->string('inacbg_code', 30)->nullable();
                $table->string('inacbg_description', 200)->nullable();
                $table->string('idrg_code', 30)->nullable();
                $table->decimal('grouper_tariff', 15, 2)->default(0);
                $table->decimal('hospital_tariff', 15, 2)->default(0);
                $table->decimal('variance_amount', 15, 2)->default(0);
                $table->string('status', 30)->default('DRAFT')->index();
                $table->string('pending_reason', 255)->nullable();
                $table->unsignedTinyInteger('ai_audit_score')->nullable();
                $table->json('ai_audit_findings')->nullable();
                $table->foreignId('coded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('specialty_unit_records')) {
            Schema::create('specialty_unit_records', function (Blueprint $table) {
                $table->id();
                $table->string('record_no', 40)->unique();
                $table->foreignId('visit_id')->constrained('visits')->restrictOnDelete();
                $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
                $table->string('unit_type', 30)->index();
                $table->string('service_name', 180);
                $table->json('parameters_json')->nullable();
                $table->string('status', 30)->default('ORDERED')->index();
                $table->text('clinical_notes')->nullable();
                $table->foreignId('tariff_id')->nullable()->constrained('tariffs')->nullOnDelete();
                $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('performed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('quality_safety_events')) {
            Schema::create('quality_safety_events', function (Blueprint $table) {
                $table->id();
                $table->string('event_no', 40)->unique();
                $table->string('category', 30)->index();
                $table->string('unit', 80);
                $table->string('title', 180);
                $table->string('severity', 20)->default('LOW')->index();
                $table->foreignId('visit_id')->nullable()->constrained('visits')->nullOnDelete();
                $table->text('description');
                $table->text('root_cause')->nullable();
                $table->text('corrective_action')->nullable();
                $table->string('status', 20)->default('OPEN')->index();
                $table->foreignId('reported_by')->constrained('users')->restrictOnDelete();
                $table->timestamp('occurred_at');
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('purchase_orders')) {
            Schema::create('purchase_orders', function (Blueprint $table) {
                $table->id();
                $table->string('po_no', 40)->unique();
                $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
                $table->string('warehouse', 40)->default('GUDANG_UTAMA');
                $table->string('status', 30)->default('ORDERED')->index();
                $table->decimal('total_amount', 15, 2)->default(0);
                $table->string('notes', 255)->nullable();
                $table->foreignId('ordered_by')->constrained('users')->restrictOnDelete();
                $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('received_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('purchase_order_items')) {
            Schema::create('purchase_order_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
                $table->foreignId('medicine_id')->constrained('medicines')->restrictOnDelete();
                $table->unsignedInteger('qty');
                $table->decimal('unit_cost', 15, 2);
                $table->decimal('subtotal', 15, 2);
                $table->string('batch_no', 60)->nullable();
                $table->date('expired_date')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('stock_transfers')) {
            Schema::create('stock_transfers', function (Blueprint $table) {
                $table->id();
                $table->string('transfer_no', 40)->unique();
                $table->foreignId('medicine_id')->constrained('medicines')->restrictOnDelete();
                $table->string('from_warehouse', 40);
                $table->string('to_warehouse', 40);
                $table->unsignedInteger('qty');
                $table->string('notes', 255)->nullable();
                $table->foreignId('transferred_by')->constrained('users')->restrictOnDelete();
                $table->timestamp('transferred_at');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('medical_service_fees')) {
            Schema::create('medical_service_fees', function (Blueprint $table) {
                $table->id();
                $table->foreignId('doctor_id')->constrained('doctors')->restrictOnDelete();
                $table->foreignId('visit_id')->constrained('visits')->restrictOnDelete();
                $table->string('source_type', 40);
                $table->unsignedBigInteger('source_id')->nullable();
                $table->string('description', 180);
                $table->decimal('gross_amount', 15, 2);
                $table->decimal('share_pct', 5, 2);
                $table->decimal('fee_amount', 15, 2);
                $table->string('status', 20)->default('ACCRUED')->index();
                $table->timestamp('earned_at');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ai_interaction_logs')) {
            Schema::create('ai_interaction_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('module', 50)->index();
                $table->string('provider', 30)->index();
                $table->string('model_name', 80);
                $table->foreignId('visit_id')->nullable()->constrained('visits')->nullOnDelete();
                $table->boolean('phi_deidentified')->default(true);
                $table->string('prompt_hash', 64);
                $table->json('input_summary')->nullable();
                $table->json('output_json')->nullable();
                $table->decimal('confidence_score', 4, 2)->nullable();
                $table->string('clinician_decision', 20)->nullable()->index();
                $table->unsignedInteger('latency_ms')->default(0);
                $table->string('status', 20)->default('SUCCESS')->index();
                $table->string('error_message', 255)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_interaction_logs');
        Schema::dropIfExists('medical_service_fees');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('quality_safety_events');
        Schema::dropIfExists('specialty_unit_records');
        Schema::dropIfExists('casemix_claims');
        Schema::dropIfExists('maternity_deliveries');
        Schema::dropIfExists('surgeries');
        Schema::dropIfExists('medical_documents');
        Schema::dropIfExists('clinical_assessments');
    }
};
