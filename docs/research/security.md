# Security: threat model and standard

Status: research result, 2026-12-22. This is the standard that the core and every bundled plugin must meet.
Baseline: OWASP ASVS 5.0.0, level 1 in full and level 2 where shared hosting allows it. Known gaps are listed in
section 5.

How to read it: **must** is a release blocker. **should** needs a written reason to skip. Every rule has an ID, and the
checks in section 4 name the rules they cover. ASVS numbers are in square brackets.

Evidence labels: **[tested]** was measured or observed for this document (section 6). **[judgement]** is our own choice
of number, picked to fit small training centres, and can be tuned. Everything else follows the sources in section 7.

## 1. Assumptions

- One installation serves one organisation. There is no tenant separation.
- The host is shared: one CPU core, no root, PHP runs as the account user. Every other app in the same hosting account
  can normally read our files. We cannot fix that in code.
- The web server may ignore `.htaccess`. Apache's default is `AllowOverride None`, and then the files are not even read.
- A CDN proxy may or may not sit in front of the site.
- Many students share one public IP address because mobile carriers use NAT.
- Admins are fully trusted. Organisers are trusted with student data but not with server code. Slide deck authors are
  trusted to teach, but their HTML and JavaScript is treated as hostile.
- Plugins are trusted code (SEC-90).

## 2. Threat model

| # | Asset | Threat | Main control |
|---|---|---|---|
| T1 | Accounts | Guessing and credential stuffing | Per-account throttle, device cookie, blocklist (SEC-05 to SEC-14) |
| T2 | Accounts | One attacker, or one shared IP, locks out a whole class | No IP-only lockout, device cookie bypass (SEC-10, SEC-11) |
| T3 | Accounts | Finding out who is a student | Same message, status and work for every failure (SEC-15) |
| T4 | Password hashes | Offline cracking after a database leak | Argon2id, purge of old imported hashes (SEC-01 to SEC-04) |
| T5 | Sessions | Theft from database, backup or log | Only the SHA-256 of the token is stored (SEC-20) |
| T6 | Sessions | Fixation or cookie shadowing by a neighbour app | `__Host-Http-` prefix, rotation (SEC-21, SEC-23) |
| T7 | Any write action | CSRF | Fetch Metadata, Origin and token (SEC-30 to SEC-34) |
| T8 | Any page | Stored or reflected XSS | Auto-escaping, sanitiser, nonce CSP (SEC-40 to SEC-45) |
| T9 | Sessions, all data | Script inside an uploaded slide deck | CSP sandbox with an opaque origin (SEC-50 to SEC-55) |
| T10 | Server | Uploaded file is executed as PHP | Storage outside the web root, generated names (SEC-60 to SEC-66) |
| T11 | Files on disk | Path traversal, unsafe archive entries, symlinks | Generated paths, containment check (SEC-63, SEC-64) |
| T12 | Database | SQL injection | Bound parameters only, identifier allowlist (SEC-70) |
| T13 | Other students' data | Changing an ID in the URL (IDOR) | Central policy, deny by default (SEC-25 to SEC-28) |
| T14 | Paid course access | Revoked student keeps access through old links | Live access check, short file tokens (SEC-27, SEC-53) |
| T15 | Users | Open redirect used for phishing | Local paths only (SEC-46) |
| T16 | Server, internal network | SSRF | Host allowlist, no free redirects (SEC-72) |
| T17 | Attendance records | Forged or replayed webhook | HMAC, time window, dedupe (SEC-75 to SEC-77) |
| T18 | Zoom classes | Personal or guest link is shared or indexed | Link never in page or log, versioned guest token (SEC-78, SEC-79) |
| T19 | API keys, database | Direct download over HTTP | Outside the web root, self-probe (SEC-80 to SEC-83) |
| T20 | Staff computers | Formula injection in spreadsheets | RAW input, prefixing in CSV (SEC-73) |
| T21 | Personal data | Leaks through errors, logs, backups, caches | Generic errors, redaction, `no-store`, encryption (SEC-84 to SEC-89, SEC-96) |
| T22 | Public form | Spam floods, storage exhaustion | Layered limits, honeypot (SEC-74) |
| T23 | Whole app | Malicious or changed plugin or library | Filesystem install only, hashes, no runtime packages (SEC-90 to SEC-93) |
| T24 | Whole app | Another app on the same origin scripts us | Own host name. Partial controls only in a sub-path (SEC-100 to SEC-103) |
| T25 | Data | Accidental or malicious deletion | Step-up, trash, path guard, tested backups (SEC-94 to SEC-98) |
| T26 | Availability | Expensive requests on one CPU core | Hash slots, size caps, timeouts (SEC-12, SEC-61, SEC-72) |

## 3. The standard

### 3.1 Passwords

- **SEC-01** New hashes must use `PASSWORD_ARGON2ID` with `memory_cost=19456` (KiB), `time_cost=2`, `threads=1`. This is
  the OWASP minimum. It took 48 ms on the reference shared host **[tested]**.
- **SEC-02** If Argon2id is missing, or a trial hash at install fails, use `PASSWORD_BCRYPT` with `cost=10`. It took 52 ms
  on the reference host. Cost 11 took 103 ms and cost 12 took 206 ms, which is one minute of CPU for 300 logins
  **[tested]**. Always pass the cost explicitly, because the PHP default changed from 10 to 12 in PHP 8.4. Bcrypt ignores
  everything after 72 bytes **[tested]**, so with bcrypt the input must be `base64_encode(hash('sha384', $password, true))`
  and the row must record the scheme `bcrypt-sha384`.
- **SEC-03** Imported SHA-512 crypt hashes (`$6$...`) are accepted at import only if they match
  `^\$6\$(rounds=\d{4,6}\$)?[./0-9A-Za-z]{1,16}\$[./0-9A-Za-z]{86}$` and the rounds are at most 100000. They are
  verified with `password_verify()`, which works for this format **[tested]**. On the first successful login the password is
  rehashed with SEC-01 in the same request. A source site that uses a password pepper needs that pepper as an
  import option, because it is appended to the password before hashing. Imported bcrypt hashes are handled the same way.
