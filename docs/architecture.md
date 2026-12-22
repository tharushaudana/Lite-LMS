# Architecture

## One request
1. The web server sends `/_build/*` (CSS, JS, font, banners; names contain a hash, cached one year) and course files with a
   valid ticket itself. Everything else goes to `public/index.php`.
2. `core/bootstrap.php` registers a small autoloader. `App::manifest()` loads one compiled PHP array with all routes, hooks,
   menus and jobs of the core and the enabled plugins. OPcache keeps it in memory, so 1 or 20 plugins cost the same.
3. `Router` finds the route. Its access level is checked, for POST also the form token, then one static controller method
   turns a `Request` into a `Response`.
4. The response is sent and the connection closed (`litespeed_finish_request` or `fastcgi_finish_request`). After that:
   last-seen times, view counts, and up to 5 seconds of waiting jobs, at most every 20 seconds.

Plugin classes load only when their route, hook or job runs.

## Data
- **SQLite in WAL mode**, one file in `<data>/lite.sqlite`: readers never wait for the writer. There is no database user
  or connection that a shared host could limit. All writes that belong together use `DB::tx()` (`BEGIN IMMEDIATE`, 5 s wait).
- Course access is one indexed row (`enrolments`). It is read on every request, so revoking works at once.
- Times are unix seconds in UTC; the site's time zone is used only for display.
- `audit` keeps who changed which student's access and why. Page views are not logged row by row.

## Course files
`Media::url()` is called only after an access check. It creates an empty file `<data>/tickets/<media id>-<token>` and
returns `/media/<media id>/<token>/index.html`. The `.htaccess` rule sends a file only when that ticket exists, so a deck
with 200 parts needs PHP once. The token is an HMAC of file, user and a 6-hour window: links stay the same for a while
(browser cache works) and cannot be guessed. Revoking access deletes the user's tickets; an hourly job deletes old ones.
Without the rewrite rules or links, `Media::serve()` does the same in PHP.

## Background work
`Jobs::push()` puts work in a table; repeating jobs come from the manifests. `bin/lite cron` runs them, and so do normal
requests after their response, so nothing waits for a 15-minute cron. A file lock allows one runner. Failed jobs come back
after 1, 4, 16 ... minutes, at most 7 times.

## Front end
Server-made HTML, one CSS file, one small script. The next page feels instant because the browser fetches it early
(Speculation Rules, sent as a header), Back uses the browser's page cache, and view transitions soften the change. Older
browsers simply load pages the normal way.

## Security
The full standard with sources is in [research/security.md](research/security.md). What the kernel does:

| Topic | How |
|---|---|
| Passwords | bcrypt cost 10 over SHA-384 (no 72 byte limit). Hashes from Moodle are accepted and replaced at the next sign-in |
| Sign-in limits | per account and address, per account, per address (high, because phones share addresses). A device that signed in before has its own counter, so strangers cannot lock the owner out |
| Sessions | random token, only its SHA-256 in the database; `__Host-Http-`, HttpOnly, Secure, SameSite=Lax; ended on password change or reset |
| Forms | `Sec-Fetch-Site`, then `Origin`, then a token tied to the session |
| Pages | templates escape; Content-Security-Policy with a nonce and no `'self'` for scripts; no inline styles |
| Author text | rebuilt from an allow-list (`Html::clean`) when saved |
| Uploads | known types only, outside the web root, generated folder; HTML runs in a sandbox without our origin |
| Logs | no names, numbers, tokens or request bodies; errors show only a reference |
| Plugins | trusted code, installed by file only; `plugin:check` lists risky places |

Known gaps in 1.0, compared with the standard: no second factor for staff; temporary passwords do not expire; no password
question before deleting or exporting; password minimums are 8 (students) and 12 (staff) with a short block list; bcrypt instead of
Argon2id (it costs less memory on small hosts); no limit on password checks at the same time; backups are not encrypted. The
Zoom and Google plugins were tested with stand-ins, not yet with the real services.
