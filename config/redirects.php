<?php

return [
    'log_404' => env('REDIRECTS_LOG_404', true),
    'allow_external_target' => env('REDIRECTS_ALLOW_EXTERNAL_TARGET', false),

    'excluded_paths' => [
        'admin',
        'login',
        'logout',
        'register',
        'dashboard',
        'password',
        'install',
        'api',
        'storage',
        'assets',
        'build',
        'vendor',
        'uploads',
        'favicon.ico',
        'robots.txt',
        'sitemap.xml',
    ],
];
