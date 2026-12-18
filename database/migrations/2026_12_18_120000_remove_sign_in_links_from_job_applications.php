<?php

use App\Support\JobListingUrl;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $offers = DB::table('job_offers')
            ->whereNotNull('evidence->application->url')
            ->select(['id', 'evidence->application->url as application_url', 'evidence->application->status as application_status'])
            ->lazyById();

        foreach ($offers as $offer) {
            if (is_string($offer->application_url) && JobListingUrl::isGatedApplication($offer->application_url, $offer->application_status)) {
                DB::table('job_offers')->where('id', $offer->id)
                    ->where('evidence->application->url', $offer->application_url)
                    ->update([
                        'evidence->application->url' => null,
                        'evidence->application->status' => 'sign_in_required',
                    ]);
            }
        }
    }

    public function down(): void
    {
        // Discarded sign-in links are not restored on rollback.
    }
};
