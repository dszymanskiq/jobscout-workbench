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
            $table->string('name');
            $table->mediumText('criteria')->nullable();
            $table->text('location_rules')->nullable();
            $table->boolean('allow_other_websites')->default(false);
            $table->unsignedBigInteger('sort_order')->nullable();
            $table->json('exclusions')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_types');
    }
};
