# Install on shared hosting

You need PHP 8.2 or newer (8.4 advised) with pdo_sqlite (SQLite 3.27+), mbstring, dom, curl, openssl, fileinfo and zip, Apache
or LiteSpeed with `.htaccess`, a **local** disk (WAL does not work on network drives), and SSH or a terminal in the panel.

```
~/lite-lms/app      this repo
~/lite-lms/site     your site folder (config.php, brand/ ...)   chmod 700
~/lite-lms/data     database, files, backups                    outside the web root
web root            a link to ~/lite-lms/app/public
```

```bash
cd ~/lite-lms
git clone https://github.com/tharushaudana/Lite-LMS.git app
mkdir -p site && cp app/config/config.example.php site/config.php     # edit: name, url, data, phone, plugins
printf '<?php return "%s";' "$HOME/lite-lms/site" > app/site.php
php app/bin/lite install                                              # prints "ln -s" lines if PHP may not make links
php app/bin/lite user:add admin "Your Name" admin                     # prints a temporary password
ln -s ~/lite-lms/app/public ~/public_html/learn.example.com           # or set it as the document root
php app/bin/lite doctor
```
Cron, every 5 minutes or as often as the host allows: `php ~/lite-lms/app/bin/lite cron`.

**Update:** `cd app && git pull && php bin/lite migrate && php bin/lite build && php bin/lite doctor`. `migrate` makes a backup first.
**Backup:** a checked copy of the database is made every night in `data/backup` (14 days). Copy that folder, `data/media`,
`data/banner`, `data/app.key` and your site folder to another place. **Restore:** unzip a copy to `data/lite.sqlite` (delete
`lite.sqlite-wal` and `-shm`), then `php bin/lite doctor`.

**Cloudflare:** turn Rocket Loader and Email Obfuscation off for this host. No page rule may "cache everything".
**nginx:** not covered by the `.htaccess`. Send everything except `/_build/` to `index.php`; PHP then also sends the files.
