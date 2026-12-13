<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sbar_handovers')) {
            Schema::create('sbar_handovers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('visit_id')->constrained('visits')->cascadeOnDelete();
                $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
                $table->foreignId('sender_id')->constrained('users');
                $table->foreignId('receiver_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('handover_type', 32)->default('SHIFT_HANDOVER')->index();
                $table->text('situation');
                $table->text('background');
                $table->text('assessment');
                $table->text('recommendation');
                $table->boolean('tbak_required')->default(true);
                $table->text('tbak_readback_notes')->nullable();
                $table->foreignId('tbak_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('tbak_confirmed_at')->nullable();
                $table->timestamp('tbak_due_at')->nullable();
                $table->string('status', 32)->default('OPEN')->index();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('diagnostic_orders')) {
            Schema::table('diagnostic_orders', function (Blueprint $table) {
                if (! Schema::hasColumn('diagnostic_orders', 'critical_reported_at')) {
                    $table->timestamp('critical_reported_at')->nullable();
                }
                if (! Schema::hasColumn('diagnostic_orders', 'critical_notified_to')) {
                    $table->string('critical_notified_to')->nullable();
                }
                if (! Schema::hasColumn('diagnostic_orders', 'critical_acknowledged_by')) {
                    $table->foreignId('critical_acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('diagnostic_orders', 'critical_acknowledged_at')) {
                    $table->timestamp('critical_acknowledged_at')->nullable();
                }
                if (! Schema::hasColumn('diagnostic_orders', 'critical_sla_minutes')) {
                    $table->unsignedInteger('critical_sla_minutes')->nullable();
                }
                if (! Schema::hasColumn('diagnostic_orders', 'lis_external_id')) {
                    $table->string('lis_external_id', 100)->nullable();
                }
                if (! Schema::hasColumn('diagnostic_orders', 'dicom_study_uid')) {
                    $table->string('dicom_study_uid', 128)->nullable();
                }
                if (! Schema::hasColumn('diagnostic_orders', 'pacs_viewer_url')) {
                    $table->string('pacs_viewer_url', 500)->nullable();
                }
            });
        }

        if (Schema::hasTable('medication_administrations')) {
            Schema::table('medication_administrations', function (Blueprint $table) {
                if (! Schema::hasColumn('medication_administrations', 'patient_barcode_scanned')) {
                    $table->boolean('patient_barcode_scanned')->default(false);
                }
                if (! Schema::hasColumn('medication_administrations', 'medicine_barcode_scanned')) {
                    $table->boolean('medicine_barcode_scanned')->default(false);
                }
                if (! Schema::hasColumn('medication_administrations', 'verified_five_rights')) {
                    $table->boolean('verified_five_rights')->default(false);
                }
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'two_factor_secret')) {
                    $table->text('two_factor_secret')->nullable();
                }
                if (! Schema::hasColumn('users', 'two_factor_recovery_codes')) {
                    $table->text('two_factor_recovery_codes')->nullable();
                }
                if (! Schema::hasColumn('users', 'two_factor_confirmed_at')) {
                    $table->timestamp('two_factor_confirmed_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('audit_logs')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                if (! Schema::hasColumn('audit_logs', 'prev_hash')) {
                    $table->string('prev_hash', 64)->nullable();
                }
                if (! Schema::hasColumn('audit_logs', 'row_hash')) {
                    $table->string('row_hash', 64)->nullable()->index();
                }
            });
        }

        if (! Schema::hasTable('break_glass_accesses')) {
            Schema::create('break_glass_accesses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
                $table->foreignId('visit_id')->nullable()->constrained('visits')->nullOnDelete();
                $table->string('emergency_reason', 500);
                $table->timestamp('granted_at');
                $table->timestamp('expires_at')->index();
                $table->timestamp('revoked_at')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('review_notes')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('patient_consents')) {
            Schema::create('patient_consents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
                $table->string('consent_type', 40)->index();
                $table->string('status', 20)->default('GRANTED')->index();
                $table->timestamp('granted_at');
                $table->timestamp('revoked_at')->nullable();
                $table->date('retention_until');
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_consents');
        Schema::dropIfExists('break_glass_accesses');
        Schema::dropIfExists('sbar_handovers');
    }
};
