<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subkegiatans', function (Blueprint $table) {
            $table->id();
            $table->string('kode');
            $table->string('nama');
            $table->unsignedBigInteger('kegiatan_id');
            $table->string('satuan_default')->nullable();
            $table->string('tahun', 4);
            $table->enum('status', ['Aktif', 'Nonaktif'])->default('Aktif');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['kode', 'tahun']);
            $table->foreign('kegiatan_id')->references('id')->on('kegiatans')->onDelete('restrict');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subkegiatans');
    }
};
