# Changelog

## Unreleased
- Recordings on phones start by themselves (Android). On iPhones, where Zoom does not allow that, the black picture says where to tap.
- A loading sign covers the black picture of the phone player until the video is about to start (`data-cover` in app.js).
- Class page: "Mark as ended" is at the top beside "Start in Zoom" once the class time has come, not hidden under Change.
- Zoom: links for students and co-hosts are made right after a class is created, and the class page shows them by itself when they are ready.
  When Zoom refuses, the co-host part says why. `data-refresh` keeps opened parts open and stops when the work is done.
- Students list: "Add course" beside the courses of each student. The dialog shows what the student has and takes several new courses at once
  (`data-many`, `data-have` for confirm dialogs).
- New plugin `payments`: an administrator adds the next class date of a course and ticks who paid, on a phone too, with an optional slip.
- Recordings of a class with a list are only for the students on it. Somebody added after the class can watch, and is not absent.
- Class form: the payment date is a green box, so it stands out.
- Zoom classes can be for some students only ("Who can join"). Only they get a link; others see why and do not count as absent. Any plugin
  can offer such a list: `zoom.fields`, `zoom.audience`, `zoom.invited`, `zoom.not_listed` in docs/plugins.md.
- More room between lines of text: one spacing scale (`--s1` to `--s6`) for the core and the plugins, taller lines, larger list and
  table rows, clear gaps after headings, labels and tabs. `--gap` is gone: use the scale in your own CSS.
- Phones: filters in two columns, the tick box beside the student's name, class buttons no longer run off the screen.
- Home page: the organisers' "Waiting for you" list is gone, and with it the `staff.todo` hook. Waiting requests still show as a
  number on Students.
- Students list: buttons at the end of each row to revoke, restore or give access, make a new password and delete. After the
  action you are back in the same filtered list.
- New confirm dialog with a title, the course to choose when there are several, and a clear main button. Buttons can carry their
  own question (`data-confirm`, `data-title`, `data-pick` ...), so one form can serve a whole table.
- Phones: calmer pages. On the course page the recordings come right after the title, then the topics, then the news. Courses are short
  lines with a small picture, lists of students, attendance, classes and logs are short cards, the bar of a running class is one line.
- Long course, topic and announcement texts show their first paragraph; the rest opens with one tap (`split_lead()`).
- `course.side` is now drawn before the topics; what it prints should be one element with the classes `split-side split-first`.
- Recordings on phones: Zoom's phone player has no header, so our strip covered the video. The box now shows exactly the video.
  On computers the empty strip above the video is gone.
- A logo that is set but missing shows the site name as text, not a broken picture. The example config starts without a logo.
- `htaccess.txt` in the site folder: own lines for the web server.
- Behind a proxy such as Cloudflare, `http://` addresses now lead to `https://`.
- New footer: about text, groups of links, small links and the languages, all from `footer` in the site config.
- `tools/shoot.mjs --do "<js>"` runs a click before the screenshot.

## 1.0.0 (2026-12-22, preview)
- First version: kernel, courses, slides and files, announcements, students and access, system page, command line,
  Moodle import. Plugins: registration, zoom, google-sheets.
