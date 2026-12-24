# Writing a plugin

A plugin is one folder. Put your own plugins in `<site>/plugins/<key>/` (they survive every update); plugins useful to
everyone live in `plugins/<key>/` in this repo. Turn one on by adding its key under `plugins` in `<site>/config.php`, then
run `php bin/lite migrate && php bin/lite build && php bin/lite plugin:check`.

```
plugins/hello-world/
  plugin.php            manifest: everything the plugin adds, in one array
  src/*.php             classes, namespace LitePlugin\HelloWorld (key in CamelCase), loaded only when used
  views/*.php           templates: View::page('hello-world::index', [...])
  lang/en.php, si.php   strings; key 'title' is used as t('hello-world.title')
  migrations/001_x.sql  run once, in order; table names start with the plugin's short name
  assets/*.css, *.js    joined into the one site CSS/JS file, so keep them tiny (JS runs in its own scope)
```

## The manifest

```php
<?php
use LitePlugin\HelloWorld as P;

return [
    'title' => 'Hello world', 'version' => '1.0.0', 'about' => 'One sentence for the System page.',
    'requires' => '1.0',                 // lowest Lite-LMS version
    'needs' => [],                       // keys of other plugins
    'routes' => [
        // methods, path, [class, static method], access, options
        ['GET', '/hello', [P\Pages::class, 'index'], 'user'],
        ['POST', '/hello/{id}', [P\Pages::class, 'save'], 'organiser'],          // {id} = digits
        ['GET', '/hello/{key:[0-9a-f]{40}}', [P\Pages::class, 'open'], 'public'],
        ['POST', '/hello/webhook', [P\Pages::class, 'hook'], 'none', ['csrf' => false]],
    ],
    'nav' => [['key' => 'hello', 'label' => 'hello-world.nav', 'path' => '/hello', 'icon' => 'page', 'role' => 'organiser', 'order' => 50, 'mobile' => false]],
    'tabs' => [['key' => 'hello', 'label' => 'hello-world.tab', 'path' => '/hello/tab', 'order' => 50]],   // tab on the Students page
    'hooks' => ['access.changed' => [P\Hooks::class, 'accessChanged'], 'slot:course.side' => [P\Hooks::class, 'side']],
    'jobs' => [['key' => 'hello.sync', 'every' => 900, 'run' => [P\Jobs::class, 'sync']], ['key' => 'hello.nightly', 'at' => '00:10', 'run' => [P\Jobs::class, 'nightly']]],
    'settings' => [['key' => 'late_minutes', 'label' => 'hello-world.late', 'type' => 'int', 'default' => 10, 'min' => 0, 'max' => 120]],
    'commands' => ['hello:sync' => ['about' => 'what it does', 'run' => [P\Jobs::class, 'cli']]],          // run(array $args): int
];
```

- **Access** must be written on every route: `none` (no session is read: webhooks), `public` (signed in or not),
  `user`, `organiser`, `admin`. A route without it does not register. Checks on one course are yours:
  `Access::course($id)` returns the course or stops with 404/403.
- **Settings types:** `text`, `textarea`, `int`, `bool`, `lines` (list), `secret` (never shown; set it in config.php).
  Read with `App::setting('hello-world.late_minutes')`: value saved by the admin, else config.php, else the default.
- Every POST is checked for a form token before your code runs. Put `@csrf` in each form. Only a webhook that checks a
  signature itself may use `'csrf' => false`.

## Hooks

