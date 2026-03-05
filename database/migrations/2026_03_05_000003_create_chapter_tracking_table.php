<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chapter_tracking', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_id')
                  ->references('id')->on('course_registrations')
                  ->cascadeOnDelete();

            $table->unsignedTinyInteger('chapter_index')->comment('0-based chapter number');
            $table->string('chapter_identifier')->comment('SCO identifier or chapter-1, chapter-2 ...');
            $table->string('lesson_status')->default('not attempted');
            $table->unsignedInteger('seconds_spent')->default(0);
            $table->string('scorm_location')->nullable()->comment('cmi.location bookmark');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['registration_id', 'chapter_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chapter_tracking');
    }
};
