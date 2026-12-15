<?php

namespace App\Http\Responses;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final readonly class JobTypeRedirectResponse implements Responsable
{
    public function __construct(private string $status) {}

    public function toResponse($request): RedirectResponse
    {
        Inertia::flash('status', $this->status);

        return to_route('job-types.index');
    }
}
