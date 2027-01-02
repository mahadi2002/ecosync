# Put the real EcoSync app on cPanel hosting

The live site (ecosync.mahadihasantanmay.com) runs the real EcoSync app (PHP + MySQL) on cPanel shared hosting,
since 22 December 2026. This guide describes how to put the
**real app** (PHP + MySQL, real sign-up and log in, places, the set-up wizard, schedules, after-hours alerts,
solar and the reports) on ordinary cPanel shared hosting, for example DianaHost. Devices are **simulated**:
the scenario day plays as on the lab laptop. Real plugs over MQTT need a VPS (`site/SERVER.md`) and are not
part of this.

It takes about an hour. You need: the cPanel login, the Cloudflare login for the domain, and the upload zip
(`ecosync-app-<commit>.zip`, step 0).

## What shared hosting can and can't do here

| Works | Doesn't work |
|---|---|
| Sign up by email link, log in, approval by hand, users | Switching real plugs (needs an MQTT broker on a VPS) |
| Places, set-up wizard, appliances, schedules, after-hours alerts | The MQTT bridge (`bin/mqtt-bridge.php`) |
| Dashboard, rules, simulation: the owner of the UIU campus (the UIU account) plays the day, and it keeps playing with the `bin/sim-tick.php` cron job (step 7) | |
| Reports: savings, weekly, monthly, yearly, solar; Eco Board; QR check-in | |
| Sensor readings in over HTTPS with a key (`api/readings.php`, `api/solar-readings.php`) | |

One simulation runs for the UIU building, and only the owner of the UIU campus (the UIU account) can play, pause or
reset it; the Super Admin gets a 403. Every other place follows the real time ([CR-007](changes/CR-007-two-clocks.md)).

**How the simulated devices move.** Nothing runs in the background by itself on shared hosting. While the
UIU account has pressed **Play**, two things move the clock, and each counts the real time since the last tick
of either, so together they never count a second twice:

- **Page loads:** every open dashboard, for any logged-in user, calls `api/simulation/tick.php` once a second.
  One call counts at most 5 real seconds, so a tab that slept does not make the clock jump.
- **The cron job:** `bin/sim-tick.php`, every minute (step 7), counts up to 2 real minutes. With no dashboard
  open, the day still plays: at 60x a whole day takes 24 minutes, then stops at 23:59 ("Day over").

Each tick applies the scenario rows, runs the device schedules, comfort and the rules, and records the
readings, as on the lab laptop. Without the cron job the clock only moves while someone has a dashboard open.

## 0. The upload zip

If you were not given one, build it from the repo root with Git Bash (Windows) or a terminal. It needs only
git 2.40 or newer, no PHP or zip tool:

```bash
git pull
deploy/cpanel/build-zip.sh          # or: deploy/cpanel/build-zip.sh <branch or commit>
```

The zip's one folder is `ecosync-app/`. When cPanel makes the folder for a new subdomain it names it after the
subdomain, and the simplest thing is to use that folder: give its name as a second argument and the zip's folder
gets that name (everything below that says `ecosync-app/` then means that folder):

```bash
deploy/cpanel/build-zip.sh main ecosync.example.com     # builds build/ecosync.example.com-<commit>.zip
```

It prints the path, `build/ecosync-app-<commit>.zip` (`build/` is not committed). The zip is built from the
commit, not from files you changed and did not commit. It has one folder, `ecosync-app/`:

| In the zip | From |
|---|---|
| `public/`, `src/`, `database/`, `scenarios/`, `bin/`, `composer.json`, `README.md` | the commit, unchanged |
| `public/.htaccess` | `deploy/cpanel/.htaccess`: security headers, no folder listings, no dotfiles |
| `public/.user.ini` | `deploy/cpanel/.user.ini`: PHP error display off, errors logged |
| `.htaccess` | the repo's deny-all file, in case the document root is set to `ecosync-app/` by mistake |
| `env.production` | `deploy/cpanel/env.production`: the template for `.env` (step 5) |

Tests, the showcase site, docs and the VPS kit are left out.

