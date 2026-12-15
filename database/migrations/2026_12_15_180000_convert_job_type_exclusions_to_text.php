<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->convertRules(function (array|string $rule): string {
            if (is_string($rule)) {
                return $rule;
            }

            return match ($rule['type']) {
                'custom' => $rule['text'],
                'onsite_days' => "Requires more than {$rule['max_days']} on-site days per week.",
            };
        });
    }

    public function down(): void
    {
        $this->convertRules(fn (array|string $rule): array => is_array($rule)
            ? $rule
            : ['type' => 'custom', 'text' => $rule]);
    }

    private function convertRules(Closure $convert): void
    {
        DB::table('job_types')->whereNotNull('exclusions')->select('id', 'exclusions')
            ->eachById(function (object $type) use ($convert): void {
                $original = json_decode($type->exclusions, associative: true, flags: JSON_THROW_ON_ERROR);
                $rules = array_map($convert, $original);

                if ($rules !== $original) {
                    DB::table('job_types')->where('id', $type->id)
                        ->update(['exclusions' => json_encode($rules, JSON_THROW_ON_ERROR)]);
                }
            });
    }
};
