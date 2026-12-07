# Installation

PDNS Console is a PHP application that manages the same MySQL/MariaDB
database PowerDNS authoritative uses with its `gmysql` backend. This
guide installs the console manually on Ubuntu/Debian. Two starting
points are covered:

- **Fresh install** — you are setting up PowerDNS and the console
  together, in one new database.
- **Existing PowerDNS** — you already run PowerDNS (with or without
  another admin tool) and want to add the console without touching your
  zones or records.

!!! note "Assumed install path"
    This guide installs into **`/var/www/pdnsconsole`**, with the web
    server's document root at its **`webroot/`** subfolder. Adjust the
    paths if your layout differs.

## Requirements

- PHP 8.0+ with the PDO MySQL extension (the examples use PHP 8.3)
- MySQL 8.0+ or MariaDB 10.x
- Nginx with SSL (Apache works too, but only Nginx configuration is
  documented here)
- OpenSSL (used for encryption and DNSSEC operations)
- PowerDNS Authoritative with the `gmysql` backend, its HTTP API
  enabled — see [PowerDNS Server Setup](powerdns-setup.md) if you
  don't already run PowerDNS
- Composer, to install the PHP dependencies

Install the stack on Ubuntu/Debian:

```bash
sudo apt update
sudo apt install -y software-properties-common
sudo add-apt-repository ppa:ondrej/php
sudo apt update
sudo apt install -y php8.3 php8.3-fpm php8.3-mysql php8.3-xml \
  php8.3-mbstring php8.3-curl php8.3-zip php8.3-gd php8.3-bcmath \
  php8.3-intl php8.3-cli
sudo apt install -y mariadb-server nginx
sudo systemctl enable --now mariadb nginx
```

## 1. Create the database and user

For a fresh install, create one database that PowerDNS and the console
will share:

```bash
sudo mysql -e "CREATE DATABASE pdnsconsole CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
sudo mysql -e "CREATE USER 'pdnsconsole'@'localhost' IDENTIFIED BY 'StrongPdnsPass!';"
sudo mysql -e "GRANT ALL ON pdnsconsole.* TO 'pdnsconsole'@'localhost'; FLUSH PRIVILEGES;"
```

Replace `StrongPdnsPass!` with a real password. On an existing
PowerDNS install, skip this step — the console will use your existing
PowerDNS database and its credentials.

!!! note "Shared database, by design"
    Authoritative servers should all share the same PowerDNS database
    (native replication). Slave zones whose master is an external
    server are supported and managed read-only — see
    [Slave Zones](slave-zones.md).

## 2. Get the code

```bash
# Create a system user to own the install
sudo useradd -r -s /bin/false pdnsconsole
sudo usermod -aG www-data pdnsconsole

sudo mkdir -p /var/www/pdnsconsole
sudo chown pdnsconsole:www-data /var/www/pdnsconsole
sudo -u pdnsconsole git clone https://github.com/andersonit/pdnsconsole /var/www/pdnsconsole
sudo chown -R pdnsconsole:www-data /var/www/pdnsconsole
sudo chmod -R 775 /var/www/pdnsconsole
sudo chmod g+s /var/www/pdnsconsole

# Install the PHP dependencies
cd /var/www/pdnsconsole
sudo -u pdnsconsole composer install
```

## 3. Configure the database connection

```bash
cp config/config.sample.php config/config.php
nano config/config.php
```

Set `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` (and `DB_PORT` if not
3306) to your database. On an existing PowerDNS install these are the
credentials of your PowerDNS database.

## 4. Import the schema — pick the right file

The `db/` folder ships three SQL files. Choosing the wrong one is the
most common install mistake, so read this carefully:

| File | Use it when |
|---|---|
| `db/complete-schema.sql` | **Fresh install.** Creates the PowerDNS core tables *and* the PDNS Console tables in an empty database. |
| `db/migrate_from_powerdns.sql` | **Existing PowerDNS database.** Adds only the console's tables, preserving your zones and records. |
| `db/pdns-schema.sql` | The original PowerDNS MySQL backend schema on its own. Not sufficient for the console by itself — the console needs its extension tables too. |

!!! warning "Back up first"
    Whichever file you import, take a backup of the database first
    (`mysqldump`). The migration file is additive and safe to re-run,
    but there is no substitute for a backup of production DNS data.

Fresh install:

```bash
mysql -u pdnsconsole -p pdnsconsole < db/complete-schema.sql
```

Existing PowerDNS:

```bash
mysqldump -u root -p yourpowerdnsdb > ~/powerdns-backup.sql
mysql -u dbuser -p yourpowerdnsdb < db/migrate_from_powerdns.sql
```