- **SEC-04** Imported hashes that were never used for a login must be erased **180 days** after import **[judgement]**.
  Those users get a setup link from an organiser. One SHA-512 crypt guess costs about 3 ms, 16 times less than Argon2id
  here.
- **SEC-05** Minimum length: **10** characters for students, **15** for organisers and admins. ASVS allows 8 and
  recommends 15. NIST asks for 15 when the password is the only factor, so the student value is an accepted risk.
  Maximum: **128 characters and 512 bytes**. Longer input is refused before hashing. No composition rules, no forced
  rotation, paste allowed. [6.2.1, 6.2.5 to 6.2.10]
- **SEC-06** Refuse passwords in a bundled list of at least the **3000** most common ones, and passwords that contain the
  site name, username, student ID or phone number. Refuse NUL bytes. [6.2.4, 6.2.11]
- **SEC-07** Accounts are activated with a **single-use setup link** (preferred) or a **temporary password**.
  - Link: 32 random bytes, stored as SHA-256, valid 7 days, consumed only by the POST that sets the password. A GET must
    not consume it, because chat apps fetch links for previews.
  - Temporary password: 12 characters from an unambiguous 31 character alphabet with `random_int()` (59 bits), valid 7
    days, shown once, never stored in readable form. After login the only allowed route is "choose a new password".
  [6.4.1]
- **SEC-08** A password change needs the current password. It ends all other sessions and rotates the current one.
  [6.2.3, 7.4.3]
- **SEC-09** Mark password arguments with `#[\SensitiveParameter]`. There is no default admin account: the installer
  creates one with a generated secret. [6.3.2]

### 3.2 Login throttling and client IP

- **SEC-10** Throttling must be keyed first on the **account**. Counters use the HMAC of the normalised login name, so
  unknown names behave like real ones. The values are **[judgement]**:

  | Counter | Free failures | Then |
  |---|---|---|
  | Account, from unknown devices | 5 in 15 minutes | Delay of 30 s, doubling, at most 15 minutes |
  | Account, from one known device | 10 in 15 minutes | That device waits 15 minutes |
  | Account, total in a row from unknown devices | 100 | Password login from unknown devices is off until the user logs in from a known device or an organiser resets it. NIST maximum |
  | IP bucket, failures only | 300 in 15 minutes, or 50 different accounts | Unknown devices from that IP get 429 with `Retry-After: 60` |

  Successful logins never count against an IP. A lockout never ends existing sessions.
- **SEC-11** After a successful login, set a **device cookie** `__Host-Http-lmsd_<id>` holding the user ID, a random ID
  and an HMAC, valid 180 days, `SameSite=Lax`. It is not a login. It only selects the "known device" counter, so an
  attacker cannot lock a student out of their own phone. This follows the OWASP device cookie design.
- **SEC-12** At most **2** password hashes run at once, using `flock` slots. A request waits up to 3 s, then gets 503
  with `Retry-After: 5`. Check the throttle before taking a slot.
- **SEC-13** Client IP. Use `REMOTE_ADDR` unless **both** are true: proxy mode is on in the config, and `REMOTE_ADDR` is
  inside the shipped Cloudflare ranges. Only then read `CF-Connecting-IP`, and only if `filter_var(..., FILTER_VALIDATE_IP)`
  accepts it. Never read `X-Forwarded-For`, `X-Real-IP` or `True-Client-IP`. Many hosts already restore the visitor IP
  into `REMOTE_ADDR`, and this rule handles that case correctly too. Ranges on 2026-12-22:
  - IPv4: `173.245.48.0/20 103.21.244.0/22 103.22.200.0/22 103.31.4.0/22 141.101.64.0/18 108.162.192.0/18
    190.93.240.0/20 188.114.96.0/20 197.234.240.0/22 198.41.128.0/17 162.158.0.0/15 104.16.0.0/13 104.24.0.0/14
    172.64.0.0/13 131.0.72.0/22`
  - IPv6: `2400:cb00::/32 2606:4700::/32 2803:f800::/32 2405:b500::/32 2405:8100::/32 2a06:98c0::/29 2c0f:f248::/32`
- **SEC-14** An IP address must never grant access or be the only reason for a lockout. Cloudflare says that these
  headers are not credentials, and that its ranges are shared by all of its customers. Group IPv6 by /64. IP limits must
  be adjustable in settings.
- **SEC-15** Every login failure (unknown name, wrong password, suspended, throttled account) returns the same text and
  status, and does the same hashing work. For unknown names, verify against a fixed dummy hash made with the current
  settings. The text is "Login failed. Check your details, or wait a few minutes and try again." The registration form
  never says that a phone or email already exists. [6.3.8] Known limit: an imported hash is about 45 ms faster to check
  until its first login. To hide this, also verify the dummy hash after a failed check of an imported hash.
- **SEC-16** TOTP as a second factor should be available for admins and organisers before the first public release, and
  required for admins on public installs. [6.3.3]

### 3.3 Sessions

- **SEC-20** The token is `random_bytes(32)` in base64url (43 characters). The database stores only
  `hash('sha256', $token, true)`. Do not use PHP's file sessions. [7.2.3]
- **SEC-21** The cookie, exactly:
  `Set-Cookie: __Host-Http-lms_<id>=<token>; Path=/; Secure; HttpOnly; SameSite=Lax`
  `<id>` is 8 hex characters from the install ID, so two installs on one origin do not collide. Never set `Domain`.
  - **The same name and `Path=/` are used in a sub-path install.** A cookie with `Path=/lms` cannot use a `__Host-`
    prefix, and `Path` does not stop a neighbour app: a page in another folder could still call `/lms/` with the cookie
    attached **[tested]**.
  - `__Host-Http-` adds that JavaScript cannot create the cookie. In the test browser a same-origin script could create a
    `__Host-` cookie but not a `__Host-Http-` cookie **[tested]**. Browsers that do not know the longer prefix still apply
    the `__Host-` rules, because the name starts with it.
  - Cost: other apps on the same host receive the cookie in their requests. See SEC-100.
  - `Lax` and not `Strict`, because students open class links from chat apps and must arrive logged in.
  - Plain HTTP is allowed only for `localhost`, with the name `lms_dev`.
