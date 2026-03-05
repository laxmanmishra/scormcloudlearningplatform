<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guest_learner_id')->constrained('guest_learners')->cascadeOnDelete();
            $table->string('registration_id')->unique()->comment('SCORM Cloud registration ID');
            $table->string('course_id')->comment('SCORM Cloud course ID');
            $table->string('launch_url', 2048)->nullable()->comment('Last generated launch URL');
            $table->timestamp('launch_url_expires_at')->nullable();

            // Completion tracking (synced from SCORM Cloud)
            $table->enum('completion_status', ['unknown', 'incomplete', 'completed', 'passed', 'failed'])
                  ->default('unknown');
            $table->unsignedTinyInteger('score')->nullable()->comment('0-100');
            $table->unsignedInteger('total_seconds_tracked')->default(0);

            $table->timestamp('completed_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->index(['course_id', 'completion_status']);
            $table->index('last_synced_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_registrations');
    }
};
