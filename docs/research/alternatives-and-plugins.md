# Alternatives and plugin system lessons

Date: 2026-12-22. Companion file: [problem.md](problem.md). Evidence marks ([excerpt], [inference], [unverified]) have
the same meaning as in that file, and R numbers refer to its requirement list.

## 1. Summary

- Several good open source systems exist. Chamilo, ILIAS and Gibbon state 4 GB of memory or more. Frappe Learning and
  ClassroomIO need Docker or a full server.
- Gibbon and Forma are the closest to cheap PHP hosting. Gibbon is built around running a school. We could not confirm
  much about Forma's performance or activity.
- Google Classroom needs no server, but it does not cover fees, revoking access for non-payment, or Zoom attendance.
- The open space is narrow: a self-hosted LMS for live classes with a published cost per page, on a normal shared account.
- In WordPress, most reported security problems are in plugins. Speed problems tend to come from work that plugins add to
  every request. The plugin API needs firm limits from the first release.

## 2. Comparison

| System | Stack | Stated hosting needs | Cheap PHP shared hosting | Extension model | Gap for a small class operator |
|---|---|---|---|---|---|
| **Moodle** | PHP, SQL database | 1 GB or more recommended. 5.3 needs PHP 8.3 and MySQL 8.4 or MariaDB 11.4 ([docs](https://docs.moodle.org/503/en/Installing_Moodle), [release](https://moodledev.io/general/releases/5.3)) | Possible for small sites, with cron and version problems | 56 plugin types listed ([docs](https://moodledev.io/docs/5.1/apis/plugintypes)) | Heavy pages, many settings, no simple fee control |
| **Chamilo 3** | PHP 8.3 to 8.5, MariaDB or MySQL | 2 vCPUs and 4 GB, tested with 2 GB. No load testing. Own domain or subdomain ([README](https://github.com/chamilo/chamilo-lms)) | Partly. One-click installers such as Softaculous are mentioned, but the memory figure is above a typical account | Plugin folder, 59 entries in `public/plugin` when checked | Wide feature set, no performance target for small hosts |
| **ILIAS 11** | PHP, MySQL or MariaDB, plus Node.js, a JDK, Ghostscript and ImageMagick in its version table | Dual core and 4 GB "absolute minimum" ([guide](https://github.com/ILIAS-eLearning/ILIAS/blob/release_11/docs/configuration/install.md)) | No, in practice [inference] | Plugins. The guide says not to change core files | Made for large institutions |
| **Forma LMS** | PHP 8.0 to 8.2, MySQL 5.7 to 8.0 | No memory figure in its [README](https://github.com/formalms/formalms) | Likely [inference] | Events and plugins | PHP range stops at 8.2. Corporate training focus [unverified] |
| **Gibbon** | PHP 8.0+, MySQL 8.0+ | 4 to 8 GB for small schools. Shared hosting is named as an option ([docs](https://docs.gibbonedu.org/reference/system-requirements)) | Yes, according to its docs | Modules and themes | School administration first, not live online classes |
| **Frappe Learning** | Python, Frappe Framework, MariaDB, Redis, Node.js | Docker-based production install ([README](https://github.com/frappe/lms)) | No | Frappe apps | Good modern design and Zoom live classes, but needs a VPS |
| **ClassroomIO** | TypeScript, PostgreSQL, Redis, object storage, jobs worker | Docker, several services ([self-host guide](https://github.com/classroomio/classroomio/blob/main/docker/docs/SELF_HOST.md)) | No | No plugin system found [unverified] | Needs a VPS and several running services |
| **Open edX** | Python, many services in Docker | 4 GB minimum, 8 GB recommended ([Tutor](https://docs.tutor.edly.io/gettingstarted/requirements.html)) [excerpt] | No | XBlocks and Tutor plugins | Far too large |
| **Canvas** | Ruby on Rails, PostgreSQL | At least 8 GB recommended ([wiki](https://github.com/instructure/canvas-lms/wiki/Production-Start)) | No | LTI and Rails plugins [unverified] | Far too large |
| **WordPress LMS plugins** | PHP, MySQL, WordPress | Depends on the theme and plugins | Yes | WordPress hooks | Logged-in pages skip the page cache [excerpt], many parts to patch, key features often paid |
| **Google Classroom** | Hosted by Google | None. 250 members per class on a personal account, 1,000 on Workspace ([limits](https://support.google.com/edu/classroom/answer/7300976?hl=en)) | Not needed | API and add-ons | No fee or revoke workflow and no own brand [inference]. Every student needs a Google account |

Notes:

- ClassroomIO is sometimes described as a Supabase project **[unverified]**. Its current guide lists PostgreSQL, Redis and object storage.
- Older articles describe Chamilo 2. The repository now shows version 3.
- We did not install or measure any of these systems. The table compares published information, not speed.
- Moodle, Chamilo, ILIAS, Forma, Gibbon, Frappe Learning and ClassroomIO all had repository activity in late 2026. For
  Forma we found no GitHub release entry. We did not check Open edX and Canvas for this.

### What Lite-LMS should learn from them

1. **Do not rebuild the big ones.** If an operator needs SCORM, a deep gradebook or accreditation reports, the docs should
   point them to Moodle, Chamilo or ILIAS.
2. **Frappe Learning is the closest product match** for batches with Zoom classes, and a good reference for interface
   quality. The hosting model is the difference.
3. **Publish numbers.** Chamilo openly says it has no load test. A repeatable load test on a real shared account would be
   a clear and honest advantage.
4. **Keep the claim small.** "Lightest LMS" cannot be proven. "Runs a class of 300 on a 1 core shared account, and here is
   the test" can be, once R6 is met.

## 3. Plugin systems: what worked and what did not

### Moodle

- **Worked:** plugins have a fixed folder layout, a version file, their own tables and install steps, and declared
  permissions and tasks. This let the ecosystem grow for many years.
- **Slow:** the older callback system looked for functions in every plugin's `lib.php`. A tracker issue calls it slow
  because all those files had to be loaded ([MDL-44078](https://tracker-old.moodle.org/browse/MDL-44078)) **[excerpt]**.
- **Fix:** the newer Hooks API uses typed hook classes based on PSR-14 and a `db/hooks.php` list that is cached. Admins
  can see all callbacks on one page, and can reorder or disable one in `config.php`
  ([Hooks API](https://moodledev.io/docs/5.1/apis/core/hooks)).
- **Hard:** 56 plugin types is a lot to learn. A plugin folder deleted by hand leaves the system in a state it must repair,
  and one uninstalled in the interface returns if its folder stays
  ([Installing plugins](https://docs.moodle.org/503/en/Installing_plugins)).

### WordPress

- **Worked:** one simple idea (actions and filters), one folder, and an easy install. This made it very popular.
- **Slow:** plugins can store options that load on every request. WordPress 6.6 stopped loading options over 150 KB by
  default and warns when the total passes 800 KB
  ([Core post](https://make.wordpress.org/core/2024/06/18/options-api-disabling-autoload-for-large-options/)).
- **Insecure:** plugins had 91% of the 11,334 new vulnerabilities found in the WordPress ecosystem in 2025, and core had 6.
  46% had no fix in time for public disclosure. For heavily attacked ones, the weighted median time to first attack was
  5 hours ([Patchstack](https://patchstack.com/whitepaper/state-of-wordpress-security-in-2026/)).
- **Why** **[inference]**: any plugin can do anything, and safety checks such as nonces, permission checks, escaping and
  prepared queries are left to each author. A safe API makes the safe way the default and the short way.

### Kirby

- A plugin is a folder with one `index.php` that calls `Kirby::plugin('vendor/name', [...])` and lists what it extends. No
  Composer or build tool is needed ([Kirby guide](https://getkirby.com/docs/guide/plugins/plugin-setup-basic)).
- **Lesson:** one declaration that lists everything a plugin adds is easy to read, review and cache.

### Grav

- Plugins declare events in `getSubscribedEvents()`. The tutorial tells authors to check the route first and subscribe to
  more events only when needed, so no extra code runs
  ([tutorial](https://learn.getgrav.org/17/plugins/plugin-tutorial)).
- **Lesson:** the idea is right, but it depends on each author's discipline. If routes are in the manifest, the core can
  skip the plugin without loading it.

### FreshRSS

- An extension has a `metadata.json` and an `extension.php`. Extensions are of type `system` or `user`. Hooks have a
  priority, and scripts from other sites are blocked by the content security policy unless the extension declares them
  ([docs](https://freshrss.github.io/FreshRSS/en/developers/03_Backend/05_Extensions.html)).
- Its `init` method runs on every page load for enabled extensions, which is a cost to avoid.
- **Lesson:** a JSON manifest plus a strict default browser policy is a good small model.

### Main lessons

| What helped systems grow | What made them slow | What made them unsafe |
|---|---|---|
| A small, stable API with versions | Loading every plugin on every request | Raw access to SQL and request data |
| A plugin is one folder | Searching files for hooks at run time | Permission and form checks left to authors |
| Declared parts that core can list | Plugin settings loaded everywhere | Unescaped output by default |
| Own tables and migrations | Queries inside loops and template slots | Old plugins with no maintainer |
| Admins can turn one part off | Background tasks that run when idle | Installing code from the web with no check |

## 4. Rules for the Lite-LMS plugin API

A PHP plugin runs with the same rights as the core. On shared hosting **we cannot sandbox it**. The rules below reduce
mistakes and make a plugin reviewable. They do not make a hostile plugin safe, and the docs must say so.

### Structure

- **P1.** A plugin is one folder with a `plugin.json` manifest. The manifest lists id, version, supported core API range,
  PHP version, routes, hooks, slots, permissions, jobs, settings, tables and outside hosts it contacts.
- **P2.** Core reads manifests only on install, update, enable or disable, and writes one compiled PHP file that OPcache can
  hold. Normal requests never scan folders or parse JSON.
- **P3.** Plugin code loads only when its route, hook, slot or job runs. There is no `init` on every request. An enabled
  plugin that is not used on a page costs zero queries and zero included files.
- **P4.** Start with four extension points: **routes, events, slots and jobs**. Add another only when two real plugins
  need it.
- **P5.** Plugins never change core files, replace core classes or call each other's internals. They use events or a
  declared service.

### Performance

- **P6.** Each slot on a shared page has a budget, for example 1 query and 5 ms. Development mode shows an error when a
  plugin goes over. The live site records it on the health page (R33).
- **P7.** List pages use batch hooks. A plugin gets all row ids once and returns all values, so it cannot add one query
  per row.
- **P8.** Settings load per plugin, only when that plugin runs, with a size limit.
- **P9.** No calls to outside services during a page view, except on a route where the user asked for it. Such calls have a
  short timeout and run with no open transaction. Everything else goes to the job queue.
- **P10.** Jobs exist only when there is work. They are short, can be repeated safely, can resume, and retry with growing
  delays. An idle plugin adds no work to cron (R12).
- **P11.** Plugin scripts and styles load only on pages that use them, and count towards the page size target (R24).

### Security

- **P12.** Every route declares who can use it. A route without a permission does not register. "Public" must be written
  out.
- **P13.** Core checks the form token on every changing request before plugin code runs. Webhooks declare an exception and
  must verify a signature.
- **P14.** The database API accepts only bound parameters. Sort columns and directions come from an allowed list, since
  sort parameters appear in recent LMS plugin vulnerabilities (problem.md, 3.13).
- **P15.** Templates escape by default. Printing raw HTML needs a clearly named function that is easy to search for.
- **P16.** Uploads and downloads go through the core file API, which sets type, size, access and storage place. Never
  unserialize user data.
- **P17.** Secrets go through a core store. They never appear in logs, exports or pages after saving.
- **P18.** A default content security policy blocks outside scripts. A plugin declares the hosts it needs, and the admin
  sees them before enabling it.
- **P19.** No installing code from a web upload by default. Plugins come from Git, SSH or a signed package. If a web
  installer is added later, it checks a signature and shows the permissions.

### Lifecycle

- **P20.** Table names start with the plugin id. Migrations are numbered, run once, work on SQLite and MySQL, and run after
  an automatic backup.
- **P21.** Disable keeps data. Uninstall is separate, lists what will be deleted and offers an export first.
- **P22.** A missing plugin folder turns the plugin off and warns the admin. It never blocks the site, upgrades or other
  jobs. This is a direct lesson from the case study.
- **P23.** If a plugin throws in a slot, event or job, core logs it, leaves out that part and continues. After repeated
  failures it turns that part off and tells the admin. **Exception:** access checks fail closed.
- **P24.** The plugin API has its own version number. Breaking changes come only in a major version, after at least one
  minor version with a warning.
- **P25.** Core checks the API range before an upgrade and lists the plugins that will stop working.
- **P26.** A command line safe mode starts the site with all plugins off.

### Proof

- **P27.** Build the first features as plugins on the public API: registration, Zoom classes, sheet sync and messages. If
  they need private access, fix the API.
- **P28.** Ship a `plugin check` command that covers the manifest, missing permissions, raw SQL, raw output, query budget
  and both databases. Run it in CI for bundled plugins.
- **P29.** Provide one short example plugin and one page of docs. A developer or coding agent should be able to build a
  small plugin from these alone.

### Example manifest (a proposal, not final)

```json
{
  "id": "attendance",
  "name": "Attendance",
  "version": "1.0.0",
  "api": "^1.0",
  "php": ">=8.3",
  "permissions": ["attendance.view", "attendance.edit"],
  "routes": [
    { "method": "GET", "path": "/attendance/{course}", "handler": "Pages::show", "can": "attendance.view" },
    { "method": "POST", "path": "/attendance/{course}", "handler": "Pages::save", "can": "attendance.edit" }
  ],
  "events": { "class.ended": "Sync::queue" },
  "slots": { "course.tabs": "Tabs::link" },
  "jobs": ["Sync::run"],
  "outside_hosts": []
}
```

## 5. Open questions

1. Should access revoke and payment records be core or a plugin? We suggest that access is core, because every page depends
   on it, and that payments are a bundled plugin.
2. Which PHP version is the minimum? Security support for 8.2 ends on 31 December 2026 and for 8.3 on
   31 December 2027 ([PHP](https://www.php.net/supported-versions.php)). We suggest 8.3.
3. Do target hosts have LiteSpeed or X-Sendfile support for ordinary accounts? This decides how R13 works and needs a test
   on 3 or 4 real hosts.
4. Is there enough interest from outside plugin authors to justify a plugin directory? Leave it out until people ask.
