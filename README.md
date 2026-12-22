# Lite-LMS

A small, fast learning site for class organisers: courses, slides and files, live Zoom classes with attendance, student
access per course, WhatsApp messages. It runs on the cheapest PHP hosting, with no framework, no build tools and no
database server.

- **Light.** A normal page takes 2 to 8 small database queries and about 60 KB on the first visit, about 5 KB after it.
- **Cheap to host.** Plain PHP 8.2+ (8.4 advised) and SQLite. No Redis, Node, Docker or root needed.
- **Calm when a class starts.** Join links are made ahead of time, so the click is one lookup and a redirect.
- **Files without PHP.** The web server sends slides and files itself, still only to people with access.
- **Made to be changed.** Your settings, brand, wording and plugins live in your own *site folder*. Updating the core never
  touches them. A plugin is one folder with one manifest.
- **Safe defaults.** Uploaded slides run in a sandbox, every route states who may open it, templates escape by default.

Status: first version, used in a preview by its first organisation. Expect changes before 1.1.

## Start

```bash
git clone https://github.com/tharushaudana/Lite-LMS.git && cd Lite-LMS
mkdir -p ../my-site && cp config/config.example.php ../my-site/config.php   # edit name, url, data
export LITE_SITE="$(cd ../my-site && pwd)"
php bin/lite install
php bin/lite user:add admin "Your Name" admin
php -S 127.0.0.1:8080 -t public bin/dev-server.php                          # with url http://127.0.0.1:8080
```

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

Plugins in this repo: `registration` (public sign-up form with approval), `zoom` (classes, personal links, attendance,
recordings), `google-sheets` (students and attendance in a spreadsheet).

MIT licence. The Yaldevi font is under the SIL Open Font License (`assets/font/yaldevi-OFL.txt`).
