<?php

namespace App\Http\Controllers;

use App\Enums\CodingAgent;
use App\Http\Requests\SaveSearchSettingsRequest;
use App\Http\Resources\SearchSettingsResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\Process\ExecutableFinder;

class SearchSettingsController extends Controller
{
    public function edit(Request $request, ExecutableFinder $finder): Response
    {
        $user = $request->user();
        $settings = $user->searchSettings()->firstOrNew();

        Gate::authorize('view', $settings);

        Inertia::encryptHistory();

        return Inertia::render('settings/Edit', [
            'settings' => SearchSettingsResource::make($settings)->resolve(),
            'agents' => $this->agentOptions($finder),
            'coverLetterInstructions' => $user->cover_letter_instructions,
            'hasTemplate' => Storage::disk('local')->fileExists($user->coverLetterTemplatePath()),
        ]);
    }

    public function update(SaveSearchSettingsRequest $request): RedirectResponse
    {
        $relation = $request->user()->searchSettings();
        $settings = $relation->make($request->validated());

        Gate::authorize('update', $settings);

        $relation->upsert([$settings->getAttributes()], ['user_id']);

        Inertia::flash('status', 'Settings saved.');

        return to_route('settings.edit');
    }

    private function agentOptions(ExecutableFinder $finder): array
    {
        return array_map(function (CodingAgent $agent) use ($finder): array {
            $executable = config('search.executables.'.$agent->value) ?: $finder->find($agent->value);

            return [
                'value' => $agent->value,
                'label' => $agent->name,
                'installed' => $executable !== null && is_file($executable) && is_executable($executable),
            ];
        }, CodingAgent::cases());
    }
}
