<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveCoverLetterTemplateRequest;
use App\Services\CoverLetterTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;
use RuntimeException;

class CoverLetterTemplateController extends Controller
{
    public function store(SaveCoverLetterTemplateRequest $request, CoverLetterTemplate $template): RedirectResponse
    {
        try {
            $template->save($request->user(), $request->file('template'));
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['template' => $exception->getMessage()]);
        }

        Inertia::flash('template_status', 'Template saved.');

        return to_route('settings.edit');
    }

    public function preview(Request $request, CoverLetterTemplate $template): Response|RedirectResponse
    {
        abort_unless($template->exists($request->user()), 404);

        try {
            $pdf = $template->pdf($request->user(), "Dear hiring team,\n\nThank you for considering my application. This sample text shows how a cover letter will look in your template.\n\nKind regards");
        } catch (RuntimeException $exception) {
            Inertia::flash('template_error', $exception->getMessage());

            return to_route('settings.edit');
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="cover-letter-preview.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
