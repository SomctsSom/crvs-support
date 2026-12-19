<?php
// Copy this file to config/config.php and fill in your values.
// config/config.php must not be committed or web-readable.

return [
    'app' => [
        'name'                   => 'CRVS Support & ICT Services',
        'short_name'             => 'CRVS Support',
        // Path the app is served under: '' at the domain root, or e.g. '/ictdms'
        'base_path'              => '',
        // true only on a test server: shows error details on screen
        'debug'                  => false,
        'timezone'               => 'Africa/Mogadishu',   // EAT, UTC+3
        // Set to true when the site is served over HTTPS (sets Secure cookies and HSTS)
        'https'                  => false,
        'session_idle_minutes'   => 30,
        'session_absolute_hours' => 12,
        'max_failed_logins'      => 5,
        'lockout_minutes'        => 15,
        'password_min_length'    => 10,
    ],

    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'crvs_ict',
        'user'    => 'crvs_ict',
        'pass'    => 'change-me',
        'charset' => 'utf8mb4',
    ],

    'uploads' => [
        'max_bytes' => 10 * 1024 * 1024,   // 10 MB
        // extension => allowed MIME types (detected with finfo)
        'allowed'   => [
            'pdf'  => ['application/pdf'],
            'png'  => ['image/png'],
            'jpg'  => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'txt'  => ['text/plain'],
            'log'  => ['text/plain'],
            'csv'  => ['text/csv', 'text/plain', 'application/csv'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
            'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        ],
    ],
];
