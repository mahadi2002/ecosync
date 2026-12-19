#!/usr/bin/env bash
# One-time setup of the EcoSync live server (CR-001, SCRUM-97) on an Oracle Always Free
# Ampere A1 VM running Ubuntu 24.04 LTS. Run as root, from a checkout of this repository:
#   sudo bash deploy/setup-server.sh ecosync.mahadihasantanmay.com
# Safe to run again: it is also the deploy step (git pull in the checkout, then run it again). It never prints or stores a secret in the repository: passwords it makes
# go only into /srv/ecosync/.env (mode 640, ecosync:www-data).
# NOT YET RUN ON THE VM: written and syntax-checked before the Oracle account exists.
set -euo pipefail

DOMAIN="${1:?usage: setup-server.sh <domain>}"
APP=/srv/ecosync
SRC="$(cd "$(dirname "$0")/.." && pwd)"

echo "== memory: a 2 GB swap file (the free 1 GB VM.Standard.E2.1.Micro needs it; harmless on bigger ones)"
if [ ! -f /swapfile ]; then
  fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
  echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi
echo 'vm.swappiness=10' > /etc/sysctl.d/99-ecosync.conf && sysctl -q -p /etc/sysctl.d/99-ecosync.conf
MEM_MB=$(awk '/MemTotal/ {print int($2/1024)}' /proc/meminfo)

echo "== packages"
apt-get update -q
echo iptables-persistent iptables-persistent/autosave_v4 boolean true | debconf-set-selections
echo iptables-persistent iptables-persistent/autosave_v6 boolean true | debconf-set-selections
DEBIAN_FRONTEND=noninteractive apt-get install -y -q \
  caddy php-fpm php-mysql php-curl php-mbstring mariadb-server mosquitto mosquitto-clients \
  unattended-upgrades rsync openssl iptables-persistent
dpkg-reconfigure -f noninteractive unattended-upgrades

PHPV=$(ls /etc/php | sort -V | tail -1)
if [ "$MEM_MB" -lt 2048 ]; then
  echo "== small server ($MEM_MB MB): lighter MariaDB and PHP settings"
  cat > /etc/mysql/mariadb.conf.d/99-ecosync-small.cnf <<CNF
[mysqld]
innodb_buffer_pool_size = 64M
innodb_log_buffer_size = 8M
performance_schema = OFF
max_connections = 30
key_buffer_size = 8M
tmp_table_size = 16M
max_heap_table_size = 16M
CNF
  sed -i -e 's/^pm = .*/pm = ondemand/' -e 's/^pm.max_children = .*/pm.max_children = 4/' \
    -e 's/^;*pm.process_idle_timeout = .*/pm.process_idle_timeout = 30s/' "/etc/php/$PHPV/fpm/pool.d/www.conf"
  systemctl restart mariadb "php$PHPV-fpm"
fi

echo "== app files in $APP (copied from this checkout; .env and logs are kept)"
id ecosync >/dev/null 2>&1 || useradd --system --home "$APP" --shell /usr/sbin/nologin ecosync
mkdir -p "$APP"
rsync -a --delete --exclude .git --exclude .env --exclude vendor --exclude build --exclude 'site/dist' "$SRC"/ "$APP"/
chown -R root:root "$APP" && chmod -R go-w "$APP"
if [ -f "$APP/.env" ]; then chown ecosync:www-data "$APP/.env" && chmod 640 "$APP/.env"; fi
mkdir -p /var/log/ecosync /var/backups/ecosync
chown ecosync:ecosync /var/log/ecosync /var/backups/ecosync

echo "== database"
if [ ! -f "$APP/.env" ]; then
  DB_PASS="$(openssl rand -hex 24)"
  mysql -e "CREATE DATABASE IF NOT EXISTS ecosync CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
            CREATE USER IF NOT EXISTS 'ecosync'@'localhost' IDENTIFIED BY '$DB_PASS';
            GRANT ALL ON ecosync.* TO 'ecosync'@'localhost';"
  mysql ecosync < "$APP/database/schema.sql"
  mysql ecosync < "$APP/database/seed.sql"
  ( umask 077
  cat > "$APP/.env" <<ENV
APP_ENV=production
APP_DEBUG=0
APP_MODE=live
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=ecosync
DB_USER=ecosync
DB_PASS=$DB_PASS
CARBON_API_KEY=
LAT=23.7978
LON=90.4497
MQTT_HOST=127.0.0.1
MQTT_PORT=1883
DEMO_EMAIL=demo@$DOMAIN
ENV
  )
  chown ecosync:www-data "$APP/.env"
  chmod 640 "$APP/.env"
  echo "Database created. NEXT: set the Super Admin password: php $APP/database/set_password.php superadmin@ecosync.local"
fi
echo "== migrations (each is safe to run again)"
for m in "$APP"/database/migrations/*.sql; do mysql ecosync < "$m" > /dev/null; done
sudo -u ecosync php "$APP/bin/create-demo-account.php" || true

echo "== Mosquitto (local listener, and logins plus ACL for outside sensors)"
touch /etc/mosquitto/ecosync.passwd
install -m 644 "$APP/deploy/mosquitto/ecosync.conf" /etc/mosquitto/conf.d/ecosync.conf
[ -f /etc/mosquitto/ecosync.acl ] || install -m 640 -o mosquitto "$APP/deploy/mosquitto/ecosync.acl" /etc/mosquitto/ecosync.acl
chown mosquitto /etc/mosquitto/ecosync.passwd && chmod 640 /etc/mosquitto/ecosync.passwd
# Port 8883 needs the certificate first (site/SERVER.md); until then Mosquitto serves 127.0.0.1 only.
if [ ! -f /etc/mosquitto/certs/fullchain.pem ]; then
  sed -i '/^listener 8883/,$ s/^/# /' /etc/mosquitto/conf.d/ecosync.conf
fi
systemctl restart mosquitto

echo "== Caddy (HTTPS and headers)"
sed "s/{\$DOMAIN}/$DOMAIN/" "$APP/deploy/caddy/Caddyfile" > /etc/caddy/Caddyfile
PHP_SOCK="$(ls /run/php/php*-fpm.sock | head -1)"
sed -i "s#{\$PHP_SOCK}#$PHP_SOCK#" /etc/caddy/Caddyfile
systemctl reload caddy || systemctl restart caddy

echo "== jobs"
install -m 644 "$APP/deploy/systemd/ecosync-mqtt-bridge.service" /etc/systemd/system/
systemctl daemon-reload
systemctl enable ecosync-mqtt-bridge && systemctl restart ecosync-mqtt-bridge
install -m 644 "$APP/deploy/ecosync.cron" /etc/cron.d/ecosync

echo "== firewall: web and MQTT over TLS (Oracle's Ubuntu images allow only SSH by default)"
# Oracle images keep their rules in iptables (netfilter-persistent): add ours before their final REJECT.
for port in 80 443 8883; do
  if ! iptables -C INPUT -p tcp --dport "$port" -m state --state NEW -j ACCEPT 2>/dev/null; then
    reject=$(iptables -L INPUT -n --line-numbers | awk '$2 == "REJECT" {print $1; exit}')
    if [ -n "$reject" ]; then
      iptables -I INPUT "$reject" -p tcp --dport "$port" -m state --state NEW -j ACCEPT
    else
      iptables -A INPUT -p tcp --dport "$port" -m state --state NEW -j ACCEPT
    fi
  fi
done
netfilter-persistent save

echo "Done. Checks: site/SERVER.md, section 'After setup'."
