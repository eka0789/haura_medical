<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('diagnostic_orders')) {
            Schema::create('diagnostic_orders', function (Blueprint $table) {
                $table->id();
                $table->string('order_no', 40)->unique();
                $table->foreignId('visit_id')->constrained('visits')->restrictOnDelete();
                $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
                $table->foreignId('ordered_by')->constrained('users')->restrictOnDelete();
                $table->string('order_type', 20); // LAB, RADIOLOGY
                $table->string('priority', 20)->default('ROUTINE'); // ROUTINE, URGENT, STAT
                $table->string('status', 20)->default('ORDERED'); // ORDERED, IN_PROGRESS, COMPLETED, VERIFIED, CANCELLED
                $table->foreignId('tariff_id')->nullable()->constrained('tariffs')->nullOnDelete();
                $table->string('test_name', 180);
                $table->text('clinical_notes')->nullable();
                $table->text('result_summary')->nullable();
                $table->json('result_items')->nullable();
                $table->boolean('is_critical')->default(false)->index();
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->string('satusehat_service_request_id', 80)->nullable();
                $table->string('satusehat_diagnostic_report_id', 80)->nullable();
                $table->timestamps();

                $table->index(['order_type', 'status']);
                $table->index(['visit_id', 'order_type']);
            });
        }

        if (! Schema::hasTable('cppt_notes')) {
            Schema::create('cppt_notes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('visit_id')->constrained('visits')->restrictOnDelete();
                $table->foreignId('inpatient_admission_id')->nullable()->constrained('inpatient_admissions')->nullOnDelete();
                $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
                $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
                $table->string('profession', 30); // DOKTER, PERAWAT, APOTEKER, GIZI, FISIOTERAPI
                $table->text('subjective')->nullable();
                $table->text('objective')->nullable();
                $table->text('assessment')->nullable();
                $table->text('plan')->nullable();
                $table->text('instruction')->nullable();
                $table->foreignId('verified_by_dpjp_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->timestamps();

                $table->index(['visit_id', 'created_at']);
                $table->index(['inpatient_admission_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('medication_administrations')) {
            Schema::create('medication_administrations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('inpatient_admission_id')->constrained('inpatient_admissions')->cascadeOnDelete();
                $table->foreignId('visit_id')->constrained('visits')->restrictOnDelete();
                $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
                $table->foreignId('prescription_id')->nullable()->constrained('prescriptions')->nullOnDelete();
                $table->string('medicine_name', 180);
                $table->string('dose', 80);
                $table->string('route', 30)->default('ORAL');
                $table->timestamp('scheduled_at')->nullable();
                $table->timestamp('administered_at');
                $table->string('status', 20)->default('GIVEN'); // GIVEN, HELD, REFUSED
                $table->foreignId('administered_by')->constrained('users')->restrictOnDelete();
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['inpatient_admission_id', 'administered_at']);
            });
        }

        Schema::table('inpatient_admissions', function (Blueprint $table) {
            if (! Schema::hasColumn('inpatient_admissions', 'last_room_billed_date')) {
                $table->date('last_room_billed_date')->nullable()->after('admitted_at');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'is_active')) {
                $table->boolean('is_active')->default(true)->index()->after('password');
            }
            if (! Schema::hasColumn('users', 'employee_id')) {
                $table->string('employee_id', 40)->nullable()->unique()->after('is_active');
            }
            if (! Schema::hasColumn('users', 'unit')) {
                $table->string('unit', 80)->nullable()->after('employee_id');
            }
            if (! Schema::hasColumn('users', 'must_change_password')) {
                $table->boolean('must_change_password')->default(false)->after('unit');
            }
        });

        $existingIndexes = collect(Schema::getIndexes('patients'))->pluck('name')->all();

        Schema::table('patients', function (Blueprint $table) use ($existingIndexes) {
            if (in_array('patients_nik_unique', $existingIndexes, true)) {
                $table->dropUnique('patients_nik_unique');
            }
            if (in_array('patients_bpjs_no_index', $existingIndexes, true)) {
                $table->dropIndex('patients_bpjs_no_index');
            }
            if (! Schema::hasColumn('patients', 'nik_hash')) {
                $table->string('nik_hash', 64)->nullable()->unique()->after('nik');
            }
            if (! Schema::hasColumn('patients', 'bpjs_hash')) {
                $table->string('bpjs_hash', 64)->nullable()->index()->after('bpjs_no');
            }
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->text('nik')->nullable()->change();
            $table->text('bpjs_no')->nullable()->change();
            $table->text('phone')->nullable()->change();
            $table->text('emergency_contact_phone')->nullable()->change();
        });

        // Safely backfill HMAC blind indexes & encrypt any legacy plaintext patient rows
        $key = (string) config('app.key');
        DB::table('patients')->orderBy('id')->chunkById(100, function ($rows) use ($key) {
            foreach ($rows as $row) {
                $updates = [];

                foreach (['nik' => 'nik_hash', 'bpjs_no' => 'bpjs_hash'] as $col => $hashCol) {
                    $raw = $row->{$col};
                    if ($raw !== null && $raw !== '') {
                        $plain = $this->tryDecrypt($raw);
                        if ($plain === null) {
                            $plain = (string) $raw;
                            $updates[$col] = Crypt::encryptString($plain);
                        }
                        if (empty($row->{$hashCol})) {
                            $updates[$hashCol] = hash_hmac('sha256', strtolower(trim($plain)), $key);
                        }
                    }
                }

                foreach (['phone', 'address', 'emergency_contact_phone'] as $col) {
                    $raw = $row->{$col};
                    if ($raw !== null && $raw !== '' && $this->tryDecrypt($raw) === null) {
                        $updates[$col] = Crypt::encryptString((string) $raw);
                    }
                }

                if ($updates !== []) {
                    DB::table('patients')->where('id', $row->id)->update($updates);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medication_administrations');
        Schema::dropIfExists('cppt_notes');
        Schema::dropIfExists('diagnostic_orders');

        Schema::table('inpatient_admissions', function (Blueprint $table) {
            if (Schema::hasColumn('inpatient_admissions', 'last_room_billed_date')) {
                $table->dropColumn('last_room_billed_date');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            $cols = array_values(array_filter([
                Schema::hasColumn('users', 'must_change_password') ? 'must_change_password' : null,
                Schema::hasColumn('users', 'unit') ? 'unit' : null,
                Schema::hasColumn('users', 'employee_id') ? 'employee_id' : null,
                Schema::hasColumn('users', 'is_active') ? 'is_active' : null,
            ]));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        $existingIndexes = collect(Schema::getIndexes('patients'))->pluck('name')->all();
        Schema::table('patients', function (Blueprint $table) use ($existingIndexes) {
            if (in_array('patients_nik_hash_unique', $existingIndexes, true)) {
                $table->dropUnique('patients_nik_hash_unique');
            }
            if (in_array('patients_bpjs_hash_index', $existingIndexes, true)) {
                $table->dropIndex('patients_bpjs_hash_index');
            }
            $cols = array_values(array_filter([
                Schema::hasColumn('patients', 'nik_hash') ? 'nik_hash' : null,
                Schema::hasColumn('patients', 'bpjs_hash') ? 'bpjs_hash' : null,
            ]));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }

    private function tryDecrypt(string $value): ?string
    {
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return null;
        }
    }
};
