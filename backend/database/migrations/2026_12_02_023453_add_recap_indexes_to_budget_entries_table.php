<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FASE 6: indexes for recapitulation queries, which always filter by year and usually by
 * status, then group by OPD / prioritas / program. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budget_entries', function (Blueprint $table) {
            $table->index(['tahun', 'status', 'opd_id'], 'budget_entries_recap_tahun_status_opd');
            $table->index(['tahun', 'opd_id', 'subkegiatan_id'], 'budget_entries_recap_tahun_opd_sub');
        });
    }

    public function down(): void
    {
        Schema::table('budget_entries', function (Blueprint $table) {
            $table->dropIndex('budget_entries_recap_tahun_status_opd');
            $table->dropIndex('budget_entries_recap_tahun_opd_sub');
        });
    }
};
