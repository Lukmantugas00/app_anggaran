<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prioritas_kabupaten', function (Blueprint $table) {
            $table->id();
            $table->string('kode');
            $table->string('nama');
            $table->text('deskripsi')->nullable();
            $table->string('tahun', 4);
            $table->unsignedBigInteger('prioritas_provinsi_id');
            $table->enum('status', ['Aktif', 'Nonaktif'])->default('Aktif');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['kode', 'tahun']);
            $table->foreign('prioritas_provinsi_id')->references('id')->on('prioritas_provinsi')->onDelete('restrict');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prioritas_kabupaten');
    }
};
