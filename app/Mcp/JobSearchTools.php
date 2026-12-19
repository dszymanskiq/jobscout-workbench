<?php

namespace App\Mcp;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('JobScout search tools')]
class JobSearchTools extends Server
{
    protected array $tools = [CheckJobDuplicates::class, SaveJobOffers::class, ReportJobSourceProgress::class, ReadPublicJobPage::class];
}
