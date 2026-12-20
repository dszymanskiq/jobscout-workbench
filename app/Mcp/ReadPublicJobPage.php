<?php

namespace App\Mcp;

use App\Enums\CodingAgent;
use App\Models\JobSearchRun;
use App\Services\JobSearch\JinaReaderBudget;
use App\Services\JobSearch\PublicJobPage;
use App\Support\JobListingUrl;
use GuzzleHttp\Psr7\Uri;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('read_public_job_page')]
#[IsReadOnly]
class ReadPublicJobPage extends Tool
{
    private const REASONS = ['browser_timeout', 'unreadable_content', 'access_denied'];

    protected string $description = 'Read a public listings page for the current source with Jina Reader after a browser timeout, a page with no readable content, or an HTTP 401, 403, or 429 response. Returns current shared quota usage and, when JobScout delays a read, retry_after_seconds. HTTP 401/403/429 responses are ineligible when they require authentication or contain a sign-in gate; other access failures remain ineligible.';

    public function __construct(private PublicJobPage $publicPage, private JinaReaderBudget $budget) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'source' => $schema->integer()->min(0)->description('Zero-based index of the current source.')->required(),
            'url' => $schema->string()->max(2048)->description('HTTPS URL on the current source as seen in the browser.')->required(),
            'reason' => $schema->string()->enum(self::REASONS)->required(),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $input = $request->validate([
            'source' => ['required', 'integer:strict', 'min:0'],
            'url' => ['required', 'string', 'max:2048'],
            'reason' => ['required', 'string', Rule::in(self::REASONS)],
        ]);
        $run = JobSearchRun::whereKey(request()->route('runId'))->where('agent', CodingAgent::Codex)
            ->where('status', 'running')->whereNotNull('user_id')->first();
        $source = $run?->sources[$input['source']] ?? null;
        $coverage = $run?->coverage[$input['source']] ?? null;
        if ($source === null || ($coverage['status'] ?? null) !== 'searching') {
            return Response::error('This source is not being searched.');
        }

        $url = JobListingUrl::normalize($input['url']);
        if ($url === null || JobListingUrl::isSignInPage($url)) {
            return Response::error('Use a public listing or results URL from the current source.');
        }

        $uri = new Uri($url);
        $sourceHost = (new Uri($source['search_url'] ?? $source['url']))->getHost();
        if ($uri->getScheme() !== 'https' || $uri->getPort() !== null || $uri->getHost() !== $sourceHost
            || preg_match('~(?:^|&)(?:access_token|auth|code|credential|key|password|session(?:_?id)?|signature|token|x-amz-[^=]+)=~i', rawurldecode($uri->getQuery()))) {
            return Response::error('Use a public HTTPS URL from the current source without credentials.');
        }

        $attempt = 'job-search-reader:'.$run->id.':'.$input['source'].':'.hash('sha256', $url);
        if (! Cache::add($attempt, true, now()->addHour())) {
            return Response::error('The reader was already attempted for this page.');
        }
        if (! $this->publicPage->isReaderEligible($uri)) {
            return Response::error('The page could not be reached directly as public content. Continue with the next accessible page or source.');
        }

        $quota = $this->budget->reserve($run->id);
        if ($quota['status'] !== 'reserved') {
            Cache::forget($attempt);

            return Response::structured(['provider' => 'jina_reader', 'url' => $url] + $quota);
        }

        try {
            $response = Http::asJson()->acceptJson()->withHeaders(['X-Respond-With' => 'markdown'])
                ->connectTimeout(3)->timeout(12)->withoutRedirecting()->post('https://r.jina.ai/', ['url' => $url]);
        } catch (ConnectionException) {
            return Response::error('Jina Reader is temporarily unavailable.');
        }

        $finalUrl = $response->json('data.finalUrl') ?? $response->json('data.url');
        $content = $response->json('data.content');
        if (! $response->ok() || $response->json('data.httpStatus') !== 200 || ! is_string($finalUrl)
            || JobListingUrl::forLookup($finalUrl) !== JobListingUrl::forLookup($url)
            || ! is_string($content) || trim($content) === '' || PublicJobPage::hasAccessRestriction($content)) {
            return Response::error('Jina Reader did not return readable public content for this URL.');
        }

        return Response::structured([
            'status' => 'read',
            'provider' => 'jina_reader',
            'url' => $url,
            'content' => mb_strcut($content, 0, 48_000),
        ] + $quota);
    }
}
