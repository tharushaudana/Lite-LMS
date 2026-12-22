<?php
// Copies students and attendance to a Google Sheet, one way, with a service account. Setup: README.md in this folder.
use LitePlugin\GoogleSheets as P;

return [
    'title' => 'Google Sheets', 'version' => '1.0.0', 'about' => 'Copies students and class attendance to a private Google Sheet, every night and on demand.',
    'requires' => '1.0',
    'routes' => [
        ['GET', '/students/sheet', [P\Page::class, 'index'], 'organiser'],
        ['POST', '/students/sheet', [P\Page::class, 'sync'], 'organiser'],
    ],
    'tabs' => [['key' => 'sheet', 'label' => 'google-sheets.tab', 'path' => '/students/sheet', 'order' => 60]],
    'hooks' => ['moodle.wipe' => [P\Page::class, 'wipe']],
    'jobs' => [['key' => 'google-sheets.nightly', 'at' => '00:00', 'run' => [P\Sync::class, 'nightly']]],
    'settings' => [['key' => 'nightly', 'label' => 'google-sheets.set_nightly', 'type' => 'bool', 'default' => true]],
    'commands' => ['sheets:sync' => ['about' => 'copy students and attendance to the Google Sheet now', 'run' => [P\Sync::class, 'cli']]],
];
