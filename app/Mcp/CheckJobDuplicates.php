<?php

namespace App\Mcp;

use App\Models\JobSearchRun;
use App\Services\JobSearch\JobOfferDuplicates;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('check_job_duplicates')]
#[IsReadOnly]
class CheckJobDuplicates extends Tool
{
    protected string $description = 'Check candidate job URLs against the full saved history of the current search owner. Return one status per candidate in input order. Include employer and title to flag possible matches, and the employer application URL if known.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'candidates' => $schema->array()->min(1)->max(100)->items($schema->object([
                'url' => $schema->string()->max(2048)->required(),
                'employer' => $schema->string()->max(255),
                'title' => $schema->string()->max(255),
                'application_url' => $schema->string()->max(2048),
            ]))->required(),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $run = JobSearchRun::whereKey(request()->route('runId'))
            ->where('status', 'running')->whereNotNull('user_id')->first();
        if ($run === null) {
            return Response::error('This search is no longer active.');
        }

        $validated = $request->validate([
            'candidates' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'candidates.*' => ['array:url,employer,title,application_url'],
            'candidates.*.url' => ['present', 'string', 'max:2048'],
            'candidates.*.employer' => ['nullable', 'string', 'max:255'],
            'candidates.*.title' => ['nullable', 'string', 'max:255'],
            'candidates.*.application_url' => ['nullable', 'string', 'max:2048'],
        ]);

        return Response::structured([
            'results' => JobOfferDuplicates::check($run->user_id, $validated['candidates']),
        ]);
    }
}
