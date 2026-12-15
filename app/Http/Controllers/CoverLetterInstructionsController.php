<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveCoverLetterInstructionsRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class CoverLetterInstructionsController extends Controller
{
    public function __invoke(SaveCoverLetterInstructionsRequest $request): RedirectResponse
    {
        $request->user()->forceFill($request->validated())->save();

        Inertia::flash('instructions_status', 'Instructions saved.');

        return to_route('settings.edit');
    }
}
