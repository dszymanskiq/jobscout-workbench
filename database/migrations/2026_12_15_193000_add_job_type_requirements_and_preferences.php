<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_types', function (Blueprint $table): void {
            $table->text('requirements')->nullable();
            $table->text('preferences')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('job_types', function (Blueprint $table): void {
            $table->dropColumn(['requirements', 'preferences']);
        });
    }
};
