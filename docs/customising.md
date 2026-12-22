# Make it yours

Everything of one organisation lives in its **site folder**, outside this repo. The core finds it through the `LITE_SITE`
environment variable or a file `site.php` next to `core/` that returns the path. Updating Lite-LMS never touches it.

```
my-site/
  config.php        name, address, colours, languages, plugins and their settings (start from config/config.example.php)
  secrets.php       optional: API keys, read by config.php; never in Git
  brand/            logo.webp or .png/.svg, favicon.png, extra *.css or *.js
  htaccess.txt      optional: lines added to the web server rules, for example the PHP handler of your host
  lang/en.php       changed words only: return ['nav.home' => 'Start'];
  views/home.php    a changed copy of a core template; views/zoom/index.php changes the one of plugin "zoom"
  plugins/<key>/    your own plugins
```
After a change: `php bin/lite build`.

**In this order, take the first that is enough:** config, words, colours, CSS in `brand/`, a slot from a small plugin, and only
then a copied template. Copied templates do not get later fixes: compare them with the core after each update.

- **Colours:** `'theme' => ['mode' => 'auto', 'light' => ['accent' => '#8a2be2', 'accent-text' => '#7a1fd0'], 'dark' => [...]]`.
  Names are the variables at the top of `assets/css/10-base.css`. White text must be readable on `accent` (4.5:1).
- **Another language:** copy `lang/en.php` to `my-site/lang/ta.php`, translate, add `'ta' => 'தமிழ்'` to `langs`.
- **Student numbers:** `'student_id' => 'AB{yy}-{n:4}'` gives AB26-0001. The number never restarts and is never reused.
- **Phone numbers:** `'phone' => ['country' => '94', 'national' => '7\d{8}']`; other countries with `'international' => true`.

- **Footer:** `'footer' => ['owner' => ..., 'about' => ..., 'links' => ['Group' => ['Name' => address]], 'small' => ['Name' => address]]`.
  An address is a page of this site (`/account`) or a full link. Up to 4 groups look best. For more languages use a key as the
  text (`'footer.help'`) and put the words in `lang/*.php`. Pages without a menu show only the last line.

## With a coding agent
Keep the site folder in your own private Git repo with an `AGENTS.md` that says where the core is, for example:

> Core: ../Lite-LMS (public repo, read its AGENTS.md first). Our settings, brand and plugins are in this folder. Do not
> change the core for our needs: write a plugin in `plugins/`. Secrets are in `secrets.php`: never print or commit them.
