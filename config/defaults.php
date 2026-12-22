<?php
// Default configuration. Do not edit: put your values in <site>/config.php (see config.example.php).
return [
    'name' => 'Lite-LMS',
    'url' => 'http://localhost:8080',
    'timezone' => 'UTC',
    'lang' => 'en',
    'langs' => ['en' => 'English'],
    'data' => LITE_ROOT . '/data',
    'debug' => false,
    'noindex' => true,
    'logo' => '',                     // file name inside <site>/brand
    'preview' => '',                  // text of a bar on every page, e.g. "Preview copy"
    'sign_in' => 'all',               // 'staff' = students cannot sign in yet
    'allow_users' => [],              // usernames that may sign in anyway
    'theme' => ['mode' => 'auto', 'light' => [], 'dark' => []],
    'student_id' => 'S{yy}-{n:4}',
    'phone' => ['country' => '', 'national' => '', 'international' => true],
    'contact' => '',                  // shown when a student forgot the password
    'footer' => [],                   // owner, about, links, small: see docs/customising.md
    'slow_ms' => 300,
    'upload_mb' => 64,
    'plugins' => [],
    'settings' => [],
];
