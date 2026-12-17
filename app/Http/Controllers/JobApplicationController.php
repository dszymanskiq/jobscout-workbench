<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateJobApplicationRequest;
use App\Models\JobOffer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class JobApplicationController extends Controller
{
    public function update(UpdateJobApplicationRequest $request, JobOffer $jobOffer): RedirectResponse
    {
        $sent = $request->boolean('sent');
        $details = $request->safe()->only(['proposed_rate', 'notes']);

        DB::transaction(function () use ($jobOffer, $sent, $details): void {
            $offer = JobOffer::lockForUpdate()->findOrFail($jobOffer->id);

            if (($offer->latestApplicationEvent?->sent ?? false) !== $sent) {
                $offer->applicationEvents()->create(['sent' => $sent, ...$details]);
            }
        }, attempts: 3);

        return back(fallback: route('job-offers.show', $jobOffer));
    }
}
