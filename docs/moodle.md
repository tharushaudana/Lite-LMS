# Coming from Moodle

`php bin/lite import:moodle /path/to/moodle` reads the database settings from Moodle's `config.php` and copies into an empty
Lite-LMS. Moodle is opened in a read-only transaction and none of its code runs. Try `--dry` first. `--replace` empties
Lite-LMS (after a backup) and imports again, so you can rehearse as often as you like and do the last run at the switch.

| Copied | Notes |
|---|---|
| Users | Same ids and usernames. Passwords keep working. Site admins become admins, teachers and managers organisers |
| Courses, sections, order, hidden state, course picture | Text is cleaned to simple HTML |
| Course access | Suspended becomes "revoked" |
| Files, folders of HTML (slides), links, pages | The same file in many decks is stored once |
| Announcements | First post of each discussion in the news forum |

Not copied: quizzes, assignments, grades, other forums, badges, logs. The command lists what it skipped. To bring data of
your own Moodle plugins, write a small plugin with the `moodle.import` hook.
