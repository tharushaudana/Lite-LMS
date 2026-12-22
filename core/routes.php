<?php
// Core routes, navigation, hub tabs and jobs, in the same format as a plugin manifest (docs/plugins.md).
use Lite\Controllers as C;

return [
    'routes' => [
        // methods, path, [class, method], access: none | public | user | organiser | admin
        ['GET', '/health', [C\Home::class, 'health'], 'none'],
        ['GET', '/login', [C\Account::class, 'login'], 'public'],
        ['POST', '/login', [C\Account::class, 'signIn'], 'public'],
        ['POST', '/logout', [C\Account::class, 'logout'], 'public'],
        ['POST', '/language', [C\Account::class, 'language'], 'public'],
        ['GET', '/', [C\Home::class, 'index'], 'user'],
        ['GET', '/account', [C\Account::class, 'show'], 'user'],
        ['GET', '/account/password', [C\Account::class, 'password'], 'user', ['allow_temp_password' => true]],
        ['POST', '/account/password', [C\Account::class, 'savePassword'], 'user', ['allow_temp_password' => true]],
        ['POST', '/account/sign-out-others', [C\Account::class, 'signOutOthers'], 'user'],
        ['GET', '/courses', [C\Courses::class, 'index'], 'user'],
        ['GET', '/courses/{id}', [C\Courses::class, 'show'], 'user'],
        ['GET', '/courses/{id}/news', [C\Courses::class, 'news'], 'user'],
        ['GET', '/open/{id}', [C\Courses::class, 'open'], 'user'],
        ['GET', '/media/{id}/{ticket:[0-9a-f]{40}}/{path:.+}', [Lite\Media::class, 'serve'], 'public'],

        ['GET', '/courses/new', [C\Manage::class, 'newCourse'], 'organiser'],
        ['GET', '/courses/{id}/edit', [C\Manage::class, 'editCourse'], 'organiser'],
        ['POST', '/courses/save', [C\Manage::class, 'saveCourse'], 'organiser'],
        ['POST', '/courses/{id}/delete', [C\Manage::class, 'deleteCourse'], 'admin'],
        ['GET', '/courses/{id}/section', [C\Manage::class, 'editSection'], 'organiser'],
        ['POST', '/courses/{id}/section', [C\Manage::class, 'saveSection'], 'organiser'],
        ['GET', '/courses/{id}/resource', [C\Manage::class, 'editResource'], 'organiser'],
        ['POST', '/courses/{id}/resource', [C\Manage::class, 'saveResource'], 'organiser'],
        ['GET', '/courses/{id}/news/edit', [C\Manage::class, 'editNews'], 'organiser'],
        ['POST', '/courses/{id}/news', [C\Manage::class, 'saveNews'], 'organiser'],
        ['POST', '/courses/{id}/move', [C\Manage::class, 'move'], 'organiser'],

        ['GET', '/students', [C\Students::class, 'index'], 'organiser'],
        ['GET', '/students/new', [C\Students::class, 'create'], 'organiser'],
        ['POST', '/students/new', [C\Students::class, 'store'], 'organiser'],
        ['POST', '/students/bulk', [C\Students::class, 'bulk'], 'organiser'],
        ['GET', '/students/log', [C\Students::class, 'log'], 'organiser'],
        ['GET', '/students/export', [C\Students::class, 'export'], 'organiser'],
        ['GET', '/students/{id}', [C\Students::class, 'show'], 'organiser'],
        ['POST', '/students/{id}', [C\Students::class, 'act'], 'organiser'],

        ['GET', '/system', [C\System::class, 'index'], 'admin'],
        ['GET', '/system/staff', [C\System::class, 'staff'], 'admin'],
        ['POST', '/system/staff', [C\System::class, 'saveStaff'], 'admin'],
        ['GET', '/system/settings', [C\System::class, 'settings'], 'admin'],
        ['POST', '/system/settings', [C\System::class, 'saveSettings'], 'admin'],
    ],
    'nav' => [
        ['key' => 'home', 'label' => 'nav.home', 'path' => '/', 'icon' => 'home', 'role' => 'user', 'order' => 10, 'mobile' => true],
        ['key' => 'courses', 'label' => 'nav.courses', 'path' => '/courses', 'icon' => 'courses', 'role' => 'user', 'order' => 20, 'mobile' => true],
        ['key' => 'students', 'label' => 'nav.students', 'path' => '/students', 'icon' => 'people', 'role' => 'organiser', 'order' => 40, 'mobile' => true],
        ['key' => 'system', 'label' => 'nav.system', 'path' => '/system', 'icon' => 'gear', 'role' => 'admin', 'order' => 90],
    ],
    'tabs' => [ // tabs of the Students page
        ['key' => 'list', 'label' => 'students.tab_list', 'path' => '/students', 'order' => 20],
        ['key' => 'log', 'label' => 'students.tab_log', 'path' => '/students/log', 'order' => 80],
    ],
    'jobs' => [
        ['key' => 'core.tickets', 'every' => 3600, 'run' => [Lite\Media::class, 'sweepTickets']],
        ['key' => 'core.housekeeping', 'at' => '03:40', 'run' => [Lite\Jobs::class, 'housekeeping']],
        ['key' => 'core.backup', 'at' => '03:10', 'run' => [Lite\Backup::class, 'nightly']],
    ],
];