- **SEC-22** Lifetimes **[judgement]**, enforced on the server:

  | Role | Idle | Absolute |
  |---|---|---|
  | Student | 7 days | 30 days (NIST upper limit) |
  | Organiser, admin | 8 hours | 24 hours |

  Write `last_seen` at most once every 5 minutes, so that reading pages does not cause database writes.
- **SEC-23** Create a new token and delete the old one at login, password change, role change and step-up. Never accept a
  token from a URL or a form. [7.2.4]
- **SEC-24** Delete the user's session rows at logout (current one), password change or reset (all others), suspension,
  deletion and role change (all). Load the user's status and role from the database on each request, not from the
  session. Users see their sessions and can end them. Admins can end all sessions of one user or of everyone.
  [7.4.1 to 7.4.5]

### 3.4 Authorisation

- **SEC-25** Every route declares a policy when it is registered, for example `policy: 'course.view'` or
  `policy: 'public'`. The kernel must refuse to register a route without one. [8.2.1]
- **SEC-26** All decisions go through one function, `can(User $u, string $ability, ?object $target): bool`. It returns
  `false` for unknown abilities. Templates may hide buttons but never decide.
- **SEC-27** Object checks load the row together with its owner. A lesson, file, class or recording is always resolved to
  its course, and the user's **active** enrolment is read from the database on that request. If an access cache is used,
  revoke, restore and delete must clear it in the same transaction. [8.2.2, 8.3.2]
- **SEC-28** Return **404** when the user may not know that the object exists, and 403 only for a known object. Forms use a
  fixed list of writable fields. An organiser cannot change roles, edit admins, read secrets or manage plugins. [8.2.3]
- **SEC-29** **Step-up**: deleting a user or course, changing a role, bulk export, viewing or changing integration
  settings, and restoring a backup need the password again, unless it was given in the last **10 minutes**. This is also
  the strongest control we have against scripts from a neighbour app (SEC-102). [7.5.1]

### 3.5 CSRF

- **SEC-30** GET, HEAD and OPTIONS never change user-visible state. Logout, revoke, restore, sync and "start class" are
  POST.
- **SEC-31** The kernel checks every POST, PUT, PATCH and DELETE before the handler runs, in this order:
  1. `Sec-Fetch-Site` present: only `same-origin` passes. `same-site`, `cross-site` and `none` get 403.
  2. `Origin` present: it must equal the origin of the configured `base_url`. `null` gets 403.
  3. Both missing: the origin of `Referer` must match, otherwise 403.
  4. The CSRF token must be valid, even when steps 1 to 3 passed.
- **SEC-32** Token: `base64url(hash_hmac('sha256', session_token_hash, csrf_key, true))`, compared with `hash_equals()`.
  It is sent as the field `_csrf` or the header `X-CSRF-Token`, never in a URL. It needs no storage.
- **SEC-33** The login, setup and public forms have no session. They use steps 1 to 3 plus a signed value that is bound to
  a short-lived pre-session cookie `__Host-Http-lmsp_<id>` (1 hour). Login deletes the pre-session.
- **SEC-34** A route may skip SEC-31 only with the explicit flag `csrf: 'signed-webhook'`, which makes the kernel require a
  signature verifier. The core has exactly one such route.

Side effect to know: with `Referrer-Policy: no-referrer`, browsers send `Origin: null` on normal form posts. That is
why pages with forms use `same-origin` (SEC-47).

### 3.6 XSS, CSP and headers

- **SEC-40** Templates escape by default. The short echo helper calls
  `htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8')`. Raw output is possible only with an object of
  type `SafeHtml`, which only the sanitiser and the template engine can create. A test must fail the build on
  `<?=` followed by anything other than an approved helper.
- **SEC-41** Data for JavaScript goes into `data-` attributes or into `<script type="application/json">` encoded with
  `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR`. No inline event handlers, no
  `style` attributes, no `eval`. JavaScript uses `textContent`. It may use `innerHTML` only for HTML that our own server
  rendered.
- **SEC-42** Links built from data accept only `https:`, `http:`, `mailto:`, `tel:` or a local path.
- **SEC-43** **Author HTML** (lessons, announcements) is sanitised on the server. Two ways exist:

  | | Own allowlist rebuilder | HTML Purifier or a similar library |
  |---|---|---|
  | For | No runtime dependency, small, fast | Well known and reviewed, which is what ASVS 1.3.1 asks for |
  | Against | Our own security code | Large, needs updates and a cache folder |

  **Decision:** the core ships a rebuilder behind an interface `HtmlSanitizer`, and a library can replace it. The
  rebuilder must follow these rules:
  - Parse with `Dom\HTMLDocument` on PHP 8.4 or newer, else `DOMDocument`. Never use regular expressions on HTML.
  - Do not "clean" the tree. Walk it and **write new HTML** from the allowlist, escaping every text and attribute value.
    Nothing from the input is copied through.
  - Tags: `p br hr h2 h3 h4 strong b em i u s sub sup ul ol li blockquote pre code a img figure figcaption table thead
    tbody tr th td span div`. Unknown tags are dropped and their text is kept.
  - Dropped with all their content: `script style iframe object embed svg math template noscript noembed xmp plaintext
    textarea select title form`, comments and processing instructions.
  - Attributes: `href title` on `a`; `src alt width height` on `img`; `colspan rowspan` on cells; `lang dir` anywhere;
    `class` only from a fixed list. No `id`, `name`, `style` or `on*`. Links get `rel="noopener noreferrer nofollow"`.
  - Limits: 512 KB input, nesting depth 50.
  - Sanitise on save, store the raw input, the clean output and the sanitiser version, and clean again when the version
    changes. Never print the raw input.
