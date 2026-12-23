<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Detail per baris Excel (rancangan FASE 1 §6 `import_rows`): data mentah, hasil validasi,
 * dan entri anggaran yang terbentuk. Dipakai untuk "Detail kesalahan" & laporan kesalahan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_history_id')->constrained('import_histories')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->string('no_usulan', 50)->nullable();
            $table->json('raw_data');
            $table->string('status', 10); // valid | invalid
            $table->json('errors')->nullable();
            $table->foreignId('budget_entry_id')->nullable()->constrained('budget_entries')->nullOnDelete();
            $table->timestamps();

            $table->index(['import_history_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_rows');
    }
};
