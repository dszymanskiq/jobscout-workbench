<?php

return [
    'browser_executable' => env('SEARCH_BROWSER_EXECUTABLE'),
    'browser_cdp_endpoint' => env('SEARCH_BROWSER_CDP_ENDPOINT'),
    'tools_base_url' => env('SEARCH_TOOLS_BASE_URL'),
    'executables' => [
        'codex' => env('SEARCH_CODEX_EXECUTABLE'),
        'hermes' => env('SEARCH_HERMES_EXECUTABLE'),
        'opencode' => env('SEARCH_OPENCODE_EXECUTABLE'),
    ],
];
