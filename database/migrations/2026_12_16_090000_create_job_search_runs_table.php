<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_search_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('agent');
            $table->unsignedInteger('max_results');
            $table->json('profile');
            $table->json('sources');
            $table->string('status')->default('queued');
            $table->string('finish_reason')->nullable();
            $table->json('coverage')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['job_type_id', 'status']);
            $table->index(['job_type_id', 'finished_at']);
        });

        Schema::create('job_offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('job_search_run_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->string('employer');
            $table->string('listing_url', 2048);
            $table->char('url_hash', 64)->unique();
            $table->char('source_identity', 64)->nullable()->unique();
            $table->char('posting_fingerprint', 64)->unique();
            $table->json('evidence');
            $table->timestamp('admitted_at');
            $table->index(['job_type_id', 'admitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_offers');
        Schema::dropIfExists('job_search_runs');
    }
};