- **SEC-44** Video embeds are stored as a provider name and an ID. The template builds the iframe. Authors never enter
  iframe code.
- **SEC-45** **CSP for app pages.** One new nonce per response, `base64_encode(random_bytes(16))`:

  ```
  Content-Security-Policy: default-src 'none'; script-src 'nonce-{N}'; style-src 'self' 'nonce-{N}'; img-src 'self' data:; font-src 'self'; connect-src 'self'; media-src 'self'; frame-src 'self'; manifest-src 'self'; worker-src 'none'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'
  ```

  - `script-src` does not contain `'self'`. On a shared origin, `'self'` would allow scripts from every other app and
    from uploaded files.
  - Plugins add hosts through the manifest key `csp`, limited to `frame-src`, `img-src`, `media-src` and `connect-src`.
    They cannot add `'unsafe-inline'`, `'unsafe-eval'` or `*`.
  - `form-action 'self'`: browsers differ on whether it also blocks a redirect after a form post. A form post must not
    redirect to Zoom or any other site. Redirect to one of our GET pages first.
  - Pages with a nonce must not be stored by a shared cache.
- **SEC-46** **Redirects.** A `return` parameter must start with exactly one `/`, contain no backslash, control
  character or `//` at the start, and begin with the base path. Otherwise go to the dashboard. External redirects are allowed only
  from code, to hosts in the outbound allowlist (SEC-72). [3.7.2]
- **SEC-47** Other headers on every app response:

  ```
  X-Content-Type-Options: nosniff
  X-Frame-Options: DENY
  Referrer-Policy: same-origin
  Cross-Origin-Opener-Policy: same-origin
  Cross-Origin-Resource-Policy: same-origin
  Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()
  Cache-Control: private, no-store
  Content-Type: text/html; charset=utf-8
  ```

  - Remove `X-Powered-By` with `header_remove()`.
  - `Cache-Control`: student pages without credentials or data about other people may use `private, no-cache`. This keeps
    the browser's back and forward cache working. Those pages must then reload on `pageshow` when `event.persisted` is
    true. Staff pages, setup links and profile pages always use `no-store`.
  - Versioned CSS and JS: `public, max-age=31536000, immutable`, with a content hash in the URL.
  - HSTS: `Strict-Transport-Security: max-age=31536000`. It affects **every app on the host**, so in a sub-path install it
    is off until the admin confirms. Never add `includeSubDomains` or `preload` automatically. [3.4.1]
  - Logout sends `Clear-Site-Data: "cache"`. **Never** send `"cookies"`, `"storage"` or `"*"`: cookies are cleared for the
    whole registrable domain, and storage for the whole origin, which logs people out of other apps.

### 3.7 Slide decks and other author files

- **SEC-50** Every deck response, including HTML, JS, CSS, images and errors, must carry:

  ```
  Content-Security-Policy: sandbox allow-scripts; default-src 'self' 'unsafe-inline' data: blob:; object-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'
  Access-Control-Allow-Origin: *
  Cross-Origin-Resource-Policy: cross-origin
  X-Content-Type-Options: nosniff
  Referrer-Policy: no-referrer
  X-Robots-Tag: noindex
  ```

  Do not send `X-Frame-Options: DENY` or `Access-Control-Allow-Credentials` here.
  **Never add `allow-same-origin`.** Together with `allow-scripts` it removes the protection. The header must be on the
  file itself: an iframe attribute alone does nothing when somebody opens the deck URL directly.
- **SEC-51** The player page uses
  `<iframe sandbox="allow-scripts" allow="fullscreen" referrerpolicy="no-referrer" src="...">`. Messages from the
  deck (for example "slide 5") arrive with origin `null`. The player checks `event.source === frame.contentWindow` and
  accepts only a small fixed message format.
- **SEC-52** What the sandbox changes, observed in Edge 159 **[tested]**:

  | In a sandboxed deck | Result |
  |---|---|
  | `document.cookie`, `localStorage`, service worker | Blocked with an exception |
  | Reading an app page with `fetch` | Blocked |
  | Classic scripts, CSS, images | Load, but **without our `SameSite=Lax` session cookie** |
  | Module scripts, fonts, `fetch` of own JSON | Fail without `Access-Control-Allow-Origin`, work with `*` |
  | Files with `Cross-Origin-Resource-Policy: same-origin` | Blocked |
  | `fetch` to another site | Blocked by `default-src` |
  | POST to the app | Is sent, with `Origin: null`, `Sec-Fetch-Site: cross-site` and no session cookie, so SEC-31 rejects it |

  Decks that need `localStorage` must be changed, or get a small in-memory replacement at publish time.
- **SEC-53** **Deck assets therefore cannot use the session.** Authorisation is a signed token in the path, so that
  relative URLs in the deck keep working: `/deck/<token>/<path inside the deck>`.
  - Token: `base64url(deck_revision_id . expiry . mac)`, with `mac` = the first 16 bytes of
    `HMAC-SHA256(file_key, "deck|" . revision . "|" . expiry)`.
  - The player page checks the enrolment (SEC-27) and creates the token. Lifetime at most **12 hours**
    **[judgement]**, rounded to a fixed time so that browsers can cache the files.
  - Accepted risk: until it expires, the link works for anyone who has it, also after a revoke. If a CDN caches
    these files, its lifetime must not be longer than the token's.
  - A new revision gets a new ID, which ends all old links.
- **SEC-54** Decks may be served as static files by the web server **only** after the self-probe (SEC-82) has seen the
  exact SEC-50 headers on a real test file. If the probe fails, PHP serves them. Without the header, any deck script
  could act as the logged-in user, because the origin is the same.
- **SEC-55** A separate host name for decks, on another registrable domain if possible, should be supported as the
  setting `deck_base_url`. It adds protection against browser bugs, because not every browser puts sandboxed documents in
  a separate process. Headers and tokens stay the same.
- **SEC-56** Requests with the header `Service-Worker: script` get 403 on every path, except the app's own worker if one
  is ever added. Never send `Service-Worker-Allowed`.
