<?php

return [
    'reporting_timezone' => env('SEARCH_REPORTING_TIMEZONE', 'Europe/Warsaw'),
    'executables' => [
        'codex' => env('SEARCH_CODEX_EXECUTABLE'),
        'hermes' => env('SEARCH_HERMES_EXECUTABLE'),
        'opencode' => env('SEARCH_OPENCODE_EXECUTABLE'),
    ],
];
