<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FASE 5 verifikasi: waktu pengajuan (untuk filter tanggal) dan penanda pemeriksaan
 * dimulai (untuk notifikasi "diterima untuk diperiksa"). Tidak menambah status baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budget_entries', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable()->after('status');
            $table->foreignId('review_started_by')->nullable()->after('submitted_at')->constrained('users')->nullOnDelete();
            $table->timestamp('review_started_at')->nullable()->after('review_started_by');
            $table->index('submitted_at');
        });
    }

    public function down(): void
    {
        Schema::table('budget_entries', function (Blueprint $table) {
            $table->dropIndex(['submitted_at']);
            $table->dropConstrainedForeignId('review_started_by');
            $table->dropColumn(['submitted_at', 'review_started_at']);
        });
    }
};
