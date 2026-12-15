<?php

namespace App\Http\Controllers;

use App\Enums\JobTypeKind;
use App\Http\Requests\SaveJobTypeRequest;
use App\Models\JobSource;
use App\Models\JobType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class JobTypeController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('job-types/Index', [
            'jobTypes' => JobType::query()->inDisplayOrder()
                ->select('id', 'name', 'kind', 'allow_other_websites', 'archived_at')
                ->withCount('sources')->get(),
            'kinds' => $this->kinds(),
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

    public function move(Request $request, JobType $jobType): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', 'in:up,down']])['direction'];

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

    public function archive(Request $request, JobType $jobType): RedirectResponse
    {
        $request->validate(['archived' => ['required', 'boolean']]);
        $archived = $request->boolean('archived');

        $jobType->update(['archived_at' => $archived ? ($jobType->archived_at ?? now()) : null]);

        Inertia::flash('status', $archived ? 'Job type archived.' : 'Job type restored.');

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
        return Inertia::render('job-types/Form', [
            'jobType' => $jobType,
            'kinds' => $this->kinds(),
            'globalSources' => JobSource::query()->global()->where('enabled', true)
                ->orderBy('name')->get(['id', 'name', 'url']),
        ]);
    }

    private function kinds(): array
    {
        return array_map(fn (JobTypeKind $kind): array => [
            'value' => $kind->value,
            'label' => $kind->label(),
        ], JobTypeKind::cases());
    }
}