## 1. PHP version

cPanel, **Select PHP Version** (or **MultiPHP Manager**): choose the newest version the plan offers from **8.3 to
8.6** (8.1 and 8.2 also work, see "A newer PHP" below) for the
domain. Make sure these extensions are ticked: `pdo_mysql`, `mbstring`, `curl`, `json`, `openssl`.

## 2. The address

Use a name one level under the domain, for example **ecosync-app.mahadihasantanmay.com**. Cloudflare's free
certificate does not cover two levels (app.ecosync.mahadihasantanmay.com).

1. cPanel sidebar: note the **Shared IP Address**.
2. Cloudflare, DNS for mahadihasantanmay.com: add an **A** record, name `ecosync-app`, the IP from step 1,
   **Proxy status: DNS only** (grey cloud) for now, so cPanel can get its own certificate.
3. cPanel, **Domains**, **Create A New Domain**: `ecosync-app.mahadihasantanmay.com`. Untick "Share document
   root" and set the document root to **`ecosync-app/public`**.

If the plan does not allow another domain, use a subdomain of the domain the account already has (cPanel,
**Domains** or **Subdomains**), with the same document root.

## 3. Upload the files

cPanel, **File Manager**, your home folder (not `public_html`): **Upload** the zip, then **Extract** it. You now
have `/home/<you>/ecosync-app/` with `public/`, `src/`, `database/` and the rest. Only `public/` is reachable from
the web; `.env` and the code stay outside it.

When the folder already existed, cPanel has put its own `.htaccess`, `.user.ini` and `php.ini` in it, with the
PHP handler (`# php -- BEGIN cPanel-generated handler`) and the error log path. Extracting replaces `.htaccess`
with ours, so open it and `public/.htaccess` and paste cPanel's two generated blocks at the end, and add
`error_log = "/home/<you>/<folder>/php-errors.log"` to `public/.user.ini`, so PHP errors are logged next to the
app and outside `public/`. Don't change the generated blocks any other way: cPanel says "do not edit" for them. Make sure the domain's document root is `<folder>/public` (step 2) before
you extract; cPanel does not move files when you change it.

## 4. The database

1. cPanel, **MySQL Database Wizard**: create a database (cPanel names it `<you>_ecosync`), a user with a long
   generated password, and give the user **ALL PRIVILEGES** on it. Keep the names and password for step 5.
2. **phpMyAdmin**: select the new database, **Import** `database/schema.sql`, then **Import**
   `database/seed.sql` (download both from File Manager, or from the repo). `schema.sql` already includes
   every migration; don't import the files in `database/migrations/`.

## 5. The settings (.env)