- **SEC-57** Single course files are downloads by default: `Content-Disposition: attachment; filename*=UTF-8''...`.
  Shown inline: JPEG, PNG, WebP, GIF, MP4, WebM, MP3 and PDF. HTML, SVG and XML are never inline outside a deck. Inline media
  gets `Content-Security-Policy: default-src 'none'; sandbox`. PDF gets only `frame-ancestors 'self'`, because the
  built-in viewers can fail in a sandbox. [3.2.1, 5.4.1]

### 3.8 Uploads and paths

- **SEC-60** Uploaded files are stored outside the web root as `files/<ab>/<sha256>`, without an extension. The original
  name lives only in the database, at most 200 characters, without control characters or slashes. [5.3.1, 5.3.2]
- **SEC-61** Limits, adjustable **[judgement]**: image 5 MB and 25 megapixels, document 50 MB, deck 50 MB per file, 200 MB
  unpacked, 1000 files and folder depth 8. Check free disk space first. [5.2.1 to 5.2.6]
- **SEC-62** The extension must be on the allowlist and `finfo` must agree with it. The `Content-Type` sent later comes from
  our extension table, never from the browser. Allowed in decks: `html css js mjs json svg png jpg jpeg webp gif avif ico
  woff woff2 ttf otf mp3 mp4 webm vtt txt map wasm`. Refused everywhere: any name part matching
  `php\d?|phtml|phar|cgi|pl|py|sh|asp|jsp|shtml|htaccess|htpasswd|user\.ini` and names that start with a dot.
- **SEC-63** Paths in URLs select a **database row** by exact match. They are never joined to a folder. Where a path must be
  used (deck publish, CLI), refuse NUL, backslash, `:`, empty parts, `.` and `..`, then require
  `str_starts_with(realpath($p), realpath($root) . DIRECTORY_SEPARATOR)`.
- **SEC-64** Archives, if accepted: read the list first, check every name with SEC-63, check the total size and count,
  refuse symlinks and nested archives, then copy each entry as a stream with a byte limit. Never call `extractTo()` on
  the whole archive.
- **SEC-65** Files are written with mode 0600 and folders with 0700, with `umask(0077)`. Public static files need 0644 and
  0755. Never 0777.
- **SEC-66** No `include` with a variable that comes from a request. No `unserialize()`: use JSON. No `eval`, and no
  shell functions in web requests. The CLI uses `proc_open()` with an argument array.
- **SEC-67** Photos that students upload are encoded again with GD to remove location data. [14.2.8]

### 3.9 Database, integrations and forms

- **SEC-70** All values are bound. Table names, column names and sort directions come from constants or an allowlist map.
  The database class accepts an SQL string and a parameter array, nothing else. Escape `%`, `_` and the escape character
  in `LIKE`. PDO uses `ERRMODE_EXCEPTION`, and `ATTR_EMULATE_PREPARES=false` on MySQL. [1.2.4]
- **SEC-71** SQLite, on each connection: `foreign_keys=ON`, `trusted_schema=OFF`, `secure_delete=ON`. The
  importer treats a foreign SQLite file as untrusted: `mmap_size=0`, `cell_size_check=ON` and `quick_check` first.
- **SEC-72** **Outbound HTTP** goes through one client class. HTTPS only, certificate check on, port 443, connect timeout
  3 s, total 10 s, response limit 5 MB, no redirects. The host must match exactly: `zoom.us`, `api.zoom.us`,
  `oauth2.googleapis.com`, `sheets.googleapis.com`, plus hosts from enabled plugin manifests. No feature fetches a URL that a user typed. Recording
  downloads may follow up to 3 redirects, each to a host equal to or ending in `.zoom.us`. If a real recording redirects
  elsewhere, add that exact host after checking it. Remove the `Authorization` header when the host changes. [1.3.6]
- **SEC-73** **Spreadsheets.** The Google Sheets API must be called with `valueInputOption=RAW`. `USER_ENTERED` parses the
  text like typed input. In CSV exports, put `'` before any text cell whose first
  character, after trimming spaces, is `=`, `+`, `-`, `@`, tab, CR, LF, or a full-width form of the first four. Quote
  every field and double the quotes. Phone numbers that start with `+` are included in this rule. The service account
  gets only the scope `https://www.googleapis.com/auth/spreadsheets`, no project role, and access to one sheet. [1.2.10]
- **SEC-74** **Public registration.** Values **[judgement]**: body up to 32 KB, 30 submissions an hour per IP bucket, 3 a
  day per phone number, 300 a day for the site, then the form shows a contact message. A honeypot field and a signed form
  time (at least 3 s, at most 24 hours old) stop simple bots. The answer is always "Request received". The form never
  creates an account by itself. A captcha is an optional plugin.
- **SEC-75** **Webhook signature.** Read the raw body with `php://input`, at most 1 MB. Compute
  `'v0=' . hash_hmac('sha256', 'v0:' . $timestamp . ':' . $rawBody, $secret)` and compare it with `x-zm-signature` using
  `hash_equals()`, **before** decoding JSON. The timestamp must match `^\d{10}$`. An empty secret means 503, never "accept".
- **SEC-76** **URL validation event.** Check the signature here as well, and answer only if `plainToken` matches
  `^[A-Za-z0-9_-]{1,128}$`. The reply is an HMAC made with the same secret. Without these checks the endpoint would sign
  text chosen by a stranger, including text in the format of SEC-75.
- **SEC-77** **Replay.** Accept timestamps from 2 hours in the past to 5 minutes in the future. Insert
  `sha256(rawBody)` into a table with a unique index, in the **same transaction** as the change. A duplicate gets 200 and
  does nothing. Keep rows 7 days. The window is this long because Zoom retries after 5, 20 and 60 minutes, and its page does
  not say whether a retry gets a new timestamp. Answer within 3 s, and do slow work in the job queue.
- **SEC-78** **Personal join links** are credentials. The page shows only our own link `/class/<id>`. The server checks the
  enrolment, then answers with a 302 and `Cache-Control: no-store`. The Zoom URL never appears in HTML, logs or exports.
  The host start link is available only to staff, and is fetched when it is clicked, not stored.
