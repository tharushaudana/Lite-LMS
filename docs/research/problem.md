# Problem research: running an LMS on a small server

Date: 2026-12-22. Companion file: [alternatives-and-plugins.md](alternatives-and-plugins.md).

This document explains why Lite-LMS exists and what it must do. It covers small businesses, tuition classes and
training centres that run Moodle or a similar system on shared hosting or a 1 to 2 GB server.

## How to read the evidence

| Mark | Meaning |
|---|---|
| (no mark) | We opened the linked page and it supports the statement. |
| **[excerpt]** | We saw the statement only in a search result excerpt. The page refused automated reading or was not opened. Check it before quoting it. |
| **[case]** | Measured on one real site (section 2). One site is not proof of a general rule. |
| **[inference]** | Our own reasoning or arithmetic. |
| **[unverified]** | We believe it is likely but found no good source. |

The Moodle forums blocked automated reading, so every moodle.org forum thread below is marked [excerpt]. We found no
independent survey of small class operators. The needs in section 4 rest on the case study, a few studies and vendor
pages, and should be tested with real operators.

## 1. Summary

1. Shared hosting limits CPU, memory, disk speed, processes and database use for each account. A heavy page uses up
   several of these at once.
2. Database throttling can apply to the **whole hosting account**. An LMS can be cut because of another site on the
   same account. A lighter LMS lowers the risk but cannot remove it.
3. Moodle's stated minimum versions are now high (PHP 8.3, MySQL 8.4 or MariaDB 11.4), and it wants cron every minute.
   Many cheap plans cannot give this.
4. The worst moment is the start of a class, when everyone logs in within a minute or two. Average load says little.
5. Small operators mostly need student records, access control tied to payment, live class links, attendance, files and
   messages people will read. Most of a large LMS is unused by them **[case]**.

## 2. Case study (anonymised)

A training centre with about 100 students on a shared cPanel account. It runs a current Moodle 5.x release with a few
custom plugins. The account has 1 CPU core, CloudLinux with MySQL Governor, and several other sites on it.

### 2.1 What happened

| Observation | Value |
|---|---|
| Database connections allowed, normal | 25 |
| Database connections allowed, while restricted | 1 |
| Restrictions per day, over about three weeks | 1 to 8 |
| Length of each restriction | about 10 to 30 minutes |
| Users who saw "Database connection failed" on the worst day | 17 |
| When | some during evening classes, some right after a deployment |

A second request during a restriction got a "too many connections" error, and students saw a failure page.

### 2.2 What each page cost

| Page or action | Measured cost |
|---|---|
| Dashboard, page and its background calls | about 30 to 140 database reads, depending on cache state and what was counted |
| Dashboard page alone, warm caches | 29 reads, 1.2 writes, 7.5 ms of database time |
| Two background calls made by the dashboard | 17 and 16 reads |
| Course page, warm caches | 34 reads, 1 write, 7 ms of database time |
| One full student cycle | about 206 queries |
| Login and joining a live class | about 50 reads and 12 writes per student |
| Scheduled tasks over 3 days | 6,069 task runs, 9,476 reads, 1,768 writes |

Two measurements of the dashboard exist: about 140 reads in a later check, and 29 plus 17 plus 16 reads with warm
caches. They were taken in different ways. Do not quote 140 as the cost of one warm page.

### 2.3 Load test, before and after a request queue

The operator added a small queue in front of Moodle. It lets 4 requests use the database at once and makes the others
wait. Some reads were also cached. The test used virtual users that never paused, which is harsher than real students.

| Virtual users | Before | After |
|---|---|---|
| 5 and 10 | 0 errors | 0 errors |
| 20 | 68% failed | 0 errors, 95th percentile 5 s |
| 30 | 88% failed, up to 19 s | 0 errors, 95th percentile 3.7 s, slowest 12 s |
| 30 logins at once | 0 errors, 3 to 4 s | 0 errors, 3.4 to 4.3 s |

The queue stopped the errors in the test, and the average queue wait was 30 ms. Pages were still slow because of the
single CPU core. In live use the queue hid most failures but not all of them.

### 2.4 What this does and does not prove

- The LMS used little database time, so it probably did not cause the cuts alone. The likely cause is that the limiter
  counts the whole account, or that the host set low limits. The host has not confirmed this.
- CloudLinux documents that Governor can group database users by account (section 3.1), which supports the first idea.
- The proof that a lighter LMS would have avoided these cuts **does not exist**. Lite-LMS must not claim it.

