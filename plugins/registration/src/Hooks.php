<?php
declare(strict_types=1);

namespace LitePlugin\Registration;

use Lite\{App, View};

final class Hooks
{
    public static function counts(array $c): array
    {
        $n = Requests::waiting();
        $c['students'] = ($c['students'] ?? 0) + $n;
        $c['tab.requests'] = $n;
        return $c;
    }

    public static function todo(array $list): array
    {
        if ($n = Requests::waiting()) {
            $list[] = ['icon' => 'people', 'text' => t($n === 1 ? 'registration.todo_one' : 'registration.todo', ['n' => $n]), 'url' => url('/students/requests')];
        }
        return $list;
    }

    /** The number may register again after the account is gone. */
    public static function userDeleting(array $u): void
    {
        App::db()->run('DELETE FROM registration_requests WHERE user_id = ? OR phone = ?', [$u['id'], (string)$u['phone']]);
        Requests::changed();
    }

    public static function wipe(): void
    {
        App::db()->run('DELETE FROM registration_requests');
        Requests::changed();
    }

    public static function loginLink(array $data): string
    {
        return App::setting('registration.courses', []) ? View::render('registration::login-link') : '';
    }
}
