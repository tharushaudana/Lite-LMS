<?php
return [
    'tab' => 'Spreadsheet', 'sync' => 'Sync now', 'working' => 'Syncing', 'open' => 'Open the spreadsheet',
    'about' => 'Students and attendance are copied to a private Google Sheet, one tab per course. Write only in the Notes column there: everything else is replaced by the next sync.',
    'last' => 'Last sync:', 'nightly_on' => 'It also runs every night.', 'nightly_off' => 'The nightly sync is off (System, Settings).',
    'result' => 'Result', 'copied' => 'Details', 'ok' => 'Copied', 'failed' => 'Failed', 'no_log' => 'No syncs yet.',
    'by_manual' => 'Organiser', 'by_nightly' => 'Every night', 'by_command' => 'Command line',
    'off' => 'The spreadsheet sync is turned off on this site. Nothing is sent to Google. To turn it on, set "enabled" to true for google-sheets in config.php.',
    'not_ready' => 'The spreadsheet or the Google key is not set yet. See plugins/google-sheets/README.md.',
    'bad_key' => 'The Google key could not be read or used. Check key_file in config.php.',
    'busy' => 'Another sync is running. Try again in a minute.', 'no_courses' => 'There are no courses to copy.',
    'share' => 'Is the spreadsheet shared with {email} as Editor?',
    'sheet_note' => "Copied from {site} (Students, Spreadsheet), every night and on demand.\nEvery column except Notes is replaced by each sync: write only in Notes.\nPurple rows: never signed in.",
    'set_nightly' => 'Copy students and attendance to the spreadsheet every night at 12:00 AM',
    'no_header' => 'The tab {tab} has rows but no "Notes" and "Student ID" header. Nothing was written, so no note is lost. Put the headers back, or empty the tab.',
    'bad_answer' => 'Google did not send all tabs. Nothing was written.',
];