### 2.5 Other problems on the same site

- Files in the upload store were deleted on two nights by something on the host. Database rows stayed, so logos and
  course files broke. The cause was not found. A second hard-linked copy now restores them.
- The host rewrote every-minute cron lines to every 15 minutes.
- Command line PHP had `max_input_vars` at 1000, below what Moodle needs, although web PHP was set correctly.
- Adding or removing a plugin folder without running the upgrade script stopped all scheduled tasks.
- The web server's page cache had to be turned off for Moodle. Cached files had skipped the login check.
- The firewall blocked an office address during a load test, for every site on the account.
- Mail was likely to reach spam because the sending server was missing from the SPF record. Staff sent passwords by
  WhatsApp instead.

## 3. Problems small operators face

### 3.1 Database limits

- CloudLinux MySQL Governor tracks CPU, read and write use over several time windows. In its default active mode, a user
  who passes the limits has their queries run inside their own resource container, together with their PHP
  ([CloudLinux docs](https://docs.cloudlinux.com/cloudlinuxos/cloudlinux_os_components/#mysql-governor)).
- The same page shows `user_max_connections="30"` for a restricted user in its example configuration. Hosts can choose
  a lower number. The case site saw 1.
- It also says statistics are aggregated for the account name when database users share a prefix, and that cPanel
  database users are mapped to their account. So several sites on one account can share one budget **[inference]**.
- The current default restriction ends after 1 minute without passing the limit. An older mode has steps of 60 seconds,
  15 minutes, 1 hour and 1 day. The 10 to 30 minute cuts in the case do not match the current default, so the host may
  use other settings **[inference]**.
- A Moodle forum thread reports the `max_user_connections` error on shared hosting. Replies suggest a higher limit or a
  different host ([thread](https://moodle.org/mod/forum/discuss.php?d=272730)) **[excerpt]**.
- Bluehost tells shared customers to contact support, and says the limit can be changed on VPS and dedicated plans
  ([Bluehost](https://www.bluehost.com/help/article/bh-max-user-connections-vs-too-many-connections-mysql-errors)).

### 3.2 Account limits on CPU, memory, disk speed and requests

CloudLinux recommends these limits for a typical hosting account
([limits](https://docs.cloudlinux.com/cloudlinuxos/limits/)):

| Limit | Typical account | High-end account |
|---|---|---|
| CPU | 1 core | 2 cores |
| Memory | 1 GB | 2 GB |
| Disk throughput | 1 MB/s | 4 MB/s |
| Disk operations per second | 1024 | 1024 |
| Processes | 100 | 150 |
| Concurrent dynamic requests ("entry processes") | 20 | 40 |

When the concurrent request limit is reached, the web server returns error 508. LiteSpeed counts entry processes
differently (same page).

What this means for the design **[inference]**:

- With 1 core, a page that needs 20 ms of CPU has a ceiling of about 50 pages per second. At 200 ms it is about 5.
  **CPU time per request sets the capacity**, and query count is one part of it.
- Password checks are slow on purpose. In the case study a check took about 23 ms of CPU at the median in a separate
  test runtime. If a check takes 50 to 250 ms on the host, 100 logins need 5 to 25 seconds of one core. Long, safe
  sessions matter as much as fast pages at class start.
- 1 MB/s of disk throughput cannot serve video to a class. Recordings should stay on Zoom, YouTube or object storage.
- Moving from MySQL to SQLite avoids the database user limit. The work then counts against the account's CPU and disk
  limits, so queries still have to be few.

### 3.3 Official requirements and sizing rules

| System | Stated requirement |
|---|---|
| Moodle, hardware | 200 MB for code, 5 GB "realistic minimum" disk, 512 MB memory minimum, 1 GB or more recommended ([Installing Moodle](https://docs.moodle.org/503/en/Installing_Moodle)) |
| Moodle, sizing | "Very roughly, worst case", as few as 10 to 20 concurrent users per GB of memory. A process can easily use more than 50 MB ([Performance FAQ](https://docs.moodle.org/503/en/Performance_FAQ)) |
| Moodle 5.3, software | PHP 8.3, `max_input_vars` 5000, the sodium extension, MySQL 8.4 or MariaDB 11.4 or PostgreSQL 17 ([release notes](https://moodledev.io/general/releases/5.3)) |
| Open edX (Tutor) | 4 GB memory minimum, 8 GB recommended ([Tutor docs](https://docs.tutor.edly.io/gettingstarted/requirements.html)) **[excerpt]** |
| Canvas | At least 8 GB of memory recommended ([Canvas wiki](https://github.com/instructure/canvas-lms/wiki/Production-Start)) |
| Chamilo 3 | 2 vCPUs, 4 GB memory. Tested with 2 GB. The project says it has done no load testing ([README](https://github.com/chamilo/chamilo-lms)) |
| ILIAS 11 | "Absolute minimum" of a dual core CPU and 4 GB of memory ([install guide](https://github.com/ILIAS-eLearning/ILIAS/blob/release_11/docs/configuration/install.md)) |
| LearnDash mobile app | 16 GB and 8 cores for 150 concurrent users. This is a vendor table for the app, not for normal LearnDash pages ([LearnDash](https://learndash.com/support/kb/learndash-app/uncategorized/hosting-recommendations-app/)) |

Moodle's FAQ also says cheap shared hosting "may not provide sufficient resources to run Moodle properly". By its worst
case rule, a 1 GB account may serve only 10 to 20 active users.

### 3.4 Slow dashboards and many queries

- A Moodle tracker issue (MDL-83625) reports a dashboard calendar query that ran about 90 million times in four hours on
  a large site. Turning off the calendar and upcoming events blocks cut the load
  ([issue](https://tracker-old.moodle.org/browse/MDL-83625)) **[excerpt]**.
- Other issues describe a "My courses" page that gets slower as a user's course count grows, for example
  [MDL-81304](https://tracker-old.moodle.org/browse/MDL-81304) **[excerpt]**.
- These are large sites. The lesson for a small one is that cost must not grow with the number of courses, events or
  plugins.
- In WordPress systems, logged-in pages normally bypass the page cache, so each student request reaches PHP
  ([Rapyd, a vendor](https://rapyd.cloud/blog/best-hosting-for-learndash/)) **[excerpt]**.

### 3.5 Scheduled tasks

- Moodle recommends running cron every minute ([Cron](https://docs.moodle.org/503/en/Cron)).
- Moodle's own cPanel guide says "Every minute is not permitted under many hosting plans"
  ([cPanel guide](https://docs.moodle.org/500/en/cPanel_Shared_Hosting_Installation)).
- One host set the shortest interval on shared accounts at 15 minutes
  ([A2 Hosting](https://a2hosting.com/kb/a2-hosting-products/smart-system-notifier/high-cpu-usage-on-shared-hosting-accounts))
  **[excerpt, page has since moved]**. The case site saw the same interval.
- WordPress can run without system cron by checking tasks on page loads. Tasks then run late when nobody visits
  ([WordPress](https://developer.wordpress.org/plugins/cron/)).

### 3.6 File delivery

- Moodle checks access in PHP and sends files through `pluginfile.php`. Its docs say X-Sendfile improves performance for
  large files ([recommendations](https://docs.moodle.org/503/en/Performance_recommendations)) and is "a big win as it
  frees PHP from delivering files" ([Nginx page](https://docs.moodle.org/503/en/Nginx)).
- This needs web server configuration, which shared customers often cannot change **[inference]**. Lite-LMS should detect
  what the host supports and fall back to PHP.
- A slow phone download through PHP holds one of the 20 concurrent request slots until it ends **[inference]**.

### 3.7 PHP settings, versions and upgrades

- Moodle needs `max_input_vars` of 5000, and its docs say the PHP default of 1000 is too low
  ([docs](https://docs.moodle.org/503/en/Environment_-_max_input_vars)) **[excerpt]**.
- Moodle's cPanel guide says the installation fails if the host does not meet the PHP and database versions. The
  operator must then upgrade the plan or move.
- Moodle warns that every added plugin is something more to worry about at upgrade time, and asks what you will do if it
  does not work in a later version ([Installing plugins](https://docs.moodle.org/503/en/Installing_plugins)).
- One forum user reported that all third-party plugins were missing after a 4.3 to 4.4 upgrade, and restored a backup
  ([thread](https://moodle.org/mod/forum/discuss.php?d=458490)) **[excerpt]**.

### 3.8 Disk space, file counts and backups

- Shared plans limit the number of files as well as disk space. Namecheap lists 300,000 on its smaller plans and leaves
  accounts above 200,000 out of its automatic backups, except on one plan
  ([Namecheap](https://www.namecheap.com/support/knowledgebase/article.aspx/9331/29/how-to-check-the-number-of-inodes-in-your-hosting-account)).
  HostGator lists 100,000 and 250,000 ([HostGator](https://www.hostgator.com/help/article/inode-limits)).
- When the limit is reached no new files can be created, even with free disk space
  ([Hostinger](https://www.hostinger.com/support/1583210-what-is-the-inode-limit-and-what-happens-when-it-is-reached/)).
- A full Moodle backup needs the database, the data folder and the code
  ([Site backup](https://docs.moodle.org/503/en/Site_backup)).
- Moodle says course backups "should never be used as a primary backup system" unless the host does not allow site
  backups. They use a lot of time and CPU, and can stay unfinished if cron runs out of time
  ([course backup](https://docs.moodle.org/503/en/Automated_course_backup)).

### 3.9 Cache configuration

- Many Moodle caches default to disk, which the docs call "rather slow overall". They recommend Redis for large sites
  ([recommendations](https://docs.moodle.org/503/en/Performance_recommendations)). Cheap shared plans often have no Redis
  **[unverified]**.
- A cache in front of private pages can break access control. The case site saw this.

### 3.10 Email

- Shared hosts limit outgoing mail. InMotion lists 250 messages per hour for each domain
  ([InMotion](https://www.inmotionhosting.com/support/edu/whm/set-max-hourly-email-limit/)) and Hostinger cPanel plans
  start at 200 ([Hostinger](https://www.hostinger.com/support/6550582-parameters-and-limits-of-cpanel-email)) **[excerpt]**.
- One announcement to 100 students in 3 courses is up to 300 messages, which passes both limits **[inference]**.
- New operators often do not know they need SPF and DKIM records **[unverified]**.

### 3.11 Malware scanners and firewalls

- Host scanners can flag good files. In 2020 an Imunify360 signature marked a core WordPress file as malicious. The
  vendor fixed it in about 14 hours. Sites set to clean, quarantine or delete had to restore the file
  ([Imunify360](https://blog.imunify360.com/false-positive-smw-blkh-46666-auto)).
- We found no source that links a scanner to lost Moodle upload files. The case site's loss is unexplained.
- In a Patchstack test, popular hosts blocked only 26% of vulnerability attacks
  ([Patchstack 2026](https://patchstack.com/whitepaper/state-of-wordpress-security-in-2026/)). The LMS must be safe
  without help from the host.

### 3.12 Interface and admin complexity

- A 2025 study at a Philippine university used focus groups and a questionnaire on a Moodle-based LMS. Students had
  trouble finding their classrooms, and usability was one of six themes for improvement
  ([Llamas et al.](https://files.eric.ed.gov/fulltext/EJ1478923.pdf)).
- A Hong Kong study with 41 teachers and 41 students found that users need training and a better interface
  ([Springer](https://link.springer.com/article/10.1007/s10758-024-09734-5)) **[excerpt]**.
- Both studies cover universities. We found no study of small training businesses, and vendor pages that call Moodle too
  complex are selling a competing product.

### 3.13 WordPress LMS plugins

- They run on cheap hosts, but the result depends on the theme and every other plugin.
- Security is a recurring cost. Wordfence lists SQL injection problems in
  [LearnDash](https://www.wordfence.com/threat-intel/vulnerabilities/wordpress-plugins/sfwd-lms),
  [Tutor LMS](https://www.wordfence.com/threat-intel/vulnerabilities/wordpress-plugins/tutor/tutor-lms-elearning-and-online-course-solution-406-unauthenticated-sql-injection)
  and
  [LearnPress](https://www.wordfence.com/threat-intel/vulnerabilities/wordpress-plugins/learnpress/learnpress-wordpress-lms-plugin-427-unauthenticated-sql-injection-via-c-only-fields).
  Some need no login **[excerpt]**.

## 4. What small class operators need and what they get

| Need | What a typical LMS gives | Gap | Evidence |
|---|---|---|---|
| Staff add students by hand or approve a short form | Self-enrolment, cohorts, many role settings | Too many steps for one common task | [case] |
| Send login details and links on WhatsApp | Email and an in-app message system | People may never see the message | [case], studies below |
| Allow or stop access when a monthly or daily fee is paid or missed | Online checkout, or nothing | Cash and bank transfer need a simple paid or unpaid switch that keeps the student's history | [case], vendor pages |
| Run Zoom classes with a personal link for each student | A plugin with several API scopes | Shared links get passed on, and names do not match records | [case] |
| Attendance without manual matching | Reports that depend on scheduled tasks and the Zoom plan | Late or missing data | [mod_zoom README](https://github.com/ncstate-delta/moodle-mod_zoom) |
| Recordings for the right students | File upload or a pasted link | Large files do not fit shared hosting | [inference] |
| Pages that work on a cheap phone with weak data | Script-heavy pages | Slow first load | Studies below |
| Local language | Language packs of varying quality | Local words and mixed-language teaching | [case] |
| A spreadsheet of students and attendance | CSV export | Staff keep a second copy by hand | [case] |

Supporting evidence:

- **Phones come first in some markets.** In Sri Lanka, 21.4% of households had a desktop or laptop in the first half of
  2025. Smartphones made up 79.7% of the devices used for internet or email. In rural areas it was 81.5%
  ([Department of Census and Statistics](https://www.statistics.gov.lk/Resource/en/ComputerLiteracy/Bulletins/2025-FirstSixMonths.pdf)).
- **Data cost and weak connections matter.** In a Cameroon study of WhatsApp teaching with 229 students and 40 lecturers,
  82.1% of students found the connection cost a challenge, 87.8% had connection problems and 83.8% had trouble uploading
  or downloading files ([study](https://pmc.ncbi.nlm.nih.gov/articles/PMC8486629/)). In the same study 83.4% of students
  were less satisfied than with classroom lessons, so WhatsApp alone is not a good LMS.
- **WhatsApp does not reach everyone.** A 2020 report describes a teacher who could not form a group because many
  students had no smartphone
  ([Sunday Times](https://www.sundaytimes.lk/200517/news/lesson-in-inequality-as-education-goes-from-classroom-to-home-402792.html)).
- **Personal Zoom links are possible.** Adding a registrant "provides a unique join URL for each participant"
  ([Zoom docs](https://developers.zoom.us/docs/isv/workflows/join-meeting-reg/)). Participant reports need a licensed
  Zoom account (mod_zoom README).
- **Fees are a main concern**, according to vendors of coaching software in India, for example
  [Classpro](https://blog.classpro.in/coaching-management-software-for-institutes/) **[excerpt]**. These are sales pages.

## 5. Requirements

"Must" is needed for the first release. "Should" can follow. Number targets are **proposals** to be checked by
measurement on a real 1 core shared account.

### Hosting and performance

| ID | Level | Requirement | Reason |
|---|---|---|---|
| R1 | Must | Run on ordinary PHP shared hosting with no root, Docker, Node, Redis or Java on the server | 3.3 |
| R2 | Must | Need only common PHP extensions and default PHP limits. No form may depend on more than 1000 input fields | 3.7 |
| R3 | Must | Make at most 10 database queries on a normal student page. An automatic test fails when a page goes over | 2.2, 3.4 |
| R4 | Must | Keep page cost flat as courses, events and installed plugins grow | 3.4 |
| R5 | Must | Aim for 30 ms of CPU or less on a normal page (95th percentile) on the reference host | 3.2 |
| R6 | Must | Handle a class start: 300 students open the class page within 2 minutes, with 100 fresh logins, no errors, on 1 core and 1 GB | 1, 3.2 |
| R7 | Must | Keep students signed in safely between classes, so class start does not mean a password check for everyone | 3.2 |
| R8 | Must | Use one database connection per request, opened only when needed and never held during calls to Zoom or other services | 3.1 |
| R9 | Must | When the database is busy, retry briefly, then show a small page that reloads itself. Never show a raw error | 2.1 |
| R10 | Must | Support SQLite and MySQL or MariaDB with the same features. Check that SQLite storage is local, because WAL "does not work over a network filesystem" ([SQLite](https://sqlite.org/wal.html)) | 3.1 |
| R11 | Must | Keep write transactions short, because SQLite allows one writer at a time. Do not write a log row on every click | 3.1 |
| R12 | Must | Work with cron every 15 minutes. Urgent work must not wait for cron. An idle run should be close to free | 3.5 |
| R13 | Must | Let the web server send files after PHP checks access. Fall back to PHP with range support | 3.6 |
| R14 | Should | Keep recordings outside the host by default, with access checked by the LMS | 3.2 |
| R15 | Must | Use few files: under 5,000 for code and cache on a new site, with a limit on cache files | 3.8 |

### Daily work

| ID | Level | Requirement | Reason |
|---|---|---|---|
| R16 | Must | Add or approve a student and give course access on one screen in under a minute | 4 |
| R17 | Must | Revoke and restore access per course without losing history. The change applies on the next request | 4 |
| R18 | Must | Record cash and bank transfer payments per month or per class day, and show who is unpaid | 4 |
| R19 | Must | Prepare WhatsApp messages with one tap, with no paid API needed | 4 |
| R20 | Must | Give each student a personal live class link, checked by the LMS at the moment of joining | 4 |
| R21 | Must | Record attendance and match it to student records without relying on display names | 4 |
| R22 | Must | Export students, payments and attendance as CSV. Google Sheets sync should be a plugin | 4 |
| R23 | Must | Never depend on email for a core task. Send through authenticated SMTP, in batches under the host's hourly limit | 3.10 |

### People and language

| ID | Level | Requirement | Reason |
|---|---|---|---|
| R24 | Must | Design for a 360 px phone first. Aim for 100 KB or less on a first student page, without course images | 4 |
| R25 | Must | Core student tasks work without JavaScript or with a failed script load | 4 |
| R26 | Must | All text is translatable, any script displays correctly, and a site can change single words | 4 |
| R27 | Must | A student reaches the next class and the latest material within one tap of the home page | 3.12 |

### Safety and upkeep

| ID | Level | Requirement | Reason |
|---|---|---|---|
| R28 | Must | Keep code, data and secrets outside the web root where the host allows it, with a tested block where it does not | 3.11 |
| R29 | Must | Mark private pages and files as not cacheable, and test this through a host cache and a CDN | 3.9 |
| R30 | Must | Upgrade with one command or one button: check requirements, back up, migrate, and restore on failure | 3.7 |
| R31 | Must | Make one backup that holds the database, uploads and settings. It resumes in small steps, can go off the server, and has a restore test | 3.8 |
| R32 | Must | Check that stored files still exist, and report missing or changed files to the admin | 2.5 |
| R33 | Must | Show a health page: cron age, database waits, disk and file count, mail status, missing files, slow pages, cost per plugin | 2.5 |
| R34 | Must | A broken plugin cannot stop the site or other tasks. An admin can turn it off without the web interface | 2.5, 3.7 |
| R35 | Must | Limit login attempts, protect every form, escape output by default and use prepared queries everywhere | 3.11, 3.13 |
| R36 | Should | Import users, courses, enrolments and files from Moodle, including a way to keep existing passwords | 2 |

## 6. Limits of this research

- Lite-LMS cannot fix a host that throttles the whole account. The docs should say so and explain how to check.
- One case study is not a market study. Interview at least 5 to 10 operators before adding features beyond the "Must" list.
- SQLite's guidance of 100K hits per day is a general one ([SQLite](https://sqlite.org/whentouse.html)). It says nothing
  about 300 students in 2 minutes. R6 must be proven by a load test on real shared hosting.
- The targets in R3, R5, R6, R15 and R24 are design choices, not published standards.

## 7. Main sources

- CloudLinux: [MySQL Governor](https://docs.cloudlinux.com/cloudlinuxos/cloudlinux_os_components/#mysql-governor),
  [limits](https://docs.cloudlinux.com/cloudlinuxos/limits/)
- Moodle docs: [Installing](https://docs.moodle.org/503/en/Installing_Moodle),
  [Performance FAQ](https://docs.moodle.org/503/en/Performance_FAQ),
  [Performance recommendations](https://docs.moodle.org/503/en/Performance_recommendations),
  [Cron](https://docs.moodle.org/503/en/Cron),
  [cPanel guide](https://docs.moodle.org/500/en/cPanel_Shared_Hosting_Installation),
  [Site backup](https://docs.moodle.org/503/en/Site_backup),
  [5.3 release notes](https://moodledev.io/general/releases/5.3)
- SQLite: [When to use](https://sqlite.org/whentouse.html), [WAL](https://sqlite.org/wal.html)
- Security: [Patchstack 2026 report](https://patchstack.com/whitepaper/state-of-wordpress-security-in-2026/)
- Users: [Sri Lanka computer literacy bulletin 2025](https://www.statistics.gov.lk/Resource/en/ComputerLiteracy/Bulletins/2025-FirstSixMonths.pdf),
  [WhatsApp teaching study](https://pmc.ncbi.nlm.nih.gov/articles/PMC8486629/),
  [Moodle user experience study](https://files.eric.ed.gov/fulltext/EJ1478923.pdf)
- Case study: private measurements by the operator, shared here without identifying details
