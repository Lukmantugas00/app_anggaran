<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rincian anggaran (FASE 4, disetujui pengguna 2026-11-30):
 * satu entri anggaran memiliki banyak baris rincian. jumlah = volume × harga_satuan
 * dihitung server; total jumlah menjadi rapbd_subkegiatan entri tersebut.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_entry_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_entry_id')->constrained('budget_entries')->cascadeOnDelete();
            $table->unsignedSmallInteger('urutan');
            $table->string('uraian', 500);
            $table->decimal('volume', 15, 2);
            $table->string('satuan', 50);
            $table->unsignedBigInteger('harga_satuan');
            $table->unsignedBigInteger('jumlah');
            $table->text('keterangan')->nullable();
            $table->timestamps();

            $table->index(['budget_entry_id', 'urutan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_entry_details');
    }
};
