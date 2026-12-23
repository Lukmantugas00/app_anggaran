<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FASE 5: import diproses di server. Riwayat menyimpan OPD, tahun, referensi berkas
 * (disimpan di storage privat, bukan direktori publik), jumlah usulan, dan status proses.
 * Status lama (Selesai/Dibatalkan/Sebagian) tetap valid; status baru: Pratinjau, Gagal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_histories', function (Blueprint $table) {
            $table->string('status', 20)->default('Pratinjau')->change();
            $table->foreignId('opd_id')->nullable()->after('uploaded_by')->constrained('opds')->nullOnDelete();
            $table->string('tahun', 4)->nullable()->after('opd_id');
            $table->string('file_path')->nullable()->after('file_name');
            $table->string('file_hash', 64)->nullable()->after('file_path');
            $table->unsignedInteger('file_size')->nullable()->after('file_hash');
            $table->unsignedInteger('total_usulan')->default(0)->after('invalid_rows');
            $table->unsignedInteger('imported_usulan')->default(0)->after('total_usulan');
            $table->text('failure_reason')->nullable()->after('status');
            $table->timestamp('confirmed_at')->nullable()->after('uploaded_at');
            $table->index(['uploaded_by', 'status']);
            $table->index(['opd_id', 'tahun']);
        });
    }

    public function down(): void
    {
        Schema::table('import_histories', function (Blueprint $table) {
            $table->dropIndex(['uploaded_by', 'status']);
            $table->dropIndex(['opd_id', 'tahun']);
            $table->dropConstrainedForeignId('opd_id');
            $table->dropColumn([
                'tahun', 'file_path', 'file_hash', 'file_size', 'total_usulan',
                'imported_usulan', 'failure_reason', 'confirmed_at',
            ]);
        });
    }
};
