# Google Sheets

Copies every course to a private Google Sheet: one tab per course (the tab name is the course code), one row per
student, one column per class. It goes one way, from the LMS to the sheet. Each sync rewrites the course tabs. Only the
**Notes** column is kept; it follows the student ID. Other tabs in the spreadsheet are never touched.

## Setup

1. In Google Cloud, make a project, turn on the **Google Sheets API** and create a **service account** without any role.
   Create a JSON key for it.
2. Put the key next to your `config.php`, outside the web root, for example `<site>/secrets/google.json`, mode 600.
3. Share the spreadsheet with the address of the service account as **Editor**. Share it with nobody outside the team: it
   holds names, phone numbers and attendance.
4. In `config.php`:

```php
'google-sheets' => [
    'enabled' => true,                                  // anything else: no call to Google is ever made
    'spreadsheet' => 'https://docs.google.com/spreadsheets/d/.../edit',   // address or id
    'key_file' => __DIR__ . '/secrets/google.json',     // or 'client_email' => '...', 'private_key' => '...'
],
```

5. Run `php bin/lite sheets:sync`, or press **Sync now** in Students > Spreadsheet.

A test copy of your site must not have `'enabled' => true`: it would overwrite the sheet of the real one.

## Attendance from other plugins

This plugin does not know how classes are held. A plugin that records attendance adds it with the filter
`attendance.table`:

```php
'hooks' => ['attendance.table' => [P\Hooks::class, 'attendanceTable']],

/** @param array{classes:list<array>,marks:array} $t */
public static function attendanceTable(array $t, int $courseId): array
{
    // Classes that have started, any order. "live" is optional.
    $t['classes'][] = ['id' => 7, 'at' => 1767171600, 'title' => 'Lesson 1', 'live' => false];
    // marks[user id][class id]: 'present', 'late', 'partial', 'absent' or 'none' (was not in the course
    // yet: stays empty and does not count). A missing mark counts as absent.
    $t['marks'][12][7] = 'present';
    return $t;
}
```

Keep existing entries of `$t`: several plugins may add classes, so class ids must not clash (use a prefix such as
`'zoom-7'` if yours can). If the filter throws an error, the sync stops before anything is written.
