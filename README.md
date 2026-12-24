# Lite-LMS

[![tests](https://github.com/tharushaudana/Lite-LMS/actions/workflows/tests.yml/badge.svg)](https://github.com/tharushaudana/Lite-LMS/actions)

A small, fast learning site for class organisers: courses, slides and files, live Zoom classes with attendance, student
access per course, WhatsApp messages. It runs on the cheapest PHP hosting, with no framework, no build tools and no
database server.

![Home page of a student with a running class](docs/img/home.png)

| Course on a phone | Students, for organisers |
|---|---|
| <img src="docs/img/course-phone.png" alt="Course page on a phone" width="260"> | <img src="docs/img/students.png" alt="List of students with course access" width="620"> |

## What it does

- **Courses:** topics with slides (HTML decks), files, links and pages; announcements; "new" marks for each student.
- **Students:** accounts with student IDs, access per course that can be revoked and restored, filters, CSV, a log of who did what.
- **Sign-up form:** requests that an organiser approves, with a ready WhatsApp message (`registration` plugin).
- **Live classes:** Zoom meetings with a personal link per student, guest link, attendance and recordings (`zoom` plugin). Its
  practice mode works without a Zoom account.
- **Payments:** tick who paid for a class day, with an optional slip; a class can be for those students only (`payments` plugin).
- **Spreadsheet:** students and attendance in a Google Sheet, every night or on a button (`google-sheets` plugin).
- **English and Sinhala**, light and dark, made for phones first.
- **Moodle import:** users, courses, files and announcements; Moodle is only read.

## Why it is different

- **Light.** A normal page takes 2 to 8 small database queries and about 60 KB on the first visit, about 5 KB after it.
- **Cheap to host.** Plain PHP 8.2+ (8.4 advised) and SQLite. No Redis, Node, Docker or root needed.
- **Calm when a class starts.** Join links are made ahead of time, so the click is one lookup and a redirect.
- **Files without PHP.** The web server sends slides and files itself, still only to people with access.
- **Made to be changed.** Your settings, brand, wording and plugins live in your own *site folder*. Updating the core never
  touches them. A plugin is one folder with one manifest.
- **Safe defaults.** Uploaded slides run in a sandbox, every route states who may open it, templates escape by default.

Status: young, and the live site of its first organisation since December 2026. Read the [changelog](CHANGELOG.md) before you update.

## Try it

You need PHP 8.2+ with pdo_sqlite, mbstring, dom, curl, openssl, fileinfo and zip.

```bash
git clone https://github.com/tharushaudana/Lite-LMS.git && cd Lite-LMS
mkdir -p ../my-site && cp config/config.example.php ../my-site/config.php   # edit name, url, data
export LITE_SITE="$(cd ../my-site && pwd)"
php bin/lite install
php bin/lite user:add admin "Your Name" admin
php -S 127.0.0.1:8080 -t public bin/dev-server.php                          # with url http://127.0.0.1:8080
```

After you turn a plugin on in `config.php`: `php bin/lite migrate && php bin/lite build`.

On a real host: [docs/install.md](docs/install.md). Coming from Moodle: `php bin/lite import:moodle /path/to/moodle`
([docs/moodle.md](docs/moodle.md)).

## Read more

| | |
|---|---|
| [docs/customising.md](docs/customising.md) | Brand, wording, templates, settings, without editing the core |
| [docs/plugins.md](docs/plugins.md) | Write a plugin |
| [docs/architecture.md](docs/architecture.md) | How it works and why it is fast |
| [docs/plan.md](docs/plan.md) | Decisions, what is in version 1, what comes later |
| [docs/research/](docs/research/) | The problems of small organisations with Moodle-like systems, performance and security research |
| [AGENTS.md](AGENTS.md) | Rules for coding agents and people who change the code |
| [SECURITY.md](SECURITY.md) | Report a security problem |

Bugs and ideas: [open an issue](https://github.com/tharushaudana/Lite-LMS/issues). Before you change code, read
[CONTRIBUTING.md](CONTRIBUTING.md).

MIT licence. The Yaldevi font is under the SIL Open Font License (`assets/font/yaldevi-OFL.txt`).
