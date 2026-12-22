<?php
declare(strict_types=1);

namespace Lite;

/** Who may open which course. All checks go through here. */
final class Access
{
    /** A student needs an active enrolment in a visible course; organisers and admins see every course. */
    public static function canOpen(?array $user, int $courseId): bool
    {
        if ($user === null) {
            return false;
        }
        if ($user['role'] !== 'student') {
            return true;
        }
        return (bool)App::db()->val("SELECT 1 FROM enrolments e JOIN courses c ON c.id = e.course_id
            WHERE e.user_id = ? AND e.course_id = ? AND e.status = 'active' AND c.visible = 1", [$user['id'], $courseId]);
    }

    /** The course for the signed-in user, or a 404 / "access is paused" page. */
    public static function course(int $courseId): array
    {
        $u = Auth::user();
        $c = App::db()->one('SELECT c.*, e.status AS my_status FROM courses c
            LEFT JOIN enrolments e ON e.course_id = c.id AND e.user_id = ? WHERE c.id = ?', [$u['id'] ?? 0, $courseId]);
        if ($c === null) {
            throw new HttpError(404);
        }
        if (!Auth::isStaff()) {
            if ($c['my_status'] === null || !$c['visible']) {
                throw new HttpError(404); // do not reveal that the course exists
            }
            if ($c['my_status'] !== 'active') {
                throw new HttpError(403, t('course.paused', ['course' => $c['code']]));
            }
        }
        return $c;
    }

    /** @return list<int> ids of the students who have access now */
    public static function activeStudents(int $courseId): array
    {
        return array_map('intval', App::db()->col("SELECT e.user_id FROM enrolments e JOIN users u ON u.id = e.user_id
            WHERE e.course_id = ? AND e.status = 'active' AND u.status = 'active' AND u.role = 'student' ORDER BY u.student_id", [$courseId]));
    }

    /**
     * Give, take away or give back access. "revoked" keeps everything (views, attendance) and works at once.
     * Plugins hear "access.changed" (user, course, status, previous status).
     */
    public static function set(array $user, array $course, string $status, string $note = ''): void
    {
        $now = time();
        $old = App::db()->tx(static function (DB $db) use ($user, $course, $status, $now): ?string {
            $old = $db->val('SELECT status FROM enrolments WHERE user_id = ? AND course_id = ?', [$user['id'], $course['id']]);
            $db->run('INSERT INTO enrolments(user_id, course_id, status, created_at, updated_at) VALUES(?, ?, ?, ?, ?)
                ON CONFLICT(user_id, course_id) DO UPDATE SET status = excluded.status, updated_at = excluded.updated_at',
                [$user['id'], $course['id'], $status, $now, $now]);
            return $old;
        });
        if ($status === 'revoked') {
            Media::dropTickets((int)$course['id'], (int)$user['id']); // also when repeated: the first try may have been cut off
        }
        if ($old === $status) {
            return;
        }
        Audit::add($status === 'revoked' ? 'access.revoke' : ($old === null ? 'access.give' : 'access.restore'), $user, (int)$course['id'], $note);
        App::fire('access.changed', $user, $course, $status, $old);
    }
}
