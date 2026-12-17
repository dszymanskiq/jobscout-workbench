<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_application_events', function (Blueprint $table): void {
            $table->string('proposed_rate')->nullable();
            $table->text('notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('job_application_events', function (Blueprint $table): void {
            $table->dropColumn(['proposed_rate', 'notes']);
        });
    }
};