- **SEC-79** **Guest links**: `/guest/<class id>.<version>.<mac>`, where `mac` is the first 16 bytes of an HMAC in base64url.
  Staff can show the link again without a stored secret, and raising `version` cancels all old links. The link ends when
  the class ends. GET shows a name form, and only POST registers a guest, because chat apps open links for previews. Set a
  maximum number of guests per class (default 50) and send `X-Robots-Tag: noindex`.

### 3.10 Secrets, configuration, errors and logs

- **SEC-80** The private folder (config, database, files, logs, backups, plugin code) must be **outside the web root** by
  default. Only `public/` is reachable. The installer refuses to finish otherwise, unless the admin passes
  `--allow-inside-webroot`.
- **SEC-81** If the private folder must be inside the web root, all of these apply, because each one can fail:
  1. `.htaccess` with `Require all denied` in each private folder.
  2. A folder name with 32 random hex characters.
  3. The config is a PHP file that only returns an array, so a direct request prints nothing.
  4. Every PHP file outside `public/` starts with a guard that exits when a constant is not defined.
  5. An empty `index.html` in each folder.
- **SEC-82** **Self-probe.** At install, after each deploy and once a day, the app writes a random canary file to each private
  folder and requests it through the public URL. Any answer that contains the canary is a failure: the installer stops, and
  a running site shows a red warning to admins. The probe also checks that `.git/HEAD`, `config`, the database file and
  `composer.json` are not served, and that the headers of SEC-45 and SEC-50 are present.
- **SEC-83** Secrets live in the private config, mode 0600, never in Git, the database or the page. The settings page shows
  "set" or "not set" and the last 4 characters. One random 32 byte `app_key` is created at install. Separate keys come from
  `hash_hkdf('sha256', $app_key, 32, $purpose)` with the purposes `csrf`, `file`, `device`, `presession`, `guest`, `throttle`
  and `log`. A CLI command rotates the key. CI runs a secret scanner. [13.3.1]
- **SEC-84** Production sets `display_errors=0` and `log_errors=1`. A last-resort handler shows a static page with a random
  **error ID** and nothing else. It must work when the database is down. Debug mode works only on `localhost` or in the
  CLI. [16.5.1, 16.5.4]
- **SEC-85** The app builds absolute URLs only from the configured `base_url`, never from `Host` or `X-Forwarded-Host`.
- **SEC-86** Logs must not contain passwords, tokens, cookies, request bodies, phone numbers, email addresses or Zoom
  links. Refer to people by user ID. Replace `/deck/<token>`, `/guest/<token>` and `/setup/<token>` with `***`. Exceptions are
  logged without argument values (`zend.exception_ignore_args=1`). Logs are JSON lines in UTC, which also prevents log
  injection. Rotate at 10 MB, keep 30 days. The web server's own access log still contains the URLs: this is one more
  reason for short token lifetimes. [16.2.5, 16.4.1]
- **SEC-87** **Audit log**, in the database and append-only for the app: time (UTC), actor ID, action, target type and ID,
  result, request ID, shortened IP (/24 or /48). Record: login success and failure, throttling, password and setup link
  events, account create, revoke, restore, delete, role change, exports, settings, plugin enable and disable, denied
  policy checks, webhook failures, imports and restores. Names of changed fields are recorded, not values. Keep 12 months
  **[judgement]**. There is no delete button. [16.3.1 to 16.3.3]

### 3.11 Privacy

- **SEC-88** Collect only what a class needs. Phone numbers are personal data: shown in full only to staff on the person's
  own page, shown as `*** *** 4567` in lists until clicked, and never shown to other students. Attendance lists for students
  never contain other people's data. [14.2.6]
- **SEC-89** Message links (`https://wa.me/...`) put the text in a URL, so it reaches the browser history and the messaging
  company. Such a message contains the setup link and not a password by default. If an organiser chooses a temporary
  password, the page says this clearly.
- Retention **[judgement]**: rejected registration requests 90 days, sessions and throttle rows until they expire, IP data
  at most 90 days apart from the audit log.
- The public form shows a short privacy notice. An admin can export or erase one person's data with one CLI command.

### 3.12 Plugins and dependencies

- **SEC-90** A plugin is PHP that runs with all rights of the app. There is **no sandbox**, and the docs and the plugin page
  must say so. Permissions in a manifest are information, not protection.
- **SEC-91** Plugins are installed only through the filesystem (SSH, Git, file manager). There is no upload or "install from
  URL" in the browser, so a stolen admin login does not become code execution. Enabling a plugin needs an admin and
  step-up.
- **SEC-92** At enable time, store the SHA-256 of every plugin file. The daily job compares them and warns about changes that
  did not come from a deploy. The kernel applies SEC-25, SEC-31, SEC-40 and SEC-45 to plugin routes too, and plugins cannot
  switch them off. An exception in a plugin hook is logged and the page continues, but in a policy hook it means **deny**.
- **SEC-93** The core has **no runtime Composer packages** and loads nothing from a CDN. Copied libraries are listed in
  `THIRD_PARTY.md` with version, licence, source and SHA-256. Development tools are pinned by a lock file and never
  deployed. CI runs `composer audit`, static analysis and the security tests. Critical fixes are released within 7 days.
  `SECURITY.md` names a private way to report problems.

### 3.13 Deletion, backup and deploy

- **SEC-94** "Revoke" and "delete" are different actions with different colours and places. Revoke ends course access and keeps
  everything. Deleting a user needs step-up and typing the student ID. Access ends at once, the row stays in the trash for
  **30 days**, then personal fields are erased and only anonymous attendance counts remain. A student ID is never reused.
  The last active admin cannot be deleted, suspended or demoted.
- **SEC-95** Code that removes files accepts only IDs or generated names. Recursive deletion is one function. It checks that the
  real path is inside the data root, is not the root itself, that a marker file `.lite-lms-data` exists in the root, and it
  does not follow symlinks. Files are removed only when no row refers to them, and first moved to a trash folder for 7 days.
