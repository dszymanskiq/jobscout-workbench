<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveCoverLetterTemplateRequest;
use App\Services\CoverLetterTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use RuntimeException;

class CoverLetterTemplateController extends Controller
{
    public function store(SaveCoverLetterTemplateRequest $request): RedirectResponse
    {
        $path = Storage::disk('local')->path($request->user()->coverLetterTemplatePath());

        File::ensureDirectoryExists(dirname($path), 0700);
        File::replace($path, $request->file('template')->get(), 0600);

        Inertia::flash('template_status', 'Template saved.');

        return to_route('settings.edit');
    }

    public function preview(Request $request, CoverLetterTemplate $template): Response|RedirectResponse
    {
        $disk = Storage::disk('local');
        $path = $request->user()->coverLetterTemplatePath();

        abort_unless($disk->fileExists($path), 404);

        try {
            $pdf = $template->pdf($disk->path($path), "Dear hiring team,\n\nThank you for considering my application. This sample text shows how a cover letter will look in your template.\n\nKind regards");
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
