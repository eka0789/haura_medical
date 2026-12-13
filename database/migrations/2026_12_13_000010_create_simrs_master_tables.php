<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('polikliniks', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('bpjs_code', 30)->nullable()->index();
            $table->string('name', 120);
            $table->string('floor', 40)->nullable();
            $table->string('room_label', 80)->nullable();
            $table->string('satusehat_location_id', 80)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poliklinik_id')->nullable()->constrained('polikliniks')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('code', 40)->unique();
            $table->string('bpjs_dpjp_code', 40)->nullable()->index();
            $table->string('name', 150);
            $table->string('specialization', 120)->nullable();
            $table->string('sip_number', 80)->nullable();
            $table->string('satusehat_practitioner_id', 80)->nullable();
            $table->string('practice_schedule', 80)->default('08:00-12:00');
            $table->unsignedInteger('daily_quota')->default(30);
            $table->decimal('consultation_fee', 15, 2)->default(100000);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->string('ward', 80); // Bangsal / Unit
            $table->string('care_class', 30); // VVIP, VIP, KELAS_1, KELAS_2, KELAS_3, ICU, HCU, IGD
            $table->string('floor', 40)->nullable();
            $table->decimal('daily_rate', 15, 2)->default(250000);
            $table->string('satusehat_location_id', 80)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('beds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('rooms')->cascadeOnDelete();
            $table->string('code', 40)->unique();
            $table->string('bed_number', 30);
            $table->string('status', 30)->default('AVAILABLE')->index(); // AVAILABLE, OCCUPIED, RESERVED, MAINTENANCE
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('tariffs', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 150);
            $table->string('category', 40)->index(); // ADMIN, DOCTOR, ACTION, LAB, RADIOLOGY, ROOM
            $table->string('icd9cm_code', 30)->nullable();
            $table->decimal('price', 15, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('insurers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique(); // UMUM, BPJS, ASURANSI_*
            $table->string('name', 120);
            $table->string('type', 30); // SELF_PAY, BPJS, PRIVATE_INSURANCE, CORPORATE
            $table->string('bpjs_payer_code', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 150);
            $table->string('phone', 40)->nullable();
            $table->string('email', 120)->nullable();
            $table->text('address')->nullable();
            $table->string('npwp', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('icd_codes', function (Blueprint $table) {
            $table->id();
            $table->string('system', 20)->index(); // ICD-10, ICD-9-CM
            $table->string('code', 30)->index();
            $table->string('description', 255);
            $table->string('description_id', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['system', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('icd_codes');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('insurers');
        Schema::dropIfExists('tariffs');
        Schema::dropIfExists('beds');
        Schema::dropIfExists('rooms');
        Schema::dropIfExists('doctors');
        Schema::dropIfExists('polikliniks');
    }
};
