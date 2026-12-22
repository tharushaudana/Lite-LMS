# Performance research and decisions

Checked: December 2026. Scope: plain PHP, server-rendered pages, SQLite by default, shared cPanel hosting (LiteSpeed or
Apache, 1 CPU core, no root, no Redis, 15 minute cron), Cloudflare free plan in front.

Labels used below:

- **[doc]** stated by the primary source linked in the text or in [Sources](#sources).
- **[measured]** measured by us on a developer PC (Windows, PHP 8.2, SQLite 3.39.2). Good for ratios, not for promises
  about a shared host.
- **[reasoned]** our conclusion from the documented facts. No source states it directly.
- **[unverified]** we could not confirm it. Test it on the target host before relying on it.

## The short version

1. The database is not the bottleneck. An indexed query costs microseconds. The limits are CPU time for logins,
   the number of PHP requests running at once, and the network distance to the origin server.
2. The two things that can ruin a class start are slow password hashing and calling a video provider's API inside the
   join click. Keep the first cheap and move the second out of the request.
3. The feeling of speed comes from prefetching the next page, a tiny page weight, immutable assets and a working
   back/forward cache. It does not come from a JavaScript framework.
4. Shared hosts often have an old SQLite. Do not use new SQL syntax without a version check.

## Decisions

Ranked by effect on this project.

| # | Technique | Decision | Why | Exact setting |
|---|---|---|---|---|
| 1 | No external API call in the join click | Adopt | A slow call holds a PHP worker. 100 at once uses up the worker limit. | Create personal join links ahead of time (queue job). The click is 1 to 2 reads, a 302, then one small write. |
| 2 | bcrypt cost 10, set explicitly | Adopt | PHP 8.4 and later default to cost 12, which is 4 times the CPU. | `password_hash($p, PASSWORD_BCRYPT, ['cost' => 10])` |
| 3 | Long login sessions | Adopt | A student who is still logged in costs no hash at class start. | 30 day rolling cookie, token stored hashed in the database |
| 4 | Files served by the web server, not PHP | Adopt | One deck is 100+ requests. PHP must see one of them at most. | Ticket files, see [File delivery](#3-file-delivery) |
| 5 | SQLite WAL + `synchronous=NORMAL` | Adopt | Readers and the writer do not block each other. Commits skip the fsync. | `PRAGMA journal_mode=WAL` once at install, `PRAGMA synchronous=NORMAL` per connection |
| 6 | `BEGIN IMMEDIATE` for every write transaction | Adopt | A read that turns into a write can fail at once, and `busy_timeout` does not help. | `$pdo->exec('BEGIN IMMEDIATE')` |
| 7 | `busy_timeout` | Adopt | Waits for the writer instead of failing. | `PRAGMA busy_timeout=5000` |
| 8 | SQLite version check, no `STRICT` in the base schema | Adopt | Enterprise Linux 8 ships 3.26 and 9 ships 3.34. `STRICT` needs 3.37. | Baseline 3.26, feature checks with `sqlite_version()` |
| 9 | Prefetch with Speculation Rules | Adopt | Hides the network round trip to the origin. | `prefetch`, `conservative` for all safe links, `moderate` for main navigation |
| 10 | No side effects on GET | Adopt | Required for row 9, link previews and scanners. | Logout and all changes are POST. Join links ignore `Sec-Purpose: prefetch`. |
| 11 | Private HTML without `no-store` | Adopt | Keeps the back/forward cache working in all browsers. | `Cache-Control: private, no-cache` |
| 12 | Hashed asset names, one year cache | Adopt | Repeat views make no asset requests. | `Cache-Control: public, max-age=31536000, immutable` |
| 13 | One small CSS file, system fonts | Adopt | Cached after the first page. A Sinhala web font costs about 130 KB. | One CSS file under 15 KB compressed |
| 14 | No native PHP sessions, or close them early | Adopt | File sessions lock, so requests from one user queue up. | Own session table. Never `session_start()` on read paths. |
| 15 | Cloudflare zone settings | Adopt | Some defaults rewrite HTML or can cache private files. | See [Cloudflare](#5-cloudflare-free-plan) |
| 16 | Work after the response | Adopt | The user does not wait for logs or queue work. | `litespeed_finish_request()`, else `fastcgi_finish_request()`, else run inline |
| 17 | Compiled config and route arrays | Adopt | OPcache keeps them in shared memory. | `return [...];` file, written to a temp name then `rename()` |
| 18 | Covering indexes on hot paths | Adopt | Avoids the table lookup. | Check with `EXPLAIN QUERY PLAN` |
| 19 | Online backup with `VACUUM INTO` | Adopt | A file copy of a live database can be corrupt. | Nightly, with a fallback for SQLite older than 3.27 |
| 20 | Cross-document View Transitions | Adopt | Two lines of CSS, ignored by old browsers. | `@view-transition { navigation: auto; }`, 150 ms or less |
| 21 | 103 Early Hints | Adopt | One toggle. Helps the first visit when the origin is far away. | `Link: </assets/app.HASH.css>; rel=preload; as=style` |
| 22 | `PRAGMA optimize` | Adopt | Keeps query plans good. | Daily in cron, and after every migration |
| 23 | One application lock around writes | Optional | Fair queue, and avoids a known WAL bug on old versions. | `flock()` on a separate lock file |
| 24 | `WITHOUT ROWID` | Optional | Good for small join tables only. | `enrolments`, `role_members` |
| 25 | ETag / 304 for private HTML | Optional | Saves transfer, not PHP time. | Only on heavy, stable pages |
| 26 | X-Sendfile / X-LiteSpeed-Location | Optional | Good for one file, still one PHP request per file. | Use for single downloads when detected |
| 27 | Larger `cache_size` | Optional | The default 2 MB is enough here. | Leave default |
| 28 | Early flush | Skip | Pages are ready in tens of ms, and it complicates headers and errors. | None |
| 29 | `mmap_size` | Skip | An I/O error becomes a crash, and gains are not certain. | Leave at 0 |
| 30 | Persistent PDO connections | Skip | Opening costs a fraction of a ms. Leaked transactions are a real risk. | None |
| 31 | OPcache preloading | Skip | Needs php.ini access and a server restart. | None |
| 32 | JIT | Skip | The work is I/O and templates, not number crunching. | Leave host default |
| 33 | Inline critical CSS | Skip | Not worth it when all CSS is one small cached file. | None |
| 34 | Prerender by default | Skip | Costs phone memory and more server load than prefetch. | None |
| 35 | Hover or touchstart prefetch script for older browsers | Skip | It depends on the HTTP cache, which private HTML does not use. | None |
| 36 | `unload` handlers | Never | They break the back/forward cache or never run. | Use `pagehide` |

## 1. SQLite

### Connection setup

```sql
-- once, at install
PRAGMA journal_mode = WAL;

-- every connection
PRAGMA busy_timeout = 5000;
PRAGMA synchronous = NORMAL;
PRAGMA foreign_keys = ON;
```

Opening a connection, running three pragmas and one query took 0.35 ms **[measured]**. An indexed two-table join took
0.004 ms. A one-row write transaction took 0.15 ms with `NORMAL` and 4.6 ms with `FULL` **[measured]**.

`NORMAL` in WAL mode cannot corrupt the database, but the last transactions before a power loss may be rolled back
**[doc]**. They survive a PHP crash. This is acceptable for attendance and activity. If a plugin handles payments, use
`PRAGMA synchronous=FULL` for that connection.

### The transaction upgrade trap

`PDO::beginTransaction()` runs a plain `BEGIN`, which is deferred. If the transaction reads first and another request
writes before it does, the write fails with `SQLITE_BUSY`. We saw the failure after 0.3 ms with a 3 second
`busy_timeout` set **[measured]**. Waiting cannot help, because the snapshot is already old.

Rules:

- Every transaction that may write starts with `BEGIN IMMEDIATE`. With it, the timeout works as expected **[measured]**.
- PHP 8.5 has `Pdo\Sqlite::ATTR_TRANSACTION_MODE` for this **[doc]**. On older versions use `exec('BEGIN IMMEDIATE')`,
  `exec('COMMIT')` and `exec('ROLLBACK')`, inside one helper that always rolls back on an exception.
- On PHP 8.2 and 8.3 do not mix these with `$pdo->commit()` or `$pdo->inTransaction()`. PDO only tracks transactions it
  started itself there (PHP source).
- Read-only pages do not open a write transaction.
- Never hold a transaction open during an HTTP call, a mail send or a file upload.
- `BEGIN IMMEDIATE` waited 0.85 s with a 0.7 s timeout in our test. Treat the timeout as approximate.
- Always check for busy errors anyway. WAL mode can still return one when the last connection closes or during crash
  recovery **[doc]**. Retry once, then show a friendly page.

### Version differences on shared hosts

PHP uses the SQLite library it was linked against, often the one from the operating system. **[unverified]** for each
host, so the installer must read `SELECT sqlite_version()`.

| Feature | Needs | Plan |
|---|---|---|
| UPSERT | 3.24 | Safe to use |
| `VACUUM INTO` | 3.27 | Fall back to `SQLite3::backup()` |
| `RETURNING`, `DROP COLUMN` | 3.35 | Do not use in core |
| `STRICT` tables | 3.37 | Do not use in core. Use `CHECK (typeof(x) = 'integer')` where it matters. |
| `PRAGMA optimize=0x10002` | 3.46 | Not needed. Plain `PRAGMA optimize` from cron is enough. |

The AlmaLinux repositories carry 3.26.0 for version 8 and 3.34.1 for version 9 **[doc]**.

### The WAL-reset bug

SQLite 3.7.0 to 3.51.2 has a rare race that can corrupt a WAL database when two connections write or checkpoint at the
same instant. It is fixed in 3.51.3, with backports in 3.44.6 and 3.50.7. The SQLite team could not trigger it without
special test code **[doc]**. Most shared hosts will have an affected version. Whether distributions patched their
packages is **[unverified]**.

What we do:

- Keep WAL. The risk is very small and the benefit is large.
- Offer one `flock()` around all write transactions. Automatic checkpoints run inside a commit, so they are then
  serialised too, which removes the race **[reasoned]**. Use a separate lock file, never the database file.
- Run `PRAGMA quick_check` on each nightly backup copy and alert the admin if it fails.
- Show the SQLite version on the admin health page.

### Other ways to corrupt or lose data

- **Never open the live database file with PHP file functions** (`copy`, `file_get_contents`, `hash_file`, `fopen`).
  On Linux, closing that handle drops the locks SQLite holds in the same process **[doc]**.
- **Do not trust the host's file backup.** It can copy a half-written state **[doc]**. Make our own snapshot and let the
  host back up that file.
- Keep `-wal` and `-shm` next to the database. Never delete, move or rename them on their own.
- **No network filesystem.** WAL needs shared memory on one machine **[doc]**. Some hosts mount home folders over a
  network. The installer should warn if `/proc/mounts` shows NFS. If so, use MySQL.
- Never replace the file while the site is running. Use maintenance mode for a restore.
- Keep the database outside the web root.

### Backup

`VACUUM INTO '/path/backup-20260101.db'` gives a consistent copy while the site runs **[doc]**. The target must not
exist. It reads the whole database, so run it at night. Write to a temporary name, run `quick_check`, then rename.

### Schema and queries

- Use `INTEGER PRIMARY KEY` for normal tables.
- `WITHOUT ROWID` suits small rows with a composite key. The SQLite guide is a row under about 1/20 of a page, so about
  200 bytes with 4 KB pages **[doc]**.
- Put the equality columns first in an index, then the sort column, then the selected columns.
- Many small queries are fine. There is no network round trip per query. The query budget exists to keep code clear and
  to keep MySQL support fast.
- Do not log every click. Store one `last_seen` value and update it at most every 5 minutes.
- A long read stops the WAL from resetting, so it grows **[doc]**. Fetch all rows, close the statement, then render.
  Exports must read in batches.

### Realistic throughput

- SQLite says a site with under 100,000 hits a day should be fine, and calls that conservative **[doc]**. 300 students
  opening 50 pages each is 15,000.
- 100 joins in a minute is under 2 writes a second. Even 100 writes in the same second would take well under a second in
  total at the speed we measured. A shared disk will be slower.
- The practical ceiling is PHP time on one core. At 25 ms of CPU per page, that is 40 pages a second at full load. Plan
  for 20 **[reasoned]**.

## 2. PHP

### Version

PHP 8.2 stops getting security fixes on 31 December 2026 **[doc]**. Code may keep 8.2 syntax for reach, but the
installer should recommend 8.4 or later and warn on 8.2.

### Password hashing on one core

| Hash | Time per check **[measured]** | 100 logins in one minute |
|---|---|---|
| SHA-512 crypt, 10,000 rounds (imported) | 5 ms | 0.5 s CPU |
| Argon2id, 19 MiB, 2 passes | 40 ms | 4 s CPU |
| bcrypt cost 10 | 57 ms | 6 s CPU |
| bcrypt cost 11 | 116 ms | 12 s CPU |
| bcrypt cost 12 (default since PHP 8.4) | 233 ms | 23 s CPU |

A shared core can be two or more times slower. At cost 12, a class start could use most of the core on logins alone.

- `password_verify()` accepts imported `$6$rounds=10000$...` hashes, and `password_needs_rehash()` returns true for them
  **[measured]**. So rehash on login. Users keep their passwords.
- If the old system added a site-wide pepper to passwords, the import must carry that too.
- The first login after an import costs both hashes, about 62 ms. Rehashing after the response makes the page faster but
  uses the same CPU.
- OWASP prefers Argon2id, and accepts bcrypt at cost 10 or more **[doc]**. We use bcrypt because it exists in every PHP
  build. If a site moves to a host without Argon2, nobody could log in.
- bcrypt reads only the first 72 bytes. Reject longer passwords with a clear message.
- Let the installer time the hash and raise the cost to 11 only if it stays under 100 ms.
- Verify against a dummy hash when the user does not exist. Rate limit before hashing, or logins become a cheap way to
  use up the CPU.
- Limit by account plus IP. Many mobile users share one IP, so an IP-only limit can block a whole class.

### Concurrency limits

Many shared hosts run CloudLinux. It limits "entry processes", which are PHP requests running at the same time. The
documented default is 20, and Apache returns error 508 above it. LiteSpeed counts them differently **[doc]**, but still has a limit on PHP
workers. Requests per second is roughly workers divided by response time, so a 1 second API call with 20 workers caps
the site at 20 requests a second. This is why row 1 is first.

### Sessions

PHP file sessions lock the file until the request ends, so requests from one user run one after another **[doc]**. This
hurts most with prefetching. Use our own session: a random token in an `HttpOnly; Secure; SameSite=Lax` cookie, with its
SHA-256 in the database. That is one indexed read, no lock and no write. If a library needs a native session, use
`session_start(['read_and_close' => true])`.

### OPcache

- Compile config, routes, plugin manifests and language strings into PHP files that return arrays.
- Write to a temporary file, `rename()` it, then call `opcache_invalidate($file, true)` if it exists.
- Hosts often keep `validate_timestamps` on with a delay of some seconds. Put the release version in the cache folder
  name, so a deploy never mixes old and new files.
- Command line PHP has a separate OPcache. A deploy script cannot clear the web one.
- Keep few files per request. Aim for under 40 includes. Use a class map, not folder scans.
- Preloading is set in php.ini and runs at server start, so shared hosting users cannot use it **[doc]**.

### Work after the response

```php
function finish_response(): bool
{
    if (function_exists('litespeed_finish_request')) return litespeed_finish_request();
    if (function_exists('fastcgi_finish_request')) return fastcgi_finish_request();
    return false; // Apache CGI: the client waits, so keep the work tiny
}
```

Both functions are documented. The worker stays busy until the script ends, so only do work of a few ms here. Anything
slow goes to the job queue. Cron runs every 15 minutes at best, so a job that must happen sooner should also have a
time-limited run after a normal request.

### Persistent connections

PDO does no cleanup on persistent connections, so locks and transactions can leak into the next request **[doc]**. The
PHP manual says they only persist under Apache module and FPM. Behaviour under LiteSpeed is **[unverified]**. The gain
is under half a ms, so there is no reason to try.

## 3. File delivery

### Options

| Method | Works from `.htaccess` only | Note |
|---|---|---|
| Ticket file and rewrite | Yes on Apache **[measured]**. LiteSpeed **[unverified]**. | No PHP per file |
| `X-LiteSpeed-Location` | Yes, LiteSpeed only **[doc]** | Takes a URI under the web root, not a file path |
| `X-Sendfile` | Only if the host installed `mod_xsendfile` | Do not depend on it |
| `readfile()` in PHP | Yes | Holds a worker for the whole download. Last resort. |

Both header methods still start PHP for each file. They suit a single PDF, not a deck.

### Ticket design

URL: `/f/<token>/<resource>/<path inside the deck>`. The token is in the path, so relative links in a deck work without
changes.

1. PHP checks access once, creates an empty file `_tickets/<token>.<resource>` and redirects to the deck.
2. The web server checks that the file exists and serves everything else on its own.
3. Revoke access by deleting the user's ticket files. The next request gets 403.

```apache
RewriteEngine On

# Direct requests to private folders are refused.
RewriteCond %{ENV:REDIRECT_STATUS} ^$
RewriteRule ^(_store|_tickets)(/|$) - [F]

# Ticket exists: serve the file.
RewriteCond %{DOCUMENT_ROOT}/_tickets/$1.$2 -f
RewriteRule ^f/([0-9a-f]{32})/([a-z0-9]{1,40})/(.+)$ _store/$2/$3 [END,E=PRIV:1]
RewriteRule ^f/ - [F]

Header set Cache-Control "private, max-age=3600" env=PRIV
Header set Cache-Control "private, max-age=3600" env=REDIRECT_PRIV
```

We ran this on Apache 2.4.58. Valid tickets returned 200 with the private header. A wrong token, a wrong resource, a
direct path, an encoded direct path (`%5f`), two `../` attempts and a deleted ticket all failed with 403 or 404.

LiteSpeed needs its own test for `REDIRECT_STATUS`, `[END]` and `Header ... env=`. Its docs use `%{ORG_REQ_URI}` to
block direct access. As a second barrier, give the store folder a long random name at install.

### Make tokens stable

A new random token on every visit changes every URL, so the browser downloads all 100+ files again. Instead derive the
token:

```php
$token = substr(hash_hmac('sha256', "$userId|$resourceId|$version|$accessEpoch", $secret), 0, 32);
```

The URL stays the same between visits, so the browser cache works. `accessEpoch` is a number on the enrolment that goes
up on revoke. The ticket file decides access, not the token. Cron deletes tickets unused for some days, and they are
created again on the next click.

### Rules

- A ticket URL works for anyone who has it until it is deleted. This is fine for class material. For stricter files,
  also match a cookie in a `RewriteCond`.
- Send `Referrer-Policy: same-origin` so the URL does not leak through links in a deck.
- Uploaded HTML runs scripts on our origin. Serve decks from a separate hostname, or send
  `Content-Security-Policy: sandbox allow-scripts`. A sandboxed page has an opaque origin **[doc]**, so web fonts and
  `fetch()` in the deck then need `Access-Control-Allow-Origin`. `SameSite` cookies may not be sent for its files
  **[unverified]**, which is another reason to keep the token in the path.
- Turn off PHP and other handlers in the store folder. Reject server-side file types on upload.
- Every private file response needs `Cache-Control: private`. See the next sections for what happens without it.
- Some LiteSpeed hosts cache static files by default. Send `Cache-Control: private` and test that a deleted ticket
  gives 403 at once.

## 4. Front end

### Prefetch

Support, December 2026 **[doc]**:

| Browser | Speculation Rules prefetch | Prerender | View Transitions between pages |
|---|---|---|---|
| Chrome, Edge, Samsung Internet | Yes (link rules since 121) | Yes | Yes (126) |
| Safari, iOS | Yes from 27.3 | No | Yes (18.2) |
| Firefox | Preview only, URL lists only | No | Yes (162) |

Unsupported browsers ignore the rules. No fallback script is needed. `<link rel="prefetch">` and `fetch()` fallbacks
store pages in the HTTP cache, so they do not help with HTML that must be revalidated. Speculation Rules keep the page
in memory, so they work with private pages **[doc]**.

Send the rules by header. This needs no inline script, and it stops Cloudflare Speed Brain from adding its own:

```
Speculation-Rules: "/assets/speculation.HASH.json"
```

```json
{
  "prefetch": [
    { "where": { "selector_matches": "nav a[data-prefetch]" }, "eagerness": "moderate" },
    { "where": { "and": [
        { "href_matches": "/*" },
        { "not": { "href_matches": ["/logout*", "/class/*", "/f/*", "/download/*", "/admin/*"] } },
        { "not": { "selector_matches": "[download], [target=_blank], .no-prefetch" } }
      ] }, "eagerness": "conservative" }
  ]
}
```

The file must be served as `application/speculationrules+json`. If inline rules are ever used, a strict CSP needs
`'inline-speculation-rules'`.

What eagerness means **[doc]**:

- `conservative`: starts on touch or mouse down. Almost no waste. It gains the time between touch and release.
- `moderate`: on a computer, 200 ms of hover. On phones, links near the last touch, 500 ms after scrolling stops. Up to
  6 prefetches can be held on phones. Each one is a full PHP request on our core.
- `eager`: 10 ms hover, or 50 ms after a link enters the phone screen. Too much load for this project.

Safety:

- Prefetched pages can be up to 5 minutes old in Chrome **[doc]**. After login, logout or a role change, send
  `Clear-Site-Data: "prefetchCache", "prerenderCache"`.
- Requests carry `Sec-Purpose: prefetch`. Do not update `last_seen` or counters for them. When the server is busy, answer
  503. The browser then loads the page normally on click.
- A join link that records attendance must do nothing on a prefetch or for a visitor who is not logged in. Chat apps also
  fetch links for previews.
- Chrome does not speculate with Save-Data or low battery **[doc]**.

### Back/forward cache

- Use `private, no-cache` for HTML. `no-store` can turn the back/forward cache off outside Chrome. Chrome allows it with
  limits: 3 minutes, and only if cookies did not change **[doc]**.
- Because pages can come back after logout, add a small `pageshow` handler. If `event.persisted` is true and a readable
  `logged_in` marker cookie is missing or different, call `location.reload()`.
- Use `no-store` only for pages that show a temporary password or a token.
- No `unload` handlers. Close any open connection on `pagehide`.

### CSS and JavaScript

- One CSS file for the whole app. Compressed HTML plus CSS under about 14 KB fits in the first round trip of a new
  connection **[doc]**. Inlining would send the same CSS on every page.
- One deferred script file. Every main action must work without it.
- Compression: let Cloudflare do it. The free plan uses Zstandard by default and also supports Brotli and Gzip
  **[doc]**.
- INP: under 200 ms is good **[doc]**. Small pages with little script pass easily. Large tables are the risk, so page
  them at 50 rows.

### View Transitions

```css
@media (prefers-reduced-motion: no-preference) {
  @view-transition { navigation: auto; }
  ::view-transition-group(root) { animation-duration: 120ms; }
}
```

Both pages must opt in and be on the same origin. This hides the white flash but does not make the page arrive sooner.

### Fonts

Google's Noto Sans Sinhala Sinhala subset is 130 KB as woff2, before the 30 KB Latin part **[measured]**. That is more
than the whole page budget. Use system fonts:

```css
font-family: system-ui, "Noto Sans Sinhala", "Nirmala UI", "Iskoola Pota", "Sinhala Sangam MN", sans-serif;
```

Which Sinhala fonts each phone has installed is **[unverified]**. Check on the cheapest real phones in use. If a brand
font is wanted, use it for Latin headings only: subset, woff2, under 20 KB, `font-display: swap`, `unicode-range` set.
Sinhala needs more line height than Latin, so use at least 1.6. If a Sinhala font is subset by hand, keep the shaping
tables and the joiner characters U+200C and U+200D, or conjunct letters break.

### ETag and 304 for private pages

PHP must still build the page to compute the ETag, so only transfer is saved. A form token or CSP nonce in the HTML
changes the ETag each time. Cloudflare may weaken or remove ETags when features that rewrite HTML are on **[doc]**.
Static files already get ETags from the web server.

## 5. Cloudflare free plan

HTML and JSON are not cached by default **[doc]**, so every page view reaches the origin. Do not try to cache
logged-in HTML at the edge.

| Setting | Value | Why |
|---|---|---|
| Browser Cache TTL | Respect Existing Headers | Otherwise a longer TTL replaces shorter ones from the origin **[doc]** |
| Rocket Loader | Off | Delays and rewrites all scripts, and needs CSP changes |
| Email Address Obfuscation | Off | On by default. Rewrites every email in admin tables and adds a script |
| Speed Brain | Off, or send our own header | On by default on the free plan. Its prefetches never reach the origin, so uncached pages get 503. It does not override our header **[doc]** |
| Web Analytics auto setup | Off, or allow it in the CSP | Can inject a script |
| Early Hints | On | Free. Hints can be sent before login is checked, so only list public assets |
| Cache rule for `/f/*` and `/class/*` | Bypass cache | Second barrier for private files |
| "Cache everything" rules | Never on this hostname | Would share private pages |

**Private files.** Cloudflare caches by file extension: PDF, PPTX, ZIP, images, CSS, JS and more. With no
`Cache-Control` header, a 200 response is kept for 120 minutes **[doc]**. A private PDF could then be served to anyone
with the URL after access is revoked. Always send `private`. Do not rely on `no-cache`: the pages disagree, and one says
Cloudflare stores and revalidates such files on the free plan **[doc]**.

**Early Hints** are stored per URL and ignore the query string. They help most when the origin is far away, because the
edge can answer at once.

**Do not use `no-transform`** to stop HTML changes. It also turns off Cloudflare's compression. Switch the features off.

**Limits.** Uploads are limited to 100 MB per request on the free plan **[doc]**. Larger files need chunked upload. A
response that takes more than 125 seconds fails with error 524 **[doc]**. Free rate limiting rules count by IP only
**[doc]**, which is risky for students behind a shared mobile IP.

**Trust.** Take the client IP from `CF-Connecting-IP` only when the request really comes from Cloudflare.

## 6. Performance budget

These are our targets, not measurements. Check them in CI where possible and on the real host before each release.

| Metric | Target | Hard limit |
|---|---|---|
| Queries, student page | 3 to 8 | 10 |
| Queries, admin list page | 6 to 12 | 20 |
| Queries, join click | 2 reads, 1 write | 5 |
| External API calls while the user waits | 0 | 0 for students |
| PHP time, student page, warm OPcache | 15 ms | 50 ms |
| PHP time, join click | 10 ms | 30 ms |
| PHP time, login | 80 ms | 200 ms |
| PHP memory per request | 4 MB | 16 MB |
| PHP files loaded | 25 | 40 |
| Longest write transaction | 5 ms | 50 ms |
| HTML, compressed | 8 KB | 15 KB |
| CSS, compressed | 10 KB | 15 KB |
| JavaScript, compressed | 5 KB | 12 KB |
| Web fonts | 0 KB | 20 KB |
| Requests, first view | 4 | 8 |
| Requests, repeat view | 1 | 3 |
| TTFB (75th percentile, includes network) | 400 ms | 800 ms |
| LCP on a mid-range phone on 4G | 1.2 s | 2.5 s |
| LCP, prefetched page | 0.3 s | 1.0 s |
| INP | 100 ms | 200 ms |
| CLS | 0 | 0.1 |

TTFB is mostly the distance between Cloudflare and the origin. If the host is on another continent, no PHP work removes
that. Choose a host near the users, and use prefetching.

Load test for each release: 100 logins and 100 join clicks in 60 seconds, plus 200 users opening a page every 15 seconds.
Pass: no errors, 95th percentile under 500 ms at the origin. Raise the load slowly. Host firewalls may block a test that
comes from one IP.

## 7. Check on the target host

The installer or health page should report:

1. PHP version, SAPI name, OPcache status, and which finish function exists.
2. SQLite version, and whether it has the WAL-reset fix.
3. Filesystem type of the data folder.
4. Ticket rules: valid, invalid, direct and deleted, each with the expected status.
5. `cf-cache-status` of a private file requested twice. It must never be `HIT`.
6. bcrypt time at cost 10.
7. Whether the HTML that arrives is the HTML we sent.

## Sources

SQLite

- WAL, limits and the WAL-reset bug: https://www.sqlite.org/wal.html
- Transactions: https://www.sqlite.org/lang_transaction.html
- `SQLITE_BUSY_SNAPSHOT`: https://www.sqlite.org/rescode.html
- Pragmas: https://www.sqlite.org/pragma.html
- When to use SQLite: https://www.sqlite.org/whentouse.html
- How to corrupt a database: https://www.sqlite.org/howtocorrupt.html
- VACUUM INTO: https://www.sqlite.org/lang_vacuum.html and https://www.sqlite.org/releaselog/3_27_0.html
- Memory-mapped I/O: https://www.sqlite.org/mmap.html
- WITHOUT ROWID: https://www.sqlite.org/withoutrowid.html
- STRICT tables: https://www.sqlite.org/stricttables.html
- ANALYZE and optimize: https://www.sqlite.org/lang_analyze.html
- RETURNING, DROP COLUMN: https://www.sqlite.org/releaselog/3_35_0.html
- UPSERT: https://www.sqlite.org/lang_upsert.html
- Packages: https://repo.almalinux.org/almalinux/8/BaseOS/x86_64/os/Packages/ and
  https://repo.almalinux.org/almalinux/9/BaseOS/x86_64/os/Packages/
- Independent benchmark (IMMEDIATE matters, mmap barely does): https://blog.pecar.me/django-sqlite-benchmark

PHP

- Supported versions: https://www.php.net/supported-versions.php
- `password_hash`: https://www.php.net/manual/en/function.password-hash.php
- `password_needs_rehash`: https://www.php.net/manual/en/function.password-needs-rehash.php
- OWASP password storage: https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html
- PDO SQLite class: https://www.php.net/manual/en/class.pdo-sqlite.php
- PDO SQLite source: https://github.com/php/php-src/blob/PHP-8.3/ext/pdo_sqlite/sqlite_driver.c
- PDO connections: https://www.php.net/manual/en/pdo.connections.php
- Persistent connections: https://www.php.net/manual/en/features.persistent-connections.php
- Preloading: https://www.php.net/manual/en/opcache.preloading.php
- OPcache settings: https://www.php.net/manual/en/opcache.configuration.php
- Session locking: https://www.php.net/manual/en/session.examples.basic.php
- `litespeed_finish_request`: https://www.php.net/manual/en/function.litespeed-finish-request.php
- `fastcgi_finish_request`: https://www.php.net/manual/en/function.fastcgi-finish-request.php
- `SQLite3::backup`: https://www.php.net/manual/en/sqlite3.backup.php

Web servers and hosting

- LiteSpeed internal redirect: https://docs.litespeedtech.com/lsws/redirect/
- Apache mod_rewrite: https://httpd.apache.org/docs/2.4/mod/mod_rewrite.html
- Apache mod_headers: https://httpd.apache.org/docs/2.4/mod/mod_headers.html
- CloudLinux limits: https://docs.cloudlinux.com/cloudlinuxos/limits/

Browser

- Speculation Rules: https://developer.chrome.com/docs/web-platform/prerender-pages
- Implementation guide: https://developer.chrome.com/docs/web-platform/implementing-speculation-rules
- MDN, unsafe conditions: https://developer.mozilla.org/en-US/docs/Web/API/Speculation_Rules_API
- `Speculation-Rules` header: https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Speculation-Rules
- Browser support data: https://github.com/mdn/browser-compat-data
- `Clear-Site-Data`: https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Clear-Site-Data
- Link prefetch: https://web.dev/articles/link-prefetch
- View Transitions: https://developer.chrome.com/docs/web-platform/view-transitions/cross-document
- Back/forward cache: https://web.dev/articles/bfcache
- Back/forward cache and `no-store`: https://developer.chrome.com/docs/web-platform/bfcache-ccns
- `Cache-Control`: https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Cache-Control
- Critical CSS and 14 KB: https://web.dev/articles/extract-critical-css
- Fonts: https://web.dev/articles/font-best-practices
- LCP, INP, TTFB: https://web.dev/articles/lcp, https://web.dev/articles/inp, https://web.dev/articles/ttfb
- CSP sandbox: https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Content-Security-Policy/sandbox

Cloudflare

- Default cache behaviour: https://developers.cloudflare.com/cache/concepts/default-cache-behavior/
- Cache-Control handling: https://developers.cloudflare.com/cache/concepts/cache-control/
- Browser Cache TTL: https://developers.cloudflare.com/cache/how-to/edge-browser-cache-ttl/set-browser-ttl/
- ETags: https://developers.cloudflare.com/cache/reference/etag-headers/
- Early Hints: https://developers.cloudflare.com/cache/advanced-configuration/early-hints/
- Compression: https://developers.cloudflare.com/speed/optimization/content/compression/
- Speed Brain: https://developers.cloudflare.com/speed/optimization/content/speed-brain/
- Rocket Loader: https://developers.cloudflare.com/speed/optimization/content/rocket-loader/
- Email obfuscation: https://developers.cloudflare.com/waf/tools/scrape-shield/email-address-obfuscation/
- Web Analytics: https://developers.cloudflare.com/web-analytics/get-started/
- Connection limits: https://developers.cloudflare.com/fundamentals/reference/connection-limits/
- Rate limiting: https://developers.cloudflare.com/waf/rate-limiting-rules/