Nothing changes on your nameservers themselves: the console only adds
tables to the database PowerDNS already reads.

## 5. Configure the application

```bash
cp config/app.sample.php config/app.php
nano config/app.php
```

Three settings matter at this stage:

- `PDNS_ENV` — leave as `production` (set `development` only when
  debugging; it turns error display on).
- `ENCRYPTION_KEY` — replace with your own random 32-character key.
  The console encrypts stored secrets (such as MFA secrets and the
  PowerDNS API key) with it; changing it later makes previously
  encrypted values unreadable, so set it once and keep it safe.
- `APP_URL` — the public URL of your console, e.g.
  `https://dns.example.com`.

Everything else — DNS defaults, branding, email, security options — is
managed later from the admin pages and stored in the database. See
[Administration](administration.md).

## 6. Create the first super admin

```bash
php cli/create_admin.php
```

The script prompts for a username, email and password (the password
is not echoed). This account is a **super admin** — it can see every
tenant and every admin page. You create all further accounts from
inside the console; there is no public sign-up.

## 7. Configure the web server

The document root is the `webroot/` folder. A sample Nginx
configuration ships in the repo:

```bash
sudo cp config/nginx-pdnsconsole.conf /etc/nginx/conf.d/pdnsconsole.conf
# Edit: set root and server_name for your install
sudo nginx -t && sudo systemctl reload nginx
```

Make sure the PHP-FPM socket in the sample matches your system (e.g.
`/var/run/php/php8.3-fpm.sock`), or switch it to `127.0.0.1:9000` if
your FPM listens on TCP. A second sample,
`config/nginx-pdnsconsole-certbot.conf`, supports the Let's Encrypt
flow described in the repository README if you use Certbot for
certificates.

The branding features let admins upload a logo and favicon, so the web
server needs a writable uploads directory:

```bash
sudo mkdir -p /var/www/pdnsconsole/webroot/assets/img/uploads
sudo chown -R www-data:www-data /var/www/pdnsconsole/webroot/assets/img/uploads
sudo find /var/www/pdnsconsole/webroot/assets/img/uploads -type d -exec chmod 750 {} \;
sudo find /var/www/pdnsconsole/webroot/assets/img/uploads -type f -exec chmod 640 {} \;
sudo chmod g+s /var/www/pdnsconsole/webroot/assets/img/uploads
```

## 8. Point the console at the PowerDNS API

DNSSEC management talks to the PowerDNS HTTP API. Log in as the super
admin, open **Admin → System Settings**, and fill in the PowerDNS API
settings:

- **API host / port** — where your PowerDNS API listens (default port
  8081)
- **Server ID** — the PowerDNS `server-id` (usually `localhost`)
- **API key** — the `api-key` from `pdns.conf` (stored encrypted)

The matching `pdns.conf` settings are covered in
[PowerDNS Server Setup](powerdns-setup.md). Also open **Admin → DNS
Settings** and set your real **nameservers** and **SOA contact**:
a fresh install seeds placeholder nameservers (`dns1.example.com` /
`dns2.example.com`), and new zones are created with whatever is
configured there.

## 9. Schedule the cron jobs

Two background scripts ship in `cron/`:

- `cron/dnssec_rollover.php` — drives the DNSSEC timed-rollover
  lifecycle (see [DNSSEC](dnssec.md))
- `cron/session_cleanup.php` — removes expired database sessions

```bash
crontab -e
```

```cron
*/15 * * * * /usr/bin/php /var/www/pdnsconsole/cron/dnssec_rollover.php > /dev/null 2>&1
0 * * * * /usr/bin/php /var/www/pdnsconsole/cron/session_cleanup.php > /dev/null 2>&1
```

## 10. Log in

Browse to your console's URL and log in with the super admin from
step 6. Continue with [Getting Started](getting-started.md) to create
your first tenant and zone.

## Schema updates are automatic

PDNS Console versions its database schema. Updates ship as numbered
files in `db/migrations/` and are **applied automatically when the
application starts** after an upgrade — serialized with a MySQL lock
and recorded in a `schema_migrations` table, so concurrent web workers
can't race them. Fresh installs converge to the same schema through
`db/complete-schema.sql`. You never import migration files by hand;
see [Upgrading](upgrading.md).

## Optional: sample data

To explore the console with disposable content, load the sample
tenants, domains, users and records:

```bash
bash scripts/create_sample_data.sh
```

The script uses the database credentials from your `config/config.php`.
Review and edit it first if you want to customize the sample data.
