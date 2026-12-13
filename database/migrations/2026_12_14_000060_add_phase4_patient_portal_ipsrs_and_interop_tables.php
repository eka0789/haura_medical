<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('medical_equipments')) {
            Schema::create('medical_equipments', function (Blueprint $table) {
                $table->id();
                $table->string('asset_code', 40)->unique();
                $table->string('name');
                $table->string('category', 32)->index();
                $table->string('brand_model')->nullable();
                $table->string('serial_number')->nullable();
                $table->string('location_unit');
                $table->string('risk_level', 16)->default('MEDIUM');
                $table->string('status', 32)->default('OPERATIONAL')->index();
                $table->date('last_calibrated_at')->nullable();
                $table->date('next_calibration_due')->nullable()->index();
                $table->string('calibration_certificate_no')->nullable();
                $table->string('vendor_name')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('equipment_maintenance_logs')) {
            Schema::create('equipment_maintenance_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('medical_equipment_id')->constrained('medical_equipments')->cascadeOnDelete();
                $table->string('maintenance_type', 32);
                $table->date('performed_at');
                $table->string('performed_by');
                $table->string('result', 20)->default('PASS');
                $table->date('next_due_date')->nullable();
                $table->string('certificate_no')->nullable();
                $table->decimal('cost', 14, 2)->default(0);
                $table->text('notes')->nullable();
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('patient_portal_bookings')) {
            Schema::create('patient_portal_bookings', function (Blueprint $table) {
                $table->id();
                $table->string('booking_code', 32)->unique();
                $table->text('patient_name');
                $table->string('nik_hash', 64)->index();
                $table->text('phone');
                $table->date('birth_date');
                $table->foreignId('poliklinik_id')->constrained('polikliniks');
                $table->foreignId('doctor_id')->constrained('doctors');
                $table->string('insurer_type', 20);
                $table->text('bpjs_no')->nullable();
                $table->date('booking_date')->index();
                $table->string('queue_estimate', 20)->nullable();
                $table->string('status', 24)->default('CONFIRMED')->index();
                $table->foreignId('antrean_id')->nullable()->constrained('antreans')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('interop_messages')) {
            Schema::create('interop_messages', function (Blueprint $table) {
                $table->id();
                $table->string('protocol', 24)->index();
                $table->string('direction', 16);
                $table->string('message_type', 40);
                $table->string('external_ref', 100)->nullable()->index();
                $table->foreignId('diagnostic_order_id')->nullable()->constrained('diagnostic_orders')->nullOnDelete();
                $table->string('status', 20)->default('RECEIVED')->index();
                $table->longText('payload_redacted');
                $table->text('error_message')->nullable();
                $table->timestamp('processed_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('interop_messages');
        Schema::dropIfExists('patient_portal_bookings');
        Schema::dropIfExists('equipment_maintenance_logs');
        Schema::dropIfExists('medical_equipments');
    }
};
