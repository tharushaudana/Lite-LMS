# The plan, and why

Research first (`docs/research/`), then these decisions. Numbers in brackets point to the research notes.

## The problem in one paragraph
Small class organisers need six things: a list of students, access per course, a place for slides and files, a link to
tonight's class, attendance, and WhatsApp. They get them from a general system made for universities. One page there costs 60
to 140 database queries and loads hundreds of PHP files. On cheap shared hosting, with one processor core and a database
that slows down or blocks heavy accounts, the site fails exactly when a class starts and everybody arrives together. The
usual answers (a bigger server, Redis, someone to run it) cost more than the classes earn. See
[research/problem.md](research/problem.md).

## Decisions
| Question | Decision | Why |
|---|---|---|
| Framework | none, plain PHP | A framework boots more code than our whole request. No packages also means no supply chain to watch |
| Database | SQLite, WAL, on local disk | No connection limits, no database server to overload; reads take microseconds. One writer at a time is plenty: a write takes well under 1 ms |
| Files | web server sends them after one check by PHP | A slide deck has 100 to 230 parts; that would be as many PHP runs per student |
| Class start | personal links made before class by jobs | The rush becomes one lookup and a redirect per student, no calls to Zoom |
| Instant pages | early loading by the browser, back/forward cache, tiny pages | Gives the feel of an app without the weight and bugs of one |
| Background work | small steps after responses, plus cron | Many hosts allow cron only every 15 minutes |
| Extending | plugins with a compiled manifest, site folder outside the core | Adding features must not slow every page or block updates |
| Uploaded HTML | sandboxed, separate origin | Slides are programs; they may never act as the signed-in user |
| Design | time leads, plain lists | Students come to join or to catch up. See the `lite-ui` skill |

## Left out on purpose
Service worker and offline mode (stale pages about access are worse than none), single-page app, HTML caching at a CDN (every
page is personal), a page builder, a plugin shop with one-click install (uploading code through the web is the most common way
such sites are broken into).

## Limits to know
- One server. SQLite in WAL mode does not work on network drives or across several web servers.
- MySQL is not supported in version 1. All SQL is in plain statements through `DB`, so it can be added when someone needs it.
- Meant for up to some thousands of students and some hundreds at the same moment.

## Later
Second factor for staff, payments with receipt upload, quizzes, parents' view, e-mail for those who want it, encrypted backups to
other storage, other video services beside Zoom. Each as a plugin where possible.
