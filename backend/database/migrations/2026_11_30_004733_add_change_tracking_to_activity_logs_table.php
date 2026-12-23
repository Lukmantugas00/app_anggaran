<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit trail FASE 4: menyimpan data sebelum/sesudah perubahan dan catatan perubahan.
 * Kolom baru bersifat nullable; log lama tetap valid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->json('old_values')->nullable()->after('target_route');
            $table->json('new_values')->nullable()->after('old_values');
            $table->text('notes')->nullable()->after('new_values');
            $table->index(['module', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropIndex(['module', 'record_id']);
            $table->dropColumn(['old_values', 'new_values', 'notes']);
        });
    }
};
