<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('integration_sync_logs') && ! Schema::hasColumn('integration_sync_logs', 'retry_payload')) {
            Schema::table('integration_sync_logs', function (Blueprint $table) {
                $table->longText('retry_payload')->nullable()->after('payload_summary');
            });
        }

        if (! Schema::hasTable('document_sequences')) {
            Schema::create('document_sequences', function (Blueprint $table) {
                $table->id();
                $table->string('prefix', 40)->unique();
                $table->unsignedBigInteger('last_number')->default(0);
                $table->timestamps();
            });
        }

        Schema::table('journal_lines', function (Blueprint $table) {
            $table->index('journal_id', 'idx_journal_lines_journal_id');
            $table->index('account_id', 'idx_journal_lines_account_id');
        });

        Schema::table('prescription_items', function (Blueprint $table) {
            $table->index('prescription_id', 'idx_prescription_items_rx_id');
            $table->index('medicine_id', 'idx_prescription_items_med_id');
        });

        Schema::table('bed_transfers', function (Blueprint $table) {
            $table->index('inpatient_admission_id', 'idx_bed_transfers_adm_id');
            $table->index('from_bed_id', 'idx_bed_transfers_from_bed_id');
            $table->index('to_bed_id', 'idx_bed_transfers_to_bed_id');
        });

        Schema::table('medical_record_addendums', function (Blueprint $table) {
            $table->index('medical_record_id', 'idx_rme_addendums_record_id');
        });

        Schema::table('payment_proofs', function (Blueprint $table) {
            $table->index('user_id', 'idx_payment_proofs_user_id');
            $table->index('status', 'idx_payment_proofs_status');
        });
    }

    public function down(): void
    {
        Schema::table('payment_proofs', function (Blueprint $table) {
            $table->dropIndex('idx_payment_proofs_user_id');
            $table->dropIndex('idx_payment_proofs_status');
        });

        Schema::table('medical_record_addendums', function (Blueprint $table) {
            $table->dropIndex('idx_rme_addendums_record_id');
        });

        Schema::table('bed_transfers', function (Blueprint $table) {
            $table->dropIndex('idx_bed_transfers_adm_id');
            $table->dropIndex('idx_bed_transfers_from_bed_id');
            $table->dropIndex('idx_bed_transfers_to_bed_id');
        });

        Schema::table('prescription_items', function (Blueprint $table) {
            $table->dropIndex('idx_prescription_items_rx_id');
            $table->dropIndex('idx_prescription_items_med_id');
        });

        Schema::table('journal_lines', function (Blueprint $table) {
            $table->dropIndex('idx_journal_lines_journal_id');
            $table->dropIndex('idx_journal_lines_account_id');
        });

        Schema::dropIfExists('document_sequences');

        if (Schema::hasTable('integration_sync_logs') && Schema::hasColumn('integration_sync_logs', 'retry_payload')) {
            Schema::table('integration_sync_logs', function (Blueprint $table) {
                $table->dropColumn('retry_payload');
            });
        }
    }
};
