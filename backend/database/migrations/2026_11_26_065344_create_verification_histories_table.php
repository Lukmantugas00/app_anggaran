<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verification_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('budget_entry_id');
            $table->unsignedBigInteger('verifier_id');
            $table->enum('decision', ['Disetujui', 'Dikembalikan']);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->foreign('budget_entry_id')->references('id')->on('budget_entries')->onDelete('cascade');
            $table->foreign('verifier_id')->references('id')->on('users')->onDelete('restrict');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_histories');
    }
};
