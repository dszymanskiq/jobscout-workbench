<?php

return [
    'test_user' => [
        'enabled' => env('SEED_TEST_USER', false),
        'name' => env('SEED_TEST_USER_NAME', 'Test User'),
        'email' => env('SEED_TEST_USER_EMAIL'),
        'password' => env('SEED_TEST_USER_PASSWORD'),
    ],
];
