<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('agent');
            $table->string('agent_profile')->nullable();
            $table->string('agent_model')->nullable();
            $table->unsignedInteger('max_results')->default(10);
            $table->text('search_languages')->nullable();
            $table->text('contract_preferences')->nullable();
            $table->mediumText('candidate_facts')->nullable();
            $table->text('letter_style')->nullable();
            $table->text('candidate_name')->nullable();
            $table->text('candidate_contact')->nullable();
            $table->text('letter_branding')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_settings');
    }
};
