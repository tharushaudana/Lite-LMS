<?php
// Copy to <site>/config.php. The site directory is yours: keep it outside this repo and out of public Git.
return [
    'name' => 'Example Classes',
    'url' => 'https://learn.example.com',          // no slash at the end; a sub-path like /lms also works
    'timezone' => 'Asia/Colombo',
    'lang' => 'en',
    'langs' => ['en' => 'English', 'si' => 'සිංහල'],
    'data' => '/home/account/lite-lms/data',       // outside the web root, on a local disk
    'logo' => '',                                  // for example logo.png in <site>/brand/; empty = the name as text
    'theme' => [
        'mode' => 'auto',                          // light, dark or auto
        'light' => ['accent' => '#1c5fd4', 'accent-text' => '#1c5fd4'],
        'dark' => ['accent' => '#2f6fe0'],
    ],
    'student_id' => 'EX{yy}-{n:4}',                // EX26-0001
    'phone' => ['country' => '94', 'national' => '7\d{8}', 'international' => false],
    'contact' => 'Message your class organiser on WhatsApp.',
    'footer' => [
        'owner' => 'Example Classes Ltd',
        'about' => 'Evening classes for school students.',
        'links' => ['Help' => ['WhatsApp' => 'https://wa.me/94770000000', 'My account' => '/account'], 'About us' => ['Website' => 'https://example.com']],
        'small' => ['Privacy' => 'https://example.com/privacy'],
    ],
    'plugins' => [
        'registration' => ['courses' => ['MATH-10']],
        // 'zoom' => ['mode' => 'live', 'account_id' => '', 'client_id' => '', 'client_secret' => '', 'webhook_secret' => '', 'host_email' => ''],
        // 'google-sheets' => ['enabled' => true, 'spreadsheet' => '', 'key_file' => __DIR__ . '/secrets/google.json'],
    ],
];
