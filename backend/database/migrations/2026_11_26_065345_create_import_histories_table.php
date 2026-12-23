<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_histories', function (Blueprint $table) {
            $table->id();
            $table->string('file_name');
            $table->unsignedBigInteger('uploaded_by');
            $table->timestamp('uploaded_at');
            $table->unsignedInteger('total_rows');
            $table->unsignedInteger('valid_rows');
            $table->unsignedInteger('invalid_rows');
            $table->enum('status', ['Selesai', 'Dibatalkan', 'Sebagian'])->default('Selesai');
            $table->timestamps();
            $table->foreign('uploaded_by')->references('id')->on('users')->onDelete('restrict');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_histories');
    }
};
