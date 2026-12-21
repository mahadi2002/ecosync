# Put the real EcoSync app on cPanel hosting

The live site (ecosync.mahadihasantanmay.com) is a static showcase with a browser demo. This guide puts the
**real app** (PHP + MySQL, real sign-up and log in, places, the set-up wizard, schedules, after-hours alerts,
solar and the reports) on ordinary cPanel shared hosting, for example DianaHost. Devices are **simulated**:
the scenario day plays as on the lab laptop. Real plugs over MQTT need a VPS (`site/SERVER.md`) and are not
part of this.

It takes about an hour. You need: the cPanel login, the Cloudflare login for the domain, and the upload zip
(`ecosync-app-<commit>.zip`), or build it yourself from `main` (step 0).

## What shared hosting can and can't do here

| Works | Doesn't work |
|---|---|
| Sign up, log in, Super Admin approval, users | Switching real plugs (needs an MQTT broker on a VPS) |
| Places, set-up wizard, appliances, schedules, after-hours alerts | The MQTT bridge (`bin/mqtt-bridge.php`) |
| Dashboard, rules, simulation (the Super Admin plays the day) | |
| Reports: savings, weekly, monthly, yearly, solar; Eco Board; QR check-in | |
| Sensor readings in over HTTPS with a key (`api/readings.php`, `api/solar-readings.php`) | |

One simulation runs for everyone, and only the Super Admin can play, pause or reset it.

## 0. The upload zip

If you were not given one, build it on your laptop from the repo root:

```bash
git pull
mkdir -p /tmp/ecosync-app && rm -rf /tmp/ecosync-app/*
cp -r public src database scenarios bin composer.json README.md /tmp/ecosync-app/
cp .env.example /tmp/ecosync-app/env.example
cp deploy/cpanel/.htaccess /tmp/ecosync-app/public/.htaccess
(cd /tmp && zip -qr ecosync-app.zip ecosync-app)
```

The zip has one folder, `ecosync-app/`. Tests, the showcase site, docs and the VPS kit are left out.

## 1. PHP version

cPanel, **Select PHP Version** (or **MultiPHP Manager**): choose **PHP 8.1 or newer** (8.2 is fine) for the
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

## 4. The database

1. cPanel, **MySQL Database Wizard**: create a database (cPanel names it `<you>_ecosync`), a user with a long
   generated password, and give the user **ALL PRIVILEGES** on it. Keep the names and password for step 5.
2. **phpMyAdmin**: select the new database, **Import** `database/schema.sql`, then **Import**
   `database/seed.sql` (download both from File Manager, or from the repo). `schema.sql` already includes
   every migration up to 018; don't import the files in `database/migrations/`.

## 5. The settings (.env)

File Manager, in `ecosync-app/`: copy `env.example` to **`.env`** (tick "Show hidden files" in Settings to see
it), then edit:

```
APP_ENV=production
APP_DEBUG=0
DB_HOST=localhost
DB_PORT=3306
DB_NAME=<you>_ecosync
DB_USER=<you>_ecosync
DB_PASS=<the database password>
APP_MODE=simulation
DEMO_EMAIL=demo@ecosync.local
```

Leave `DEMO_EMAIL` empty if you don't want the "Continue with the demo account" button. Leave the MQTT lines
as they are. `LAT`/`LON` are the UIU campus; they set dusk and dawn for schedules.

## 6. Change the Super Admin password (before you share the link)

The seed's Super Admin password is the one in the README, so anyone who has read the repo knows it. On your
laptop (it has PHP from XAMPP), run this and type the new password when it waits (it is not saved in the shell
history):

```bash
php -r "echo password_hash(trim(fgets(STDIN)), PASSWORD_DEFAULT), PHP_EOL;"
```

Copy the line it prints (it starts `$2y$`). In phpMyAdmin, **SQL** tab, on the EcoSync database:

```sql
UPDATE users SET password_hash = '<the line you copied>' WHERE email = 'superadmin@ecosync.local';
```

## 7. Cron jobs

cPanel, **Cron Jobs**. The PHP path is shown on that page or in **MultiPHP Manager**; often
`/usr/local/bin/php`, or `/opt/cpanel/ea-php82/root/usr/bin/php` for PHP 8.2.

| When | Command | Why |
|---|---|---|
| Once (see below) | `php /home/<you>/ecosync-app/bin/create-demo-account.php` | Creates the demo account, only if `DEMO_EMAIL` is set |
| `0 3 * * *` | `php /home/<you>/ecosync-app/bin/demo-reset.php` | Puts the demo floor back every night at 03:00 |
| `*/5 * * * *` | `php /home/<you>/ecosync-app/bin/refresh-external.php` | Optional: live weather every 5 minutes |

For "once": add it with every-minute timing (`* * * * *`), wait two minutes, check the demo button signs in,
then delete that job. Don't add `bin/live-tick.php`: that is for live mode on a VPS.

## 8. HTTPS

1. cPanel, **SSL/TLS Status**: select the new domain, **Run AutoSSL**. Wait until it shows a valid certificate.
2. cPanel, **Domains**: turn **Force HTTPS Redirect** on for the domain.
3. Optional: in Cloudflare turn the record's proxy on (orange cloud) and set SSL/TLS to **Full (strict)**.

## 9. Check it

1. Open `https://ecosync-app.mahadihasantanmay.com/`: the log in page opens.
2. Log in as the Super Admin with the new password. The dashboard shows the UIU campus.
3. In a private window, sign up a test account. As the Super Admin, open **Users** and approve it.
4. Log in as the test account: the set-up wizard opens. Set up a home with two appliances; it shows on the dashboard.
5. As the Super Admin, press **Play** on the dashboard: the clock moves and rules act.

## If something goes wrong

- **A blank page or "Something went wrong on the server":** set `APP_DEBUG=1` in `.env`, reload, read the
  message, then set it back to `0`. cPanel's **Errors** page and the `error_log` file in `public/` show more.
- **"could not find driver" or a database error:** step 1 (`pdo_mysql`) or the names in `.env` (cPanel adds
  the `<you>_` prefix to both the database and the user).
- **The page loads but log in says the session expired:** make sure the site opens on `https://`, and the
  address is the same one you logged in on.
- **The old static site shows instead:** the DNS record still points to Cloudflare Pages, or it hasn't
  spread yet (a few minutes).

## Updating later

Build a new zip from `main` (step 0) and upload it over `ecosync-app/`, keeping `.env`. If the new code has a
new file in `database/migrations/`, import just that file in phpMyAdmin, in number order.
