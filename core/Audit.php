<?php
declare(strict_types=1);

namespace Lite;

/** Access and account history shown in Students > Log. */
final class Audit
{
    public static function add(string $action, ?array $user = null, ?int $courseId = null, string $note = '', ?string $subject = null): void
    {
        App::db()->insert('audit', [
            'at' => time(), 'actor_id' => Auth::user()['id'] ?? null, 'action' => $action, 'user_id' => $user['id'] ?? null,
            'course_id' => $courseId, 'subject' => mb_substr($subject ?? ($user ? Users::label($user) : ''), 0, 200),
            'note' => mb_substr($note, 0, 300),
        ]);
    }
}
