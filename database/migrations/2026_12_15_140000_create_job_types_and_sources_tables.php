<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_types', function (Blueprint $table): void {
            $table->id();
            $table->string('starter_key')->nullable()->unique();
            $table->string('name');
            $table->string('kind');
            $table->text('criteria')->nullable();
            $table->text('inclusion_examples')->nullable();
            $table->text('exclusion_examples')->nullable();
            $table->text('location_rules')->nullable();
            $table->text('language_preferences')->nullable();
            $table->text('contract_preferences')->nullable();
            $table->text('verification_notes')->nullable();
            $table->boolean('allow_other_websites')->default(false);
            $table->unsignedBigInteger('sort_order')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('job_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_type_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('url', 2048);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_sources');
        Schema::dropIfExists('job_types');
    }
};
