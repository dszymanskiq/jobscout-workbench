<?php

namespace App\Http\Controllers;

use App\Enums\CodingAgent;
use App\Http\Requests\SaveApplicationProfileRequest;
use App\Http\Requests\SaveSearchSettingsRequest;
use App\Http\Resources\SearchSettingsResource;
use App\Services\CodingAgentModelCatalog;
use App\Services\QueueWorkerStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SearchSettingsController extends Controller
{
    public function edit(Request $request, QueueWorkerStatus $worker, CodingAgentModelCatalog $catalog): Response
    {
        $user = $request->user();
        $settings = $user->searchSettings()->firstOrNew();

        Gate::authorize('view', $settings);

        Inertia::encryptHistory();
        $agents = $worker->agents();

        return Inertia::render('settings/Edit', [
            'settings' => SearchSettingsResource::make($settings)->resolve(),
            'queueWorkerOnline' => $agents !== null,
            'agents' => array_map(fn (CodingAgent $agent) => [
                'value' => $agent->value,
                'label' => $agent->name,
                'installed' => ($agents[$agent->value] ?? false) === true,
            ], CodingAgent::cases()),
            'modelCatalogs' => fn () => collect(CodingAgent::cases())
                ->mapWithKeys(fn (CodingAgent $agent) => [$agent->value => $catalog->state($agent)])->all(),
            'coverLetterInstructions' => $user->cover_letter_instructions,
            'applicationProfile' => fn () => $user->application_profile,
            'hasTemplate' => Storage::disk('local')->fileExists($user->coverLetterTemplatePath()),
        ]);
    }

    public function update(SaveSearchSettingsRequest $request): RedirectResponse
    {
        $relation = $request->user()->searchSettings();
        $settings = $relation->make($request->validated() + ['agent_model' => null]);

        Gate::authorize('update', $settings);

        $relation->upsert([$settings->getAttributes()], ['user_id']);

        Inertia::flash('status', 'Settings saved.');

        return to_route('settings.edit');
    }

    public function refreshModels(Request $request, CodingAgent $agent, QueueWorkerStatus $worker, CodingAgentModelCatalog $catalog): RedirectResponse
    {
        Gate::authorize('update', $request->user()->searchSettings()->make());

        if (($error = $worker->errorFor($agent)) !== null) {
            throw ValidationException::withMessages(['agent_model' => $error]);
        }

        $catalog->queueRefresh($agent);

        return to_route('settings.edit');
    }

    public function updateApplicationProfile(SaveApplicationProfileRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());

        Inertia::flash('application_profile_status', 'Applicant profile saved.');

        return to_route('settings.edit');
    }
}
