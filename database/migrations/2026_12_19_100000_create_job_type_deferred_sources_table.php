<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_type_deferred_sources', function (Blueprint $table): void {
            $table->foreignId('job_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_source_id')->constrained()->cascadeOnDelete();
            $table->string('starting_url', 2048);
            $table->primary(['job_type_id', 'job_source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_type_deferred_sources');
    }
};
