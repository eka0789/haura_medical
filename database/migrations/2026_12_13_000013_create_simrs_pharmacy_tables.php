<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('kfa_code', 40)->nullable()->index();
            $table->string('name', 150)->index();
            $table->string('category', 60)->default('OBAT'); // OBAT, ALKES, VAKSIN, NARKOTIKA
            $table->string('unit', 30)->default('TABLET');
            $table->boolean('is_formularium')->default(true);
            $table->json('allergen_tags')->nullable();
            $table->unsignedInteger('min_stock')->default(20);
            $table->decimal('cost_price', 15, 2)->default(0);
            $table->decimal('sell_price', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('medicine_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medicine_id')->constrained('medicines')->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->string('batch_no', 60);
            $table->date('expired_date')->index();
            $table->unsignedInteger('stock_qty')->default(0);
            $table->decimal('cost_price', 15, 2)->default(0);
            $table->string('warehouse', 40)->default('DEPO_FARMASI'); // GUDANG_UTAMA, DEPO_FARMASI, DEPO_IGD
            $table->timestamps();

            $table->unique(['medicine_id', 'batch_no', 'warehouse']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medicine_id')->constrained('medicines')->restrictOnDelete();
            $table->foreignId('medicine_batch_id')->constrained('medicine_batches')->restrictOnDelete();
            $table->string('movement_type', 30)->index(); // IN, OUT, DISPENSE, RETURN, OPNAME, TRANSFER
            $table->integer('qty_delta');
            $table->unsignedInteger('balance_after');
            $table->string('reference_type', 60)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('prescriptions', function (Blueprint $table) {
            $table->id();
            $table->string('prescription_no', 40)->unique();
            $table->foreignId('visit_id')->constrained('visits')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained('doctors')->nullOnDelete();
            $table->string('status', 30)->default('ORDERED')->index(); // ORDERED, DISPENSED, RETURNED, CANCELLED
            $table->string('allergy_override_reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('dispensed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dispensed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('prescription_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prescription_id')->constrained('prescriptions')->cascadeOnDelete();
            $table->foreignId('medicine_id')->constrained('medicines')->restrictOnDelete();
            $table->unsignedInteger('qty');
            $table->unsignedInteger('dispensed_qty')->default(0);
            $table->string('dosage', 120)->default('3x1 sehari');
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_items');
        Schema::dropIfExists('prescriptions');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('medicine_batches');
        Schema::dropIfExists('medicines');
    }
};
