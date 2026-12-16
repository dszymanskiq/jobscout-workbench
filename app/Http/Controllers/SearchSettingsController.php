<?php

namespace App\Http\Controllers;

use App\Enums\CodingAgent;
use App\Http\Requests\SaveSearchSettingsRequest;
use App\Http\Resources\SearchSettingsResource;
use App\Services\CodingAgentRunner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class SearchSettingsController extends Controller
{
    public function edit(Request $request, CodingAgentRunner $runner): Response
    {
        $user = $request->user();
        $settings = $user->searchSettings()->firstOrNew();

        Gate::authorize('view', $settings);

        Inertia::encryptHistory();

        return Inertia::render('settings/Edit', [
            'settings' => SearchSettingsResource::make($settings)->resolve(),
            'agents' => $this->agentOptions($runner),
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

    private function agentOptions(CodingAgentRunner $runner): array
    {
        return array_map(fn (CodingAgent $agent) => [
            'value' => $agent->value,
            'label' => $agent->name,
            'installed' => $runner->executable($agent) !== null,
        ], CodingAgent::cases());
    }
}
