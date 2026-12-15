<?php

namespace App\Http\Controllers;

use App\Http\Requests\MoveJobTypeRequest;
use App\Http\Requests\SaveJobTypeRequest;
use App\Http\Resources\JobSourceResource;
use App\Http\Resources\JobTypeResource;
use App\Models\JobSource;
use App\Models\JobType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class JobTypeController extends Controller
{
    public function index(): Response
    {
        $jobTypes = JobType::withTrashed()
            ->orderByRaw('deleted_at IS NOT NULL')->inDisplayOrder()
            ->select('id', 'name', 'allow_other_websites', 'deleted_at')
            ->withCount('sources')->get();

        return Inertia::render('job-types/Index', [
            'jobTypes' => JobTypeResource::collection($jobTypes)->resolve(),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function edit(JobType $jobType): Response
    {
        return $this->form($jobType->load(['sources' => fn ($query) => $query->orderBy('id')]));
    }

    public function store(SaveJobTypeRequest $request): RedirectResponse
    {
        $this->save(new JobType, $request->validated());

        Inertia::flash('status', 'Job type created.');

        return to_route('job-types.index');
    }

    public function update(SaveJobTypeRequest $request, JobType $jobType): RedirectResponse
    {
        $this->save($jobType, $request->validated());

        Inertia::flash('status', 'Job type updated.');

        return to_route('job-types.index');
    }

    public function move(MoveJobTypeRequest $request, JobType $jobType): RedirectResponse
    {
        $direction = $request->validated('direction');

        DB::transaction(function () use ($jobType, $direction): void {
            $types = JobType::query()->inDisplayOrder()->lockForUpdate()->get();
            $index = $types->search(fn (JobType $type): bool => $type->is($jobType));

            if ($index === false) {
                abort(404);
            }

            $neighbor = $types->get($index + ($direction === 'up' ? -1 : 1));

            if ($neighbor === null) {
                return;
            }

            $current = $types[$index];
            $position = $current->sort_order ?? $current->id;
            $current->update(['sort_order' => $neighbor->sort_order ?? $neighbor->id]);
            $neighbor->update(['sort_order' => $position]);
        }, attempts: 3);

        Inertia::flash('status', 'Order saved.');

        return to_route('job-types.index');
    }

    public function destroy(JobType $jobType): RedirectResponse
    {
        $jobType->delete();

        Inertia::flash('status', 'Job type deleted.');

        return to_route('job-types.index');
    }

    public function restore(JobType $jobType): RedirectResponse
    {
        $jobType->restore();

        Inertia::flash('status', 'Job type restored.');

        return to_route('job-types.index');
    }

    private function save(JobType $jobType, array $attributes): void
    {
        $sources = Arr::pull($attributes, 'sources');

        DB::transaction(function () use ($jobType, $attributes, $sources): void {
            if ($jobType->exists) {
                $jobType = JobType::query()->lockForUpdate()->findOrFail($jobType->id);
            }

            $jobType->fill($attributes)->save();

            if ($sources === null) {
                return;
            }

            $savedIds = [];

            foreach ($sources as $sourceAttributes) {
                $id = Arr::pull($sourceAttributes, 'id');
                $source = $id === null ? $jobType->sources()->make() : $jobType->sources()->findOrFail($id);
                $source->fill($sourceAttributes)->save();
                $savedIds[] = $source->id;
            }

            $jobType->sources()->whereNotIn('id', $savedIds)->delete();
        }, attempts: 3);
    }

    private function form(?JobType $jobType): Response
    {
        $globalSources = JobSource::query()->global()->where('enabled', true)
            ->orderBy('name')->get(['id', 'name', 'url']);

        return Inertia::render('job-types/Form', [
            'jobType' => $jobType === null ? null : JobTypeResource::make($jobType)->resolve(),
            'globalSources' => JobSourceResource::collection($globalSources)->resolve(),
        ]);
    }
}
