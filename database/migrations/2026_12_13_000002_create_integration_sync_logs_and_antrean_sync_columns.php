<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->string('target', 40)->index(); // SATUSEHAT, BPJS_VCLAIM, BPJS_ANTROL, BPJS_MR
            $table->string('resource_type', 80)->index();
            $table->string('local_reference_type', 120)->nullable();
            $table->string('local_reference_id', 80)->nullable();
            $table->string('external_id', 150)->nullable()->index();
            $table->string('status', 30)->default('pending')->index(); // pending, success, failed, reconciled
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('error_message')->nullable();
            $table->json('payload_summary')->nullable();
            $table->timestamp('last_attempted_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->index(['local_reference_type', 'local_reference_id']);
        });

        Schema::table('antreans', function (Blueprint $table) {
            $table->json('synced_tasks')->nullable()->after('task7_waktu');
        });
    }

    public function down(): void
    {
        Schema::table('antreans', function (Blueprint $table) {
            $table->dropColumn('synced_tasks');
        });

        Schema::dropIfExists('integration_sync_logs');
    }
};