- **SEC-96** Backups use `VACUUM INTO` for a consistent copy of a live SQLite database, plus the files and the config. Keep 14
  daily and 8 weekly copies, outside the web root, mode 0600. Copies that leave the server are encrypted with a public key
  (`sodium_crypto_box_seal` for a random key, `secretstream` for the data). The private key is never on the server.
- **SEC-97** A restore is tested in CI and at least every 3 months on a real copy. Restore is CLI only. After a restore, all
  sessions and links are cancelled. Deletions made after the backup are applied again from the audit log.
- **SEC-98** The deploy removes only files listed in the previous release manifest. It never touches the private folder, never
  uses "delete everything that is not in the source", and never copies `.git`, tests or docs into `public/`. Import and
  migrations make a backup first. The importer reads the source system and never writes to it.
- **SEC-99** CLI scripts exit unless `PHP_SAPI === 'cli'`, and are outside `public/`. There is no web URL for cron.
  Secrets are read from a file or standard input, never from arguments, because arguments are visible in process lists.

### 3.14 Living in a sub-path next to other apps

The browser's security border is the **origin** (scheme, host, port). A path is not a border. If another app on
`example.com` has an XSS bug, its script can call `example.com/lms/` as the logged-in user.

| Control | Helps against a script from a neighbour app? |
|---|---|
| Cookie `Path=/lms` | No **[tested]** |
| `SameSite=Strict` | No **[tested]** |
| CSRF token | No. The script can read our page and take the token |
| `Sec-Fetch-Site`, `Origin` | No. They say `same-origin` **[tested]** |
| Checking the path in `Referer` | No. The script can choose any same-origin value **[tested]** |
| Our CSP | Only for our own pages. It does not limit the neighbour's script |
| `HttpOnly` | Yes, partly. The token cannot be read, but it can be used while the page is open |
| `__Host-Http-` prefix | Yes, partly. The script cannot plant its own session cookie |
| `frame-ancestors 'none'` | Yes, partly. No framing, but `fetch` and new windows still work |
| Step-up with password | Yes. The script does not know the password. Within the 10 minutes after step-up it does not help |
| Short staff sessions | Yes, partly. A shorter time to attack |
| **Own host name** | **Yes. This is the real fix** |

- **SEC-100** The installer and docs recommend an own host name such as `lms.example.com`, and explain the reason in one
  sentence. [3.5.4] A sub-path is supported for trials and for sites where all apps have the same owner. With a CDN and
  cPanel, a subdomain is usually free.
- **SEC-101** In a sub-path install, the admin area shows a permanent notice that other apps on this host can act as a
  logged-in user.
- **SEC-102** In a sub-path install, step-up lasts **5 minutes** instead of 10, and creating or resetting accounts needs it too.
- **SEC-103** We must also be a good neighbour: no root `.htaccess` changes, no `Clear-Site-Data` beyond `"cache"`, no HSTS
  without consent, no service worker outside our path, no cookies with generic names, no `localStorage` keys without the
  prefix `lms_<id>_`, and nothing sensitive in `localStorage`, because neighbours can read it.
- A separate host name does not protect against a neighbour with a **server-side** hole in the same hosting account. That
  app can read our files. Only a separate hosting account helps.
- Subdomains are still "same-site". This is why SEC-31 rejects `same-site`, and why the `__Host-` prefix matters: it stops a
  sibling subdomain from setting our cookie.

## 4. How to test

Automatic tests should be in `tests/security/` and run in CI. "A" is automatic, "M" is manual.

| # | Type | Check | Expected | Rules |
|---|---|---|---|---|
| 1 | A | Log in with an imported `$6$` test hash, then read the row | Row starts with `$argon2id$v=19$m=19456,t=2,p=1` | 01, 03 |
| 2 | A | On the bcrypt path, two 80 character passwords that differ only at the end | Second one fails | 02 |
| 3 | A | 200 failed logins each for a real, an unknown and an imported account, throttle off | Same body and status, median time within 10 ms | 15 |
| 4 | A | 6 wrong passwords from a new device, then the right one with a device cookie | New device waits, known device logs in | 10, 11 |
| 5 | A | 60 correct logins of different users from one IP | All succeed | 10, 14 |
| 6 | A | Send `CF-Connecting-IP: 203.0.113.9` from an address outside the ranges | Logged IP is `REMOTE_ADDR` | 13 |
| 7 | A | Search the database for the raw session token | Not found | 20 |
| 8 | A | Read `Set-Cookie` at login, at the root and in a sub-path | Exactly as SEC-21 | 21 |
| 9 | A | Change the password in browser A, reload browser B | B is logged out | 08, 24 |
| 10 | A | Read the route table | Each route has a policy. A route without one stops the start | 25 |
| 11 | A | Matrix test: each route with each role, plus a student of another course and a revoked student | Matches the table in the test | 25 to 28 |
| 12 | A | Revoke a student, then request a lesson at once | 404 on the next request | 27 |
| 13 | A | POST with `Sec-Fetch-Site: same-site`, with `Origin: null`, without token, with another user's token | 403 each time | 31, 32 |
| 14 | A | Save the standard HTML test texts (script tags, handler attributes, `javascript:` links, SVG, MathML, broken nesting) in each text field | Shown as text or removed, no script runs, no CSP report from our own pages | 40 to 43 |
| 15 | A | Sanitise the output again | No change | 43 |
| 16 | A | Compare all headers on login, dashboard, 404, 500, file and deck | Exactly as SEC-45, SEC-47 and SEC-50 | 45, 47, 50 |
| 17 | A | Test deck in a real browser that tries `document.cookie`, `localStorage`, reading the dashboard and a POST to revoke | All fail. Fonts, modules and images of the deck load | 50 to 53 |
| 18 | A | Open the deck URL directly, not in the iframe | Same result as 17 | 50 |
| 19 | A | Expired deck token, token of another deck, one changed character | 403 or 404 | 53 |
| 20 | A | Upload `a.php`, `a.php.jpg`, `.htaccess`, PHP code with a `.png` name, a very large image | Refused | 61, 62 |
| 21 | A | Deck paths with `..`, encoded dots, backslash, NUL, absolute path. Archive with `../` or a symlink | 404 or refused, nothing written outside | 63, 64 |
| 22 | A | Static rule: no variables inside SQL strings, no `unserialize`, `eval`, `exec` | Clean | 66, 70 |
| 23 | A | `return=//example.org`, `/\example.org`, `https://example.org`, `javascript:` | Goes to the dashboard | 46 |
| 24 | A | Outbound client with `http://`, `127.0.0.1`, an unknown host, a redirect | Refused | 72 |
| 25 | A | Export a student named `=1+1` and a phone `+94...` to CSV and to the sheet request | Prefixed in CSV, `RAW` in the request | 73 |
| 26 | A | Webhook: valid, one byte changed, 3 hours old, sent twice, empty secret, unsigned URL validation | 200, 401, 401, 200 with one change, 503, 401 | 75 to 77 |
| 27 | A | GET a setup link and a guest link 5 times | Nothing consumed, no guest created | 07, 79 |
| 28 | M | Install with `AllowOverride None`. Request the config, database, log and `.git/HEAD` | Not served, or the installer stops | 80 to 82 |
| 29 | A | Cause an exception that contains a phone number and a password | Page shows only the error ID, log has neither value | 84, 86 |
| 30 | A | Send a false `Host` header | No generated link contains it | 85 |
| 31 | A | Change one byte in an enabled plugin and run the daily job | Warning | 92 |
| 32 | A | Call the recursive delete with the root, a parent folder, a symlink and a root without marker | Refused | 95 |
| 33 | A | Back up during writes, restore, run `integrity_check` | `ok`, no old session works | 96, 97 |
| 34 | A | Run `composer audit` and the secret scanner, compare `THIRD_PARTY.md` hashes | Clean | 83, 93 |
| 35 | M | Page in another folder on the same origin tries to delete a user | Stopped by step-up. Document that reading works | 100 to 102 |
| 36 | M | 40 users log in within one minute on the target host | No 5xx except short 503, login under 5 s | 12 |