| Name | Kind | Arguments | Use |
|---|---|---|---|
| `upcoming` | filter | list, user, course ids | Classes for the home and course page. Add `['at','until','live' => bool,'title','course_id','code','url' => '' or full path (join button),'manage_url' => '' or path, 'opens' => time when url will appear]` |
| `feed` | filter | list, user, course ids | "Latest" on home: `['icon','at','title','course_id','path']` |
| `nav.counts` | filter | array | Badges: `$c['students'] += 2`, tabs: `$c['tab.<key>']` |
| `attendance.table` | filter | `['classes' => [], 'marks' => []]`, course id | Attendance for exports: classes = list of `['id','at','title']`, marks = `[user id][class id] => 'present', 'late', 'partial', 'absent' or 'none' (was not in the course yet)` |
| `slot:zoom.fields` | slot | `courses` (id => code), `class` or null, `post` | "Who can join" in the class form: a field named `who`. Values other than `all` go to `zoom.audience` |
| `zoom.audience` | filter | null, value of `who`, course, request | Return `['audience' => 'mykey:12', 'audience_label' => 'Paid for Sat']` or `['error' => text]`. Nobody answers = the class is not saved |
| `zoom.invited` | filter | null, audience key | Ids of the students on that list. Call `LitePlugin\Zoom\Audience::refresh($key)` when it changes |
| `zoom.not_listed` | filter | text, class | What a student who is not on the list reads |
| `csp` | filter | array | Add sources: `$c['frame-src'][] = 'https://player.example.com'`. Never add to `script-src` |
| `user.created`, `user.updated`, `user.deleting` | event | user | |
| `access.changed` | event | user, course, new status, old status or null | `active` or `revoked` |
| `course.deleting` | event | course | |
| `moodle.import`, `moodle.wipe` | event | `MoodleImport` | Copy your own tables from Moodle |
| `slot:layout.top`, `slot:course.side`, `slot:student.panel`, `slot:account.panel`, `slot:login.bottom`, `slot:system.panel` | slot | data array | Return HTML from `View::render()`. `course.side`: one element with the classes `split-side split-first`; it comes first on phones |

`App::fire`, `App::filter` and `App::slot` catch and log errors, so a broken plugin loses its part of the page and nothing
more. Fire your own hooks as `<key>.<name>`.

## The toolbox

```php
$db = App::db();
$db->one($sql, [$a]);  $db->all(...);  $db->val(...);  $db->col(...);  $db->map(...);   // always "?" values, never joined text
$id = $db->insert('hello_notes', ['user_id' => 1, 'at' => time()]);  $db->update('hello_notes', $set, $where);
$db->tx(fn($db) => ...);                          // one short write transaction; never call another server inside it
$r->int('id'); $r->str('name', 100); $r->bool('x'); $r->list('ids'); $r->body(); $r->header('X'); $r->ip();   // never $_POST
return View::page('hello-world::index', ['rows' => $rows], ['title' => t('hello-world.title'), 'nav' => 'hello']);
return Response::redirect('/hello', t('form.saved'));    // own site; third argument: ok, warn or bad
return Response::away($url);                             // https address your code built, never user input
throw new HttpError(422, t('hello-world.bad_name'));
Auth::user(); Auth::isStaff(); Access::course($id); Access::activeStudents($courseId);
Jobs::push('hello.mail.' . $id, [P\Jobs::class, 'one'], [$id]);     // runs right after a response, retried on error
App::after(fn() => ...);                                            // small work after the page was sent
Throttle::hit("hello|$ip", 25, 3600);  Audit::add('hello.done', $user, $courseId, $note);  Html::input($text);  Http::json(...)
```

## Templates

`{{ $x }}` escapes. `{!! $x !!}` prints raw HTML and is only for text that went through `Html::clean()`/`Html::input()`.
`@if @elseif @else @endif @foreach @endforeach @php @endphp @include('partials/pager', [...]) @csrf @t('key', [...]) @icon('video')`.
Look at `views/` for the building blocks: `.items` lists, `.table.stackable`, `.form .field`, `.panel`, `.tabs`, `.tag`,
`.note`, `.btn`. The look is described in `.claude/skills/lite-ui/SKILL.md`. No inline `<script>`, `<style>`, `style=""` or
`onclick=""`: the browser blocks them.

JavaScript helpers that need no code: `data-copy="#id"`, `data-confirm="Question"` (+ `data-word`, `data-note`, `data-yes`),
`data-submit`, `data-switch`/`data-when`, `data-until` (countdown), `data-refresh="30"` on an element with an id.

## Rules that keep it fast and safe

1. A page may use 10 queries in total; a slot or filter should use one. Never query inside a loop: load all rows with `IN`.
2. GET never changes data (browsers load links early). If a GET link must count something, skip when
   `Courses::isPrefetch($r)` is true and put `rel="nofollow"` on the link.
3. History actions are named `<key>.<action>`; put their words in `lang/` as `log.<action>`.
4. No calls to other servers while a page is built, except on a route where the person asked for exactly that. Use a job.
   All outgoing calls go through `Lite\Http` (HTTPS, timeouts, no secrets in errors).
5. Jobs can run twice: make them safe to repeat.
6. Secrets only in `config.php`. Never in the database, log, page or Git. No names, phone numbers or tokens in `Log`.
7. All text through `t()`. Plain words, no exclamation marks.
