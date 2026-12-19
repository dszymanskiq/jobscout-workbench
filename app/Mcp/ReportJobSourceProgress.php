<?php

namespace App\Mcp;

use App\Services\JobSearch\JobSearch;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('report_job_source_progress')]
class ReportJobSourceProgress extends Tool
{
    private const STATUSES = ['searching', 'exhausted', 'unavailable', 'partial'];

    protected string $description = 'Update the live run page for one configured job source. Send cumulative counts of results pages checked and listings reviewed.';

    public function __construct(private JobSearch $search) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'source' => $schema->integer()->min(0)->description('Zero-based index in the configured sources.')->required(),
            'status' => $schema->string()->enum(self::STATUSES)->required(),
            'pages' => $schema->integer()->min(0),
            'reviewed' => $schema->integer()->min(0),
            'defer_source' => $schema->boolean()->description('For partial coverage caused by access denial on the configured source’s results pages.'),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $progress = $request->validate([
            'source' => ['required', 'integer:strict', 'min:0'],
            'status' => ['required', 'string', Rule::in(self::STATUSES)],
            'pages' => ['sometimes', 'required', 'integer:strict', 'min:0'],
            'reviewed' => ['sometimes', 'required', 'integer:strict', 'min:0'],
            'defer_source' => ['sometimes', 'required', 'boolean:strict'],
        ]);

        return $this->search->reportProgress((int) request()->route('runId'), $progress)
            ? Response::structured(['recorded' => true])
            : Response::error('This search is no longer active or the source is unknown.');
    }
}
