<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('indikators', function (Blueprint $table) {
            $table->id();
            $table->string('kode');
            $table->enum('tingkat', ['Prioritas Nasional', 'Prioritas Provinsi', 'Prioritas Kabupaten', 'Program', 'Kegiatan', 'Subkegiatan']);
            $table->unsignedBigInteger('referensi_id')->nullable();
            $table->string('nama');
            $table->string('target')->nullable();
            $table->string('satuan')->nullable();
            $table->string('tahun', 4);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['kode', 'tahun']);
            $table->index(['tingkat', 'referensi_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('indikators');
    }
};
