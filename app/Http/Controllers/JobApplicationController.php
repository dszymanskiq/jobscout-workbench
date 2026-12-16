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

        DB::transaction(function () use ($jobOffer, $sent): void {
            $offer = JobOffer::query()->lockForUpdate()->findOrFail($jobOffer->id);

            if (($offer->latestApplicationEvent?->sent ?? false) !== $sent) {
                $offer->applicationEvents()->create(['sent' => $sent]);
            }
        }, attempts: 3);

        return back(fallback: route('job-offers.show', $jobOffer));
    }
}
