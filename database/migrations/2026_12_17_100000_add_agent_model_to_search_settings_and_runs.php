<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['search_settings', 'job_search_runs'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->string('agent_model')->nullable()->after('agent');
            });
        }
    }

    public function down(): void
    {
        foreach (['search_settings', 'job_search_runs'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn('agent_model');
            });
        }
    }
};
