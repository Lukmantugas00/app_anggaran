<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('nomor_urut');
            $table->string('tahun', 4);
            $table->unsignedBigInteger('opd_id');
            $table->unsignedBigInteger('prioritas_nasional_id');
            $table->unsignedBigInteger('prioritas_provinsi_id');
            $table->unsignedBigInteger('prioritas_kabupaten_id');
            $table->unsignedBigInteger('program_id');
            $table->unsignedBigInteger('indikator_program_id')->nullable();
            $table->unsignedBigInteger('kegiatan_id');
            $table->unsignedBigInteger('indikator_kegiatan_id')->nullable();
            $table->unsignedBigInteger('subkegiatan_id');
            $table->unsignedBigInteger('indikator_subkegiatan_id')->nullable();
            $table->bigInteger('kua_ppas_program');
            $table->bigInteger('kua_ppas_kegiatan');
            $table->bigInteger('kua_ppas_subkegiatan');
            $table->bigInteger('rapbd_program')->nullable();
            $table->bigInteger('rapbd_kegiatan')->nullable();
            $table->bigInteger('rapbd_subkegiatan')->nullable();
            $table->text('catatan_operator')->nullable();
            $table->text('catatan_verifikator')->nullable();
            $table->string('sumber_dana')->nullable();
            $table->string('pelaksana_opd')->nullable();
            $table->enum('status', ['Draft', 'Diajukan', 'Dikembalikan', 'Disetujui'])->default('Draft');
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['nomor_urut', 'tahun', 'opd_id']);
            $table->foreign('opd_id')->references('id')->on('opds')->onDelete('restrict');
            $table->foreign('prioritas_nasional_id')->references('id')->on('prioritas_nasional')->onDelete('restrict');
            $table->foreign('prioritas_provinsi_id')->references('id')->on('prioritas_provinsi')->onDelete('restrict');
            $table->foreign('prioritas_kabupaten_id')->references('id')->on('prioritas_kabupaten')->onDelete('restrict');
            $table->foreign('program_id')->references('id')->on('programs')->onDelete('restrict');
            $table->foreign('kegiatan_id')->references('id')->on('kegiatans')->onDelete('restrict');
            $table->foreign('subkegiatan_id')->references('id')->on('subkegiatans')->onDelete('restrict');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('restrict');
            $table->foreign('verified_by')->references('id')->on('users')->onDelete('restrict');
            $table->index(['status', 'tahun', 'opd_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_entries');
    }
};
