<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programs', function (Blueprint $table) {
            $table->id();
            $table->string('kode');
            $table->string('nama');
            $table->string('urusan')->nullable();
            $table->unsignedBigInteger('opd_id')->nullable();
            $table->string('tahun', 4);
            $table->enum('status', ['Aktif', 'Nonaktif'])->default('Aktif');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['kode', 'tahun']);
            $table->foreign('opd_id')->references('id')->on('opds')->onDelete('restrict');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('programs');
    }
};
