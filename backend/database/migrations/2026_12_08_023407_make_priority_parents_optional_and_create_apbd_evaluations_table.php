<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Priorities may stand alone (APBD 2027 lists have no parent relations).
        Schema::table('prioritas_provinsi', function (Blueprint $table) {
            $table->unsignedBigInteger('prioritas_nasional_id')->nullable()->change();
        });
        Schema::table('prioritas_kabupaten', function (Blueprint $table) {
            $table->unsignedBigInteger('prioritas_provinsi_id')->nullable()->change();
        });

        Schema::create('apbd_evaluations', function (Blueprint $table) {
            $table->id();
            $table->string('tahun', 4)->unique();
            $table->string('daerah')->nullable();
            $table->unsignedBigInteger('total_belanja')->nullable();
            $table->json('pagu_prioritas')->nullable();
            $table->json('kesesuaian')->nullable();
            $table->json('tahapan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('apbd_evaluations');
    }
};
