# Changelog

## Unreleased
- More room between lines of text: one spacing scale (`--s1` to `--s6`) for the core and the plugins, taller lines, larger list and
  table rows, clear gaps after headings, labels and tabs. `--gap` is gone: use the scale in your own CSS.
- Phones: filters in two columns, the tick box beside the student's name, class buttons no longer run off the screen.
- Home page: the organisers' "Waiting for you" list is gone, and with it the `staff.todo` hook. Waiting requests still show as a
  number on Students.
- Students list: buttons at the end of each row to revoke, restore or give access, make a new password and delete. After the
  action you are back in the same filtered list.
- New confirm dialog with a title, the course to choose when there are several, and a clear main button. Buttons can carry their
  own question (`data-confirm`, `data-title`, `data-pick` ...), so one form can serve a whole table.
- `htaccess.txt` in the site folder: own lines for the web server.
- Behind a proxy such as Cloudflare, `http://` addresses now lead to `https://`.
- New footer: about text, groups of links, small links and the languages, all from `footer` in the site config.
- `tools/shoot.mjs --do "<js>"` runs a click before the screenshot.

## 1.0.0 (2026-12-22, preview)
- First version: kernel, courses, slides and files, announcements, students and access, system page, command line,
  Moodle import. Plugins: registration, zoom, google-sheets.
