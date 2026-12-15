<?php

return [
    'guard' => 'web',
    'middleware' => ['web'],
    'username' => 'email',
    'lowercase_usernames' => true,
    'home' => '/',
    'redirects' => [
        'logout' => '/login',
    ],
    'limiters' => [
        'login' => 'login',
    ],

    // The application renders its pages through Inertia.
    'views' => false,
    'features' => [],
];
