<?php

namespace App\Http\Controllers;

use App\Enums\JobOfferStatus;
use App\Http\Requests\UpdateJobApplicationRequest;
use App\Models\JobOffer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class JobApplicationController extends Controller
{
    public function update(UpdateJobApplicationRequest $request, JobOffer $jobOffer): RedirectResponse
    {
        $sent = $request->boolean('sent');
        $status = $request->validated('status');
        $details = $request->safe()->only(['proposed_rate', 'notes']);

        DB::transaction(function () use ($jobOffer, $sent, $status, $details): void {
            $offer = JobOffer::lockForUpdate()->findOrFail($jobOffer->id);

            if (($offer->latestApplicationEvent?->sent ?? false) !== $sent) {
                $offer->applicationEvents()->create(['sent' => $sent, ...$details]);
            }

            if ($status !== null) {
                $offer->update(['review_status' => JobOfferStatus::from($status)->reviewStatus()]);
            }
        }, attempts: 3);

        return back(fallback: route('job-offers.show', $jobOffer));
    }
}
