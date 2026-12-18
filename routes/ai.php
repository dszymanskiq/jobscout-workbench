<?php

use App\Mcp\JobSearchTools;
use Illuminate\Routing\Middleware\ValidateSignature;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/api/search-runs/{runId}/tools', JobSearchTools::class)
    ->whereNumber('runId')
    ->middleware(ValidateSignature::relative())
    ->name('job-search-runs.tools');
