<?php
// "Payments": tick who paid for a class day. The Zoom plugin then makes links only for those students.
use LitePlugin\Payments as P;

return [
    'title' => 'Payments', 'version' => '1.0.0', 'requires' => '1.0', 'needs' => ['zoom'],
    'about' => 'Tick the students who paid for a class day, with an optional slip. Classes can be only for them.',
    'routes' => [
        ['GET', '/payments', [P\Pages::class, 'index'], 'admin'],
        ['GET', '/payments/course/{id}', [P\Pages::class, 'course'], 'admin'],
        ['POST', '/payments/course/{id}', [P\Pages::class, 'addDate'], 'admin'],
        ['GET', '/payments/{id}', [P\Pages::class, 'date'], 'admin'],
        ['POST', '/payments/{id}', [P\Pages::class, 'mark'], 'admin'],
        ['POST', '/payments/{id}/delete', [P\Pages::class, 'deleteDate'], 'admin'],
        ['GET', '/payments/{id}/{user}', [P\Pages::class, 'slip'], 'admin'],
        ['GET', '/payments/{id}/{user}/file', [P\Pages::class, 'slipFile'], 'admin'],
        ['POST', '/payments/{id}/{user}/remove', [P\Pages::class, 'removeSlip'], 'admin'],
    ],
    'nav' => [['key' => 'payments', 'label' => 'payments.nav', 'path' => '/payments', 'icon' => 'cash', 'role' => 'admin', 'order' => 35, 'mobile' => true]],
    'hooks' => [
        'slot:zoom.fields' => [P\Hooks::class, 'field'], 'zoom.audience' => [P\Hooks::class, 'audience'], 'zoom.invited' => [P\Hooks::class, 'invited'],
        'zoom.not_listed' => [P\Hooks::class, 'notListed'], 'user.deleting' => [P\Hooks::class, 'userDeleting'], 'course.deleting' => [P\Hooks::class, 'courseDeleting'],
    ],
];
