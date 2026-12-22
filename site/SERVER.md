# EcoSync live server runbook (CR-001, SCRUM-97, SCRUM-104)

The live app on an Oracle Cloud Always Free VM. Everything below is free. Secrets never go in this
repository: they live in `/srv/ecosync/.env` on the VM and in the Mosquitto password file.

Status: **not deployed.** Since 22 December 2026 the live app runs on cPanel shared hosting instead (`docs/deploy-cpanel.md`). On 2026-12-19 Oracle had no free capacity in Mumbai and Mahadi chose to skip a
live server (CR-001 amendment). The kit is kept for anyone who hosts the app later; it is tested piece
by piece but has never run on a real VM. It also fits the free 1 GB VM.Standard.E2.1.Micro (swap file,
smaller MariaDB and PHP-FPM settings) and opens ports in Oracle's iptables rules itself.

| File | What |
|---|---|
| `deploy/setup-server.sh` | One-time setup: packages, database, `.env`, Caddy, Mosquitto, jobs, firewall. Safe to run again |
| `deploy/caddy/Caddyfile` | HTTPS (automatic Let's Encrypt), PHP-FPM, security headers (HSTS, CSP, nosniff) |
| `deploy/ecosync.cron` | Live tick every minute, weather and carbon every 5 minutes, demo reset 03:00, backup 03:30 |
| `deploy/systemd/ecosync-mqtt-bridge.service` | The MQTT bridge, restarted by systemd if it stops |
| `deploy/mosquitto/ecosync.conf`, `ecosync.acl` | Local listener for EcoSync; port 8883 with a login and an ACL per sensor |
| `deploy/backup.sh` | Nightly compressed database dump, kept 14 days |

## 1. Create the VM (Mahadi)

1. Open an Oracle Cloud account at oracle.com/cloud/free. It needs your phone and a credit or debit card for
   verification; Always Free is not charged. Choose the home region **Singapore** or **Mumbai** (Always Free
   resources exist only in the home region, and Ampere capacity varies; try the other if creation fails).
2. Compute → Instances → Create: image **Ubuntu 24.04**, shape **VM.Standard.A1.Flex** with 2 OCPU and 12 GB
   (inside the free 4 OCPU / 24 GB). Add your SSH public key. Keep the public IP.
3. Networking → the VM's subnet → Security List: add ingress rules for TCP **80**, **443** and **8883** from
   `0.0.0.0/0`. (22 is there already.)

## 2. Set it up (about 10 minutes)

```
ssh ubuntu@<vm-ip>
git clone https://github.com/mahadi2002/ecosync.git && cd ecosync
sudo bash deploy/setup-server.sh ecosync.mahadihasantanmay.com
sudo -u ecosync php /srv/ecosync/database/set_password.php superadmin@ecosync.local
```

The repository is private: clone it with a GitHub deploy key or a fine-grained read-only token, never your
password. The last line sets a new Super Admin password; the seeded one is public in the README.

Optional: put a free Electricity Maps key in `/srv/ecosync/.env` (`CARBON_API_KEY=`); without one the sample carbon value is used.

## 3. Test it on the VM's own address, before the DNS switch

Caddy can only get a certificate once the domain points at the VM, so test over SSH first:

```
curl -s http://127.0.0.1/api/auth/me.php -H 'Host: ecosync.mahadihasantanmay.com' --resolve ecosync.mahadihasantanmay.com:80:127.0.0.1
tail -3 /var/log/ecosync/live-tick.log          # a line every minute: "clock ... rule decisions"
systemctl status ecosync-mqtt-bridge             # active (running)
sudo -u ecosync php /srv/ecosync/bin/sensor-key.php create device "AC-301"
```

## 4. Switch the address (SCRUM-104, G4, Mahadi)

1. Cloudflare → the Pages project `ecosync-site` → Custom domains: remove `ecosync.mahadihasantanmay.com`
   (the site stays at `ecosync-site.pages.dev` as the fallback).
2. Cloudflare DNS: an **A** record `ecosync` → the VM's public IP. First **DNS only** (grey cloud), so Caddy
   gets its certificate; after the site loads over HTTPS, switch it to **Proxied** (orange cloud) and set
   SSL/TLS mode to **Full (strict)**.
3. For sensors outside the campus network: an **A** record `ecosync-mqtt` → the VM's IP, **DNS only** (Cloudflare's
   proxy does not carry MQTT). Get its certificate and enable port 8883:
   ```
   sudo apt-get install -y certbot && sudo certbot certonly --standalone -d ecosync-mqtt.mahadihasantanmay.com
   sudo mkdir -p /etc/mosquitto/certs && sudo cp -L /etc/letsencrypt/live/ecosync-mqtt.mahadihasantanmay.com/{fullchain,privkey}.pem /etc/mosquitto/certs/
   sudo chown mosquitto /etc/mosquitto/certs/*.pem
   sudo install -m 644 /srv/ecosync/deploy/mosquitto/ecosync.conf /etc/mosquitto/conf.d/ecosync.conf && sudo systemctl restart mosquitto
   ```
   (certbot's standalone check needs port 80 free: stop Caddy for that minute, `sudo systemctl stop caddy`, then start it again.)

## After setup: checks

- From your laptop: `node tests/rehearsal/dry-run.mjs https://ecosync.mahadihasantanmay.com/` on a fresh
  database is **not** for the live server (it adds accounts and zones). Instead: open the site, press
  **Continue with the demo account**, see the dashboard say **Live**, switch a light, open Alerts.
- A sensor: `curl -X POST https://ecosync.mahadihasantanmay.com/api/readings.php -H "Authorization: Bearer <key>" -H 'Content-Type: application/json' -d '{"device":"AC-301","watts":1480}'`
  → 200, and the dashboard tags AC-301 **Sensor** within a minute.
- `securityheaders.com` on the address: HSTS, CSP, nosniff present (SCRUM-103 records the full checklist).

## Deploy a new version

```
cd ~/ecosync && git pull --ff-only
sudo bash deploy/setup-server.sh ecosync.mahadihasantanmay.com   # copies the files, runs migrations, restarts the bridge
sudo systemctl reload php8.3-fpm
```

Before a migration, take a backup: `sudo /srv/ecosync/deploy/backup.sh`.

## Backups

`/var/backups/ecosync/ecosync-YYYY-MM-DD.sql.gz`, nightly, 14 days. Copy them off the VM weekly to Oracle
Object Storage (Always Free, 20 GB): create a bucket, install the OCI CLI, and add
`oci os object put --bucket-name ecosync-backups --file <file>` to `deploy/backup.sh` (needs the OCI config, which stays on the VM).

**Restore** (test it once before launch): `gunzip -c ecosync-DATE.sql.gz | sudo mysql ecosync_restore_test`,
then compare row counts with `ecosync`.

## Rollback

- **Site broken after the switch:** Cloudflare DNS → point `ecosync` back to the Pages project (re-add the
  custom domain there). Minutes, because the record is proxied. Data on the VM is untouched.
- **Bad release:** `cd ~/ecosync && git checkout <previous commit>`, run `deploy/setup-server.sh` again and reload PHP-FPM.
  Migrations only add, so the previous code still runs on the newer database.

## Logs

`/var/log/ecosync/`: `live-tick.log`, `external.log`, `demo-reset.log`, `backup.log`, `mqtt-bridge.log`;
Caddy: `journalctl -u caddy`; PHP errors: `journalctl -u php*-fpm`.
