<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cover_letters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_offer_id')->constrained()->cascadeOnDelete();
            $table->string('status');
            $table->string('agent')->nullable();
            $table->string('language', 80)->nullable();
            $table->text('body')->nullable();
            $table->string('error')->nullable();
            $table->timestamps();

            $table->index(['job_offer_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cover_letters');
    }
};
