<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('submission_periods', function (Blueprint $table) {
            $table->id();
            $table->string('tahap');
            $table->date('mulai');
            $table->date('selesai');
            $table->enum('status', ['Dibuka', 'Akan Datang', 'Ditutup'])->default('Akan Datang');
            $table->text('keterangan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_periods');
    }
};
