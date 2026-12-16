<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_offers', function (Blueprint $table): void {
            $table->dropUnique(['source_identity']);
            $table->dropUnique(['posting_fingerprint']);
            $table->dropColumn(['source_identity', 'posting_fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::table('job_offers', function (Blueprint $table): void {
            $table->char('source_identity', 64)->nullable()->unique();
            $table->char('posting_fingerprint', 64)->nullable()->unique();
        });
    }
};
