<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_sources', function (Blueprint $table): void {
            $table->text('search_instructions')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('job_sources', function (Blueprint $table): void {
            $table->dropColumn('search_instructions');
        });
    }
};
