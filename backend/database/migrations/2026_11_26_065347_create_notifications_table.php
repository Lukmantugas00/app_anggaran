<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('title');
            $table->text('message');
            $table->timestamp('timestamp')->useCurrent();
            $table->timestamp('read_at')->nullable();
            $table->string('target_route')->nullable();
            $table->string('record_id')->nullable();
            $table->unsignedInteger('record_number')->nullable();
            $table->string('status_change')->nullable();
            $table->string('actor_name')->nullable();
            $table->enum('type', ['info', 'warning', 'success', 'danger'])->default('info');
            $table->timestamps();
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
