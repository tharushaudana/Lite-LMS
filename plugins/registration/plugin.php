<?php
// Public registration form (/register) and the "Requests" tab where organisers turn a request into an account.
use LitePlugin\Registration as P;

return [
    'title' => 'Registration', 'version' => '1.0.0', 'about' => 'People ask for a place on a public form. An organiser creates the account with one press.',
    'requires' => '1.0',
    'routes' => [
        ['GET', '/register', [P\Form::class, 'show'], 'public'],
        ['POST', '/register', [P\Form::class, 'send'], 'public'],
        ['GET', '/students/requests', [P\Requests::class, 'index'], 'organiser'],
        ['POST', '/students/requests/{id}', [P\Requests::class, 'act'], 'organiser'],
    ],
    'tabs' => [['key' => 'requests', 'label' => 'registration.tab', 'path' => '/students/requests', 'order' => 10]],
    'hooks' => [
        'nav.counts' => [P\Hooks::class, 'counts'],
        'staff.todo' => [P\Hooks::class, 'todo'],
        'user.deleting' => [P\Hooks::class, 'userDeleting'],
        'moodle.wipe' => [P\Hooks::class, 'wipe'],
        'slot:login.bottom' => [P\Hooks::class, 'loginLink'],
    ],
    'settings' => [
        ['key' => 'courses', 'label' => 'registration.set_courses', 'hint' => 'registration.set_courses_hint', 'type' => 'lines', 'default' => []],
        ['key' => 'multiple', 'label' => 'registration.set_multiple', 'type' => 'bool', 'default' => false],
        ['key' => 'lang', 'label' => 'registration.set_lang', 'hint' => 'registration.set_lang_hint', 'default' => ''],
        ['key' => 'intro', 'label' => 'registration.set_intro', 'hint' => 'registration.set_text_hint', 'type' => 'textarea', 'default' => ''],
        ['key' => 'notice', 'label' => 'registration.set_notice', 'hint' => 'registration.set_text_hint', 'type' => 'textarea', 'default' => ''],
        ['key' => 'agreement', 'label' => 'registration.set_agreement', 'hint' => 'registration.set_agreement_hint', 'type' => 'textarea', 'default' => ''],
    ],
];