## 5. Known gaps

- **Second factor:** ASVS level 2 asks for it for all users. We plan it for staff only.
- **Student passwords** of 10 characters are below the NIST value for a single factor.
- **Own HTML sanitiser:** ASVS 1.3.1 asks for a well-known library. The nonce CSP is the second layer, and the interface
  allows a library.
- **Virus scan and external log server** [5.4.3, 16.4.3] are not available on normal shared hosting. Plugins could add them.
- **Deck and guest tokens are in URLs** [14.2.1]. This cannot be avoided for sandboxed decks. Short lifetimes reduce the risk.
- **Hosting account:** another compromised app in the same account can read everything.
- The browser tests used one browser (Edge 159). They must be repeated in Firefox and Safari before release.

## 6. What was tested for this document

- Password timing with the command line PHP 8.4 of a one core shared cPanel host, one run each: Argon2id (19456 KiB, 2, 1)
  48 ms, bcrypt 10, 11 and 12: 52, 103 and 206 ms, SHA-512 crypt with 10000 rounds: 3 ms.
- PHP 8.2: `password_verify()` accepts `$6$` hashes, and `password_needs_rehash()` returns true for them. Bcrypt
  accepted a different password when only byte 73 differed.
- Browser behaviour with a small PHP test server on `localhost` and headless Edge 159, reading the request log and the
  results of a test page: cookies per request type, `Sec-Fetch-Site`, `Origin`, `Referer`, CORS, CORP and cookie prefixes.
- Not tested: LiteSpeed's internal file sending, PDF viewers, full screen inside the sandbox, Zoom retry timestamps.

## 7. Sources

OWASP
- ASVS 5.0.0, chapters V1, V3, V5, V6, V7, V8, V13, V14, V16: https://github.com/OWASP/ASVS/tree/v5.0.0/5.0/en
- Password storage: https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html
- Authentication: https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html
- Device cookies (read as a search summary): https://owasp.org/www-community/Slow_Down_Online_Guessing_Attacks_with_Device_Cookies
- Sessions: https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html
- CSRF: https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html
- XSS: https://cheatsheetseries.owasp.org/cheatsheets/Cross_Site_Scripting_Prevention_Cheat_Sheet.html
- HTTP headers: https://cheatsheetseries.owasp.org/cheatsheets/HTTP_Headers_Cheat_Sheet.html
- CSV injection: https://community.owasp.org/attacks/CSV_Injection

NIST
- SP 800-63B-4: https://pages.nist.gov/800-63-4/sp800-63b.html

PHP, SQLite, Apache
- https://www.php.net/manual/en/function.password-hash.php
- https://www.php.net/manual/en/function.password-verify.php
- https://www.php.net/manual/en/class.dom-htmldocument.php
- https://www.php.net/manual/en/pdo.setattribute.php
- https://www.sqlite.org/security.html
- https://www.sqlite.org/lang_vacuum.html
- https://httpd.apache.org/docs/2.4/mod/core.html (AllowOverride)

Browser behaviour
- https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Set-Cookie
- https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Content-Security-Policy/sandbox
- https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Content-Security-Policy/form-action
- https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Origin
- https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Cross-Origin-Resource-Policy
- https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Clear-Site-Data
- https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Service-Worker-Allowed
- https://web.dev/articles/securely-hosting-user-data
- https://web.dev/articles/bfcache

Services
- Cloudflare headers: https://developers.cloudflare.com/fundamentals/reference/http-headers/
- Cloudflare ranges: https://www.cloudflare.com/ips-v4 and https://www.cloudflare.com/ips-v6
- Zoom webhooks: https://developers.zoom.us/docs/api/webhooks/
- Google Sheets input option: https://developers.google.com/workspace/sheets/api/reference/rest/v4/ValueInputOption
- Moodle password class (import format): https://github.com/moodle/moodle/blob/main/public/lib/classes/authentication/password.php
