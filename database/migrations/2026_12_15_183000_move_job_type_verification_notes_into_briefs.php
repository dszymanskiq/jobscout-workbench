<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('job_types', 'verification_notes')) {
            return;
        }

        Schema::table('job_types', function (Blueprint $table): void {
            $table->mediumText('criteria')->nullable()->change();
        });

        DB::table('job_types')->whereNotNull('verification_notes')->select('id', 'criteria', 'verification_notes')
            ->eachById(function (object $type): void {
                $notes = trim($type->verification_notes);
                $criteria = $type->criteria;

                if ($notes !== '') {
                    $brief = rtrim($criteria ?? '');
                    $criteria = ($brief === '' ? '' : $brief."\n\n")."Checks for each listing\n".$notes;
                }

                DB::table('job_types')->where('id', $type->id)
                    ->update(['criteria' => $criteria, 'verification_notes' => null]);
            });

        Schema::table('job_types', function (Blueprint $table): void {
            $table->dropColumn('verification_notes');
        });
    }

    public function down(): void
    {
        Schema::table('job_types', function (Blueprint $table): void {
            $table->text('verification_notes')->nullable();
        });
    }
};
