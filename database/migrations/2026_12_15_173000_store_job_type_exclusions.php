<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('job_types', 'exclusions')) {
            Schema::table('job_types', function (Blueprint $table): void {
                $table->json('exclusions')->nullable();
            });
        }

        if (! Schema::hasColumn('job_types', 'exclusion_examples')) {
            return;
        }

        DB::table('job_types')->whereNotNull('exclusion_examples')->whereNull('exclusions')
            ->select('id', 'exclusion_examples')->eachById(function (object $type): void {
                $lines = preg_split('/\R/u', $type->exclusion_examples) ?: [];
                $rules = [];

                foreach ($lines as $line) {
                    if (trim($line) !== '') {
                        $rules[] = ['type' => 'custom', 'text' => trim($line)];
                    }
                }

                DB::table('job_types')->where('id', $type->id)->whereNull('exclusions')
                    ->update(['exclusions' => json_encode($rules, JSON_THROW_ON_ERROR)]);
            });

        Schema::table('job_types', function (Blueprint $table): void {
            $table->dropColumn('exclusion_examples');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('job_types', 'exclusion_examples')) {
            Schema::table('job_types', function (Blueprint $table): void {
                $table->longText('exclusion_examples')->nullable();
            });
        }

        if (! Schema::hasColumn('job_types', 'exclusions')) {
            return;
        }

        DB::table('job_types')->whereNotNull('exclusions')->whereNull('exclusion_examples')
            ->select('id', 'exclusions')->eachById(function (object $type): void {
                $rules = json_decode($type->exclusions, associative: true, flags: JSON_THROW_ON_ERROR);
                $lines = array_map(fn (array $rule): string => $rule['type'] === 'onsite_days'
                    ? "Requires more than {$rule['max_days']} on-site days per week."
                    : $rule['text'], $rules);

                DB::table('job_types')->where('id', $type->id)->whereNull('exclusion_examples')
                    ->update(['exclusion_examples' => implode("\n", $lines)]);
            });

        Schema::table('job_types', function (Blueprint $table): void {
            $table->dropColumn('exclusions');
        });
    }
};
