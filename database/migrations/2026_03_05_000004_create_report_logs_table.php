<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_logs', function (Blueprint $table) {
            $table->id();
            $table->string('job_id')->nullable()->comment('Queue job ID or cron run identifier');
            $table->enum('type', ['google_sheets', 'email', 'webhook', 'csv'])->default('csv');
            $table->enum('status', ['pending', 'running', 'success', 'failed'])->default('pending');
            $table->unsignedInteger('records_exported')->default(0);
            $table->text('error_message')->nullable();
            $table->string('output_path')->nullable()->comment('Path for CSV exports');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['type', 'status']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_logs');
    }
};
