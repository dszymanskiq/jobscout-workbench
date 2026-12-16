<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_offers', function (Blueprint $table): void {
            $table->text('cover_letter_body')->nullable();
            $table->uuid('cover_letter_version')->nullable();
            $table->uuid('cover_letter_attempt')->nullable();
            $table->string('cover_letter_status')->nullable();
            $table->string('cover_letter_error')->nullable();
            $table->timestamp('cover_letter_started_at')->nullable();
        });

        if (Schema::hasTable('cover_letters')) {
            $this->copyExistingDrafts();
        }
    }

    public function down(): void
    {
        Schema::table('job_offers', function (Blueprint $table): void {
            $table->dropColumn([
                'cover_letter_body', 'cover_letter_version', 'cover_letter_attempt',
                'cover_letter_status', 'cover_letter_error', 'cover_letter_started_at',
            ]);
        });
    }

    private function copyExistingDrafts(): void
    {
        DB::table('cover_letters')->select('job_offer_id')->distinct()->orderBy('job_offer_id')->chunk(100, function ($offers): void {
            foreach ($offers as $offer) {
                $letters = DB::table('cover_letters')->where('job_offer_id', $offer->job_offer_id)->latest('id');
                $latest = (clone $letters)->first();
                $saved = $latest->status === 'ready' ? $latest : $letters->where('status', 'ready')->first();
                $interrupted = in_array($latest->status, ['queued', 'running'], true);

                DB::table('job_offers')->where('id', $offer->job_offer_id)->update([
                    'cover_letter_body' => $saved?->body,
                    'cover_letter_version' => $saved ? (string) Str::uuid() : null,
                    'cover_letter_status' => $interrupted ? 'failed' : $latest->status,
                    'cover_letter_error' => $interrupted ? 'Cover letter generation was interrupted. Try generating it again.' : $latest->error,
                ]);
            }
        });
    }
};
