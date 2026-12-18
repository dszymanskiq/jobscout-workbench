<?php

namespace App\Mcp;

use App\Enums\CodingAgent;
use App\Models\JobSearchRun;
use App\Services\JobSearch\JobSearch;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('save_job_offers')]
class SaveJobOffers extends Tool
{
    protected string $description = 'Save up to five verified offers to the current search and optionally update progress for their source. Returns one status per offer in input order (saved, duplicate, invalid, or limit_reached), and the number of offers this run can still save.';

    public function __construct(private JobSearch $search) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'offers' => $schema->array()->min(1)->max(5)->required()->items($schema->object([
                'source' => $schema->integer()->min(0)->description('Zero-based index in the configured sources.')->required(),
                'url' => $schema->string()->max(2048)->description('Canonical listing URL.')->required(),
                'title' => $schema->string()->max(255)->required(),
                'employer' => $schema->string()->max(255),
                'description' => $schema->string()->max(5500),
                'fit' => $schema->string()->max(500),
                'follow_up' => $schema->string()->max(1000),
                'published' => $schema->string()->max(100),
                'deadline' => $schema->string()->description('Explicit closing date in YYYY-MM-DD.'),
                'deadline_evidence' => $schema->string()->max(1000)->description('Wording or exact value supporting the closing date.'),
                'posting_language' => $schema->string()->max(3),
                'location' => $schema->object(),
                'employment_type' => $schema->array()->items($schema->string()),
                'salary' => $schema->object(),
                'application' => $schema->object([
                    'status' => $schema->string()->enum(['public_page', 'interactive_button', 'email_gate', 'sign_in_required', 'inactive', 'unverified']),
                    'url' => $schema->string()->max(2048),
                    'questions' => $schema->array()->items($schema->string()->max(2000)),
                ])->withoutAdditionalProperties(),
            ])->withoutAdditionalProperties()),
            'progress' => $schema->object([
                'source' => $schema->integer()->min(0)->description('Zero-based source index shared by the offers this snapshot covers.')->required(),
                'pages' => $schema->integer()->min(0)->description('Total results pages checked at this source.')->required(),
                'reviewed' => $schema->integer()->min(0)->description('Total listing detail pages opened and evaluated at this source.')->required(),
            ])->withoutAdditionalProperties(),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'offers' => ['required', 'array', 'list', 'min:1', 'max:5'],
            'offers.*' => ['array'],
            'progress' => ['sometimes', 'required', 'array:source,pages,reviewed'],
            'progress.source' => ['required_with:progress', 'integer:strict', 'min:0'],
            'progress.pages' => ['required_with:progress', 'integer:strict', 'min:0'],
            'progress.reviewed' => ['required_with:progress', 'integer:strict', 'min:0'],
        ]);
        $run = JobSearchRun::whereKey(request()->route('runId'))
            ->where('agent', CodingAgent::Codex)->where('status', 'running')->whereNotNull('user_id')->first();

        $receipt = $run === null ? null : $this->search->saveOffers(
            $run,
            $validated['offers'],
            requireSource: true,
            progress: $validated['progress'] ?? null,
        );

        return $receipt === null
            ? Response::error('This search is no longer active.')
            : Response::structured($receipt);
    }
}
