<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_learners', function (Blueprint $table) {
            $table->id();
            $table->string('guest_id')->unique()->comment('UUID v4 prefixed with guest-');
            $table->string('session_token', 64)->unique()->comment('Short-lived token used to authorise launch');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();

            $table->index('session_token');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_learners');
    }
};
