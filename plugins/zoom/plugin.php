<?php
use LitePlugin\Zoom as Z;

return [
    'title' => 'Zoom classes', 'version' => '1.0.0', 'requires' => '1.0',
    'about' => 'Live classes on Zoom: a personal link per student, guest link, attendance and recordings.',
    'routes' => [
        // Students and guests
        ['GET', '/class/{id}', [Z\Visitors::class, 'join'], 'user'],
        ['GET', '/guest/{token:[0-9a-f]{32,64}}', [Z\Visitors::class, 'guest'], 'public'],
        ['POST', '/guest/{token:[0-9a-f]{32,64}}', [Z\Visitors::class, 'guestJoin'], 'public'],
        ['GET', '/courses/{id}/recordings', [Z\Visitors::class, 'recordings'], 'user'],
        ['GET', '/zoom/watch/{id}', [Z\Visitors::class, 'watch'], 'user'],
        // Zoom's events: the signature is checked first
        ['POST', '/zoom/webhook', [Z\Webhook::class, 'receive'], 'none', ['csrf' => false]],
        // Organisers
        ['GET', '/zoom', [Z\Pages::class, 'index'], 'organiser'],
        ['GET', '/zoom/new', [Z\Pages::class, 'create'], 'organiser'],
        ['POST', '/zoom/new', [Z\Pages::class, 'store'], 'organiser'],
        ['GET', '/zoom/{id}', [Z\Pages::class, 'show'], 'organiser'],
        ['POST', '/zoom/{id}', [Z\Pages::class, 'act'], 'organiser'],
        ['POST', '/zoom/{id}/edit', [Z\Pages::class, 'update'], 'organiser'],
        ['GET', '/zoom/files/{id}', [Z\Pages::class, 'files'], 'admin'],
        ['POST', '/zoom/files/{id}', [Z\Pages::class, 'download'], 'admin'],
        // Practice mode only (404 otherwise)
        ['GET', '/zoom/practice/join', [Z\PracticePages::class, 'join'], 'public'],
        ['GET', '/zoom/practice/join/{key:p[0-9a-f]{24}}', [Z\PracticePages::class, 'join'], 'public'],
        ['GET', '/zoom/practice/file', [Z\PracticePages::class, 'file'], 'admin'],
        ['GET', '/zoom/practice/host/{id}', [Z\PracticePages::class, 'host'], 'organiser'],
        ['POST', '/zoom/practice/host/{id}', [Z\PracticePages::class, 'play'], 'organiser'],
    ],
    'nav' => [['key' => 'zoom', 'label' => 'zoom.nav', 'path' => '/zoom', 'icon' => 'video', 'role' => 'organiser', 'order' => 30, 'mobile' => true]],
    'hooks' => [
        'upcoming' => [Z\Hooks::class, 'upcoming'], 'feed' => [Z\Hooks::class, 'feed'], 'staff.todo' => [Z\Hooks::class, 'todo'], 'csp' => [Z\Zoom::class, 'csp'],
        'access.changed' => [Z\Hooks::class, 'accessChanged'], 'user.updated' => [Z\Hooks::class, 'userUpdated'], 'user.deleting' => [Z\Hooks::class, 'userDeleting'],
        'attendance.table' => [Z\Hooks::class, 'attendanceTable'], 'course.deleting' => [Z\Hooks::class, 'courseDeleting'],
        'slot:layout.top' => [Z\Hooks::class, 'bar'], 'slot:course.side' => [Z\Hooks::class, 'courseSide'], 'slot:student.panel' => [Z\Hooks::class, 'studentPanel'],
        'slot:system.panel' => [Z\Hooks::class, 'systemPanel'],
    ],
    'jobs' => [['key' => 'zoom.sync', 'every' => 300, 'run' => [Z\Tasks::class, 'sync']]],
    'commands' => ['zoom:sync' => ['about' => 'close ended classes, load attendance and recordings, repair links', 'run' => [Z\Tasks::class, 'cli']]],
    'settings' => [
        ['key' => 'join_minutes', 'label' => 'zoom.set_join', 'hint' => 'zoom.set_join_hint', 'type' => 'int', 'default' => 60, 'min' => 5, 'max' => 1440],
        ['key' => 'late_minutes', 'label' => 'zoom.set_late', 'hint' => 'zoom.set_late_hint', 'type' => 'int', 'default' => 10, 'min' => 0, 'max' => 120],
        ['key' => 'present_percent', 'label' => 'zoom.set_present', 'hint' => 'zoom.set_present_hint', 'type' => 'int', 'default' => 50, 'min' => 1, 'max' => 100],
        ['key' => 'cohosts', 'label' => 'zoom.set_cohosts', 'hint' => 'zoom.set_cohosts_hint', 'type' => 'lines', 'default' => []],
        ['key' => 'guest_link', 'label' => 'zoom.set_guest', 'type' => 'bool', 'default' => true],
        ['key' => 'guest_max', 'label' => 'zoom.set_guest_max', 'type' => 'int', 'default' => 300, 'min' => 1, 'max' => 1000],
        ['key' => 'announce', 'label' => 'zoom.set_announce', 'type' => 'bool', 'default' => true],
    ],
];