File Manager, in `ecosync-app/` (not in `public/`): copy `env.production` to **`.env`** (tick "Show hidden
files" in Settings to see it), then edit it and replace each `CHANGE_ME`:

```
APP_DEBUG=0
DB_HOST=localhost
DB_PORT=3306
DB_NAME=<you>_ecosync
DB_USER=<you>_ecosync
DB_PASS=<the database password>
APP_MODE=simulation
DEMO_EMAIL=
```

- **Where it lives keeps it private.** `.env` sits next to `public/`, outside the document root, so the web
  server never serves it. The app reads it from there (`src/bootstrap.php`). If the document root were ever set
  to `ecosync-app/` by mistake, the deny-all `ecosync-app/.htaccess` still refuses every request.
- **Permissions:** right-click `.env`, **Change Permissions**, and set **600** (owner read and write only).
- **Errors stay hidden:** keep `APP_DEBUG=0`. `public/.user.ini` and `src/bootstrap.php` both keep PHP error
  display off and keep function arguments (such as the database password) out of logged stack traces. Errors
  go to the `php-errors.log` set in step 3 (without that line, to `error_log` files next to the PHP file that
  failed) and to cPanel's **Errors** page.
- Account emails (CR-006) need no setting for this site: links start with `https://ecosync.mahadihasantanmay.com` and
  come from `noreply@` that host. For another address set `APP_URL` and `MAIL_FROM`. For the emails to reach Gmail and
  others, the domain needs the SPF and DKIM records that cPanel shows under **Email Deliverability**.
- Put `demo@ecosync.local` in `DEMO_EMAIL` if you want the "Continue with the demo account" button (step 7).
  `LAT`/`LON` are the UIU campus; they set dusk and dawn for schedules.

## 6. Change both seed passwords (before you share the link)

The seed makes two accounts, `superadmin@ecosync.local` and `uiu@ecosync.local` (the UIU building's owner, who runs the
clock, the rules and the sensor keys). Both start with the password in the README, so anyone who has read the repo
knows it. Do this once for **each** of the two, the second time with `uiu@ecosync.local`. Use the first way your plan
allows:

- **cPanel Terminal** (if the plan has it): run this and type the new password when it asks (8 to 72 characters):

  ```bash
  php ~/ecosync-app/database/set_password.php superadmin@ecosync.local
  ```

- **A one-time cron job** (no Terminal, no PHP on your laptop):
  1. File Manager, your home folder (not inside `ecosync-app/public`): create `newpass.txt` with the new password
     on one line.
  2. **Cron Jobs**, timing `* * * * *`, command (the PHP path as in step 7):

     ```
     php /home/<you>/ecosync-app/database/set_password.php superadmin@ecosync.local < /home/<you>/newpass.txt > /home/<you>/setpass.log 2>&1
     ```

  3. Wait two minutes. `setpass.log` should end with **Password changed.**
  4. Delete the cron job, then `newpass.txt` and `setpass.log`.
- **A laptop with PHP** (XAMPP): `php -r "echo password_hash(trim(fgets(STDIN)), PASSWORD_DEFAULT), PHP_EOL;"`,
  type the password, copy the line it prints (it starts `$2y$`), then in phpMyAdmin, **SQL** tab:

  ```sql
  UPDATE users SET password_hash = '<the line you copied>' WHERE email = 'superadmin@ecosync.local';
  ```

Log in with the new password before you share the link.

## 7. Cron jobs

cPanel, **Cron Jobs**. The PHP path is shown on that page or in **MultiPHP Manager**; often
`/usr/local/bin/php`, or `/opt/cpanel/ea-php82/root/usr/bin/php` for PHP 8.2.

| When | Command | Why |
|---|---|---|
| Once (see below) | `php /home/<you>/ecosync-app/bin/create-demo-account.php` | Creates the demo account, only if `DEMO_EMAIL` is set |
| `* * * * *` | `php /home/<you>/ecosync-app/bin/sim-tick.php > /dev/null 2>> /home/<you>/ecosync-app/sim-tick-errors.log` | Keeps UIU's simulated day and the real time of every other place moving with no dashboard open (see "How the simulated devices move"). Only errors are logged |
| `0 3 * * *` | `php /home/<you>/ecosync-app/bin/demo-reset.php` | Puts the demo floor back every night at 03:00 |
| `30 3 * * *` | `php /home/<you>/ecosync-app/bin/backup-database.php >> /home/<you>/ecosync-app/backup.log 2>&1` | Copies the database every night at 03:30 (see "Backups") |
| `*/5 * * * *` | `php /home/<you>/ecosync-app/bin/refresh-external.php` | Optional: live weather every 5 minutes |

For "once": add it with every-minute timing (`* * * * *`), wait two minutes, check the demo button signs in,
then delete that job. Don't add `bin/live-tick.php`: that is for live mode on a VPS.

If the plan does not allow cron every minute (some allow every 5 or 15 minutes), add `bin/sim-tick.php` at the
shortest interval offered (15 minutes at most: after a longer stop the other places have a gap in their readings).
One run counts at most 2 minutes of UIU's day, so with no dashboard open its clock then moves slower than its speed; open dashboards still move it at full speed.

## 8. HTTPS

1. cPanel, **SSL/TLS Status**: select the new domain, **Run AutoSSL**. Wait until it shows a valid certificate.
2. cPanel, **Domains**: turn **Force HTTPS Redirect** on for the domain. `public/.htaccess` also redirects `http://` to
   `https://`, so the site is safe if cPanel's switch takes a while to apply.
3. Optional: in Cloudflare turn the record's proxy on (orange cloud) and set SSL/TLS to **Full (strict)**.

## 9. Check it

1. Open `https://ecosync-app.mahadihasantanmay.com/`: the log in page opens.
2. Log in as the Super Admin with the new password. The Account panel opens; this account never sees a building.
3. In a private window, sign up a test account with a mailbox you can open. Open the link in the email and type the password: the set-up wizard opens.
4. Log in as the test account: the set-up wizard opens. Set up a home with two appliances; it shows on the dashboard.
5. As `uiu@ecosync.local` (its own new password), press **Play** on the dashboard: the clock moves and rules act.
6. Set the speed to 10x, note the clock, close every dashboard tab and wait 3 minutes. Open the dashboard again:
   the clock has moved about 30 simulated minutes (3 minutes x 10). If it has not moved, check the `sim-tick`
   cron job and `sim-tick-errors.log`.

## If something goes wrong

- **A blank page or "Something went wrong on the server":** set `APP_DEBUG=1` in `.env`, reload, read the
  message, then set it back to `0`. cPanel's **Errors** page and `php-errors.log` show more.
- **`Access denied for user ... (using password: YES)`:** the password in `.env` (`DB_PASS`) is not the MySQL
  user's password. In **MySQL Databases**, **Current Users**, **Change Password** on the user, then put the same
  value in `.env`. Error 1044 instead means the user is not added to the database (step 4).
- **"could not find driver" or a database error:** step 1 (`pdo_mysql`) or the names in `.env` (cPanel adds
  the `<you>_` prefix to both the database and the user).
- **The page loads but log in says the session expired:** make sure the site opens on `https://`, and the
  address is the same one you logged in on.
- **The old static site shows instead:** the DNS record still points to Cloudflare Pages, or it hasn't
  spread yet (a few minutes).
- **The clock only moves while a dashboard is open:** the `sim-tick` cron job is missing, uses the wrong PHP path,
  or fails; read `ecosync-app/sim-tick-errors.log`. Run the command once in Terminal to see its one-line summary.

## Updating later

1. **Make a full backup of the running site, and prove it, before anything new goes to the server**: no new code, no
   migration, no changed setting. How: "The full backup" below. If any part of it fails, do not deploy, not even a
   one-line fix. Keep the last upload zip too: it is the quick way back for the code.
2. If the new code has new files in `database/migrations/`, import just those in phpMyAdmin, in number order,
   **before** the new code: a page may need the new column at once.
3. Copy these three files on the server, because the zip replaces them: `.htaccess`, `public/.htaccess` and
   `public/.user.ini`. They hold cPanel's PHP handler and the `error_log` line from step 3.
4. Build a new zip from `main` (step 0), upload it and extract it over `ecosync-app/`. `.env` stays: the zip has only
   `env.production`.
5. Put the three files from step 3 back, then repeat the checks of step 9. If `deploy/cpanel/.htaccess` changed since the
   live version, make the same change in the copy of `public/.htaccess` first, or the old rules come back. `curl -I` on
   `/dashboard.html` must show `Cache-Control: no-cache`.
6. When the update brought `032_energy_hours.sql`, import that file once more **after** the new code is up. The clock
   keeps running during the update, and the hours it plays in between reach the reports only this way. It is safe to
   run again.
7. **Files that were deleted from the repo stay on the server**, because extracting a zip only adds and replaces. List them
   from the two commits:

   ```bash
   git diff --no-renames --diff-filter=D --name-only <old live commit> <new commit> -- public src database scenarios bin
   ```

   Remove exactly those files in File Manager, and only after the full backup is proven. Never empty the folder first:
   `.env`, `var/` and cPanel's own files are not in the zip.

### The full backup

One zip, named **`ecosync-live-<date>-<time>-<live commit>.zip`**, for example `ecosync-live-20261226-0137-f167e4f.zip`. It
must be enough to build the running site again on an empty server. A zip built from git (step 0) is not: it has no `.env`,
no `var/`, no data and none of the host's settings.

| In the zip | What |
|---|---|
| `app/` | The whole live app folder with its hidden files: `public/`, `src/`, `bin/`, `database/`, `scenarios/`, `.env`, `.htaccess`, `public/.htaccess`, `public/.user.ini`, `php.ini` if there is one, and `var/` with `app.key`. Leave out `var/sessions/` (people sign in again) and old logs |
| `database/` | A fresh export of the whole database, made by `bin/backup-database.php` right before, not last night's |
| `server/` | A text file with the cron jobs, the PHP version and its extensions, the document root, the database's name and user **without the password**, the MariaDB version and the DNS record |
| `RESTORE.md` | The steps to bring the site back from this zip, for somebody who has only this zip |
| `MANIFEST.txt` | Every file with its SHA-256, and the number of tables and rows of the database |

1. Run `php ~/ecosync-app/bin/backup-database.php` (Terminal, or a one-time cron job as in
   [section 6](#6-change-both-seed-passwords-before-you-share-the-link)). It must say
   `backup ok`, with the number of tables and rows.
2. Put the five parts together in a folder in your home folder, **never inside `public/` or `public_html`**, and turn it into
   the zip there. In File Manager, switch "Show hidden files" on first, or `.env` and `.htaccess` are missing.
3. Note the zip's SHA-256 (`sha256sum <file>`), download the zip to a folder outside the repo, and compare: on Windows
   `certutil -hashfile <file> SHA256`. Then delete the zip and the folder from the server.
4. **Prove it by restoring it on a laptop.** Unpack it outside the repo and compare the files with `MANIFEST.txt` at once, before
   you change any. Import the export into a **new, empty** database and compare the numbers of tables and rows, before the
   app runs (an open page moves the clock and adds rows). Then change the copy's `.env`: the local `DB_*` values, `APP_URL=http://127.0.0.1:8090` and `MAIL_LOG=mail.log`, so that no real
   person gets an email. Set up **no cron jobs**. Start it with `php -S 127.0.0.1:8090 -t public`, sign in and open the dashboard. Delete the copy and its database after.
5. Keep the last 3 full backups. They are on Mahadi's laptop in `F:\ecosync-backups`; its `README.txt` names the newest.

**The zip holds passwords and personal data** (`.env`, the key, names, emails, password hashes). It never goes into git, a
pull request, a chat or behind a public link.

**Why `var/app.key` matters.** The app makes this key itself, and nothing can make the same one again (`src/Services/AppKey.php`).
Without the file a new key is made without a word, and then:

- the authenticator codes of the managers who turned on the sign-in code no longer work, because their keys in the database
  cannot be read; only their recovery codes still do (`SignInCodeService`);
- every caretaker's phone has to enter the caretaker code again (`CaretakerPass`);
- sign-in forgets the sign-ups of the last week that used an address with an account, and answers "Invalid email or password" there
  instead of "not confirmed yet" (`SignupEcho`);
- every savings certificate that was already printed or shared says "Not genuine" (`CertificateService`).

**Going back:** extract the previous zip the same way and put the three files back. A migration that only adds a table
or a column can stay. If the clock was Reset on the old code after 032, import 032 again and press **Reset** once after
you return to the new code, or that day's old hours stay in the reports. Restore the database export of the full backup only if data was damaged, because that loses everything written since.

## Backups

The cron job `bin/backup-database.php` (step 7) copies the whole database every night into
`/home/<you>/ecosync-backups/ecosync-<date>_<time>.sql.gz`, outside the web folder and readable by your account only.
PHP writes the copy itself, so it works on a plan without `mysqldump` or `exec()`, and the password never stands in a
command. The script reads the file back and compares it with what it wrote before it gives the file its name, then
deletes its own copies older than 14 days. It touches no other file in that folder. Each run adds one line to
`backup.log`: `backup ok` with the number of tables and rows, or `BACKUP FAILED` with the reason. For another folder set
`BACKUP_DIR=/home/<you>/<folder>` in `.env`; a folder inside `public/` or `public_html` is refused.

After adding the job, check the next morning that `backup.log` says `backup ok` and that the file is there.

**The copies are on the same server as the database.** If the account or the server is lost, they are lost too. Download
the newest one from File Manager now and then, and always before the show and before an account is deleted. The file holds
names, email addresses and password hashes: keep it private.

**Restore:**

1. Restore into a **new, empty** database first (MySQL Databases, for example `<you>_restore`), so nothing is lost if you
   picked the wrong file.
2. phpMyAdmin, select that database, **Import**, choose the `.sql.gz` file as it is. If it is larger than the limit
   phpMyAdmin shows, use cPanel's Terminal instead; it asks for the password:

   ```bash
   gunzip -c ~/ecosync-backups/ecosync-<date>_<time>.sql.gz | mysql -u <you>_ecosync -p <you>_restore
   ```
3. The last line of the file says how many tables and rows it holds (`-- complete: ...`). Compare the number of tables
   with what phpMyAdmin shows.
4. Pause the `sim-tick` cron job, give the database user **ALL PRIVILEGES** on the restored database, and put its name
   in `DB_NAME` in `.env`. Log in and look at the dashboard, then switch the cron job on again. The way back is the old
   name in `DB_NAME`.
5. If the copy is older than the newest file in `database/migrations/`, import the missing migrations in number order.

## A newer PHP and MariaDB

PHP 8.1 gets no security fixes any more and 8.2 only until 31 December 2026
([php.net](https://www.php.net/supported-versions.php), read on 25 December 2026). 8.3 has them until the end of 2027,
8.4 until 2028, 8.5 until 2029 and 8.6 until 2030. The code runs on 8.1 to 8.6. To change it, not on the day of a show:

1. Back up (above) and write down the PHP version that is set now.
2. cPanel, **MultiPHP Manager** (or **Select PHP Version**): choose the new version for this domain only, and tick the
   extensions of step 1 again: each version has its own list.
3. **Cron Jobs**: if the commands name a version (`/opt/cpanel/ea-php82/...`), change it there too.
4. cPanel may have rewritten its PHP handler block in `public/.htaccess` and the root `.htaccess`: leave it as cPanel
   made it. Check that `error_log` is still in `public/.user.ini`.
5. Repeat the checks of step 9 and look at `php-errors.log` and `sim-tick-errors.log` after ten minutes.

**The way back:** choose the old version in the same place and put the old path back in the cron jobs. No data changes.

**MariaDB** is updated by the host, not by you. 10.6 gets no community fixes since 6 July 2026
([mariadb.org](https://mariadb.org/about/)). Ask the host: which MariaDB version runs now (phpMyAdmin's first page shows
it), whether they get security fixes for it from another supplier, when they move to 10.11 or 11.4, and
whether you hear about it before. The automatic tests run on 10.11. Before the date they name, download a backup.

## Emails about problems

The two cron jobs `sim-tick` (every ten minutes) and `backup-database` (every night) also look at the server and email
the managers who confirmed their address and left emails on under **My account**. Each problem is mailed at most once a
day while it lasts:

- the app cannot reach its database (the mail goes to the managers known from the last good look);
- the clock job has not worked for more than 15 minutes;
- there is no backup, the newest is older than 26 hours, or tonight's failed;
- less than 500 MB is free on the disk;
- new entries in `php-errors.log` or `sim-tick-errors.log`. The mail gives only their number, never their text.

Add the backup job first, or the first mail is about the missing backup. **What this cannot see:** a server that is
completely down, a cron service that has stopped, or a mail program that does not send, because then nothing here runs
or arrives. On shared hosting PHP often sees the whole server's disk, not your own quota, so look at **Disk Usage** in
cPanel now and then. To hear about a server that is down you need something outside it, for example a person who opens the
site every morning.

What it has seen and mailed is kept in `var/server-check.json`, next to `public/` and readable by your account only.
