<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $headings = [
            'requirements' => 'Requirements',
            'preferences' => 'Preferences',
            'inclusion_examples' => 'Examples to include',
        ];
        $columns = array_keys($headings);

        if (! Schema::hasColumns('job_types', $columns)) {
            return;
        }

        DB::table('job_types')->where(fn (Builder $query) => $query
            ->whereNotNull('requirements')->orWhereNotNull('preferences')->orWhereNotNull('inclusion_examples'))
            ->select('id', 'criteria', ...$columns)
            ->eachById(function (object $type) use ($headings, $columns): void {
                $description = rtrim($type->criteria ?? '');
                $sections = $description === '' ? [] : [$description];

                foreach ($headings as $column => $heading) {
                    $value = trim($type->{$column} ?? '');

                    if ($value !== '') {
                        $sections[] = $heading."\n".$value;
                    }
                }

                DB::table('job_types')->where('id', $type->id)->update([
                    'criteria' => $sections === [] ? null : implode("\n\n", $sections),
                    ...array_fill_keys($columns, null),
                ]);
            });

        Schema::table('job_types', function (Blueprint $table) use ($columns): void {
            $table->dropColumn($columns);
        });
    }

    public function down(): void
    {
        Schema::table('job_types', function (Blueprint $table): void {
            $table->text('requirements')->nullable();
            $table->text('preferences')->nullable();
            $table->text('inclusion_examples')->nullable();
        });
    }
};
