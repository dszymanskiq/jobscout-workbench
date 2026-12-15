<?php

namespace App\Http\Controllers;

use App\Enums\CodingAgent;
use App\Http\Requests\SaveSearchSettingsRequest;
use App\Http\Resources\SearchSettingsResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Process\ExecutableFinder;

class SearchSettingsController extends Controller
{
    public function edit(Request $request, ExecutableFinder $finder): Response
    {
        $settings = $request->user()->searchSettings()->firstOrNew();

        Gate::authorize('view', $settings);

        Inertia::encryptHistory();

        return Inertia::render('settings/Edit', [
            'settings' => SearchSettingsResource::make($settings)->resolve(),
            'agents' => array_map(function (CodingAgent $agent) use ($finder): array {
                $path = config('search.executables.'.$agent->value);

                return [
                    'value' => $agent->value,
                    'label' => $agent->name,
                    'supports_profile' => $agent->supportsProfile(),
                    'installed' => $path ? is_file($path) && is_executable($path) : $finder->find($agent->value) !== null,
                ];
            }, CodingAgent::cases()),
        ])->toResponse($request)->header('Cache-Control', 'private, no-store');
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
}
