# PowerDNS Server Setup

PDNS Console manages a **PowerDNS Authoritative** server through its
MySQL/MariaDB (`gmysql`) backend and its HTTP API. If you already run
PowerDNS that way, you don't need this page — go straight to
[Installation](installation.md) and use the existing-PowerDNS path.
This page is for setting up PowerDNS itself on a fresh server.

## 1. Install the packages

### Debian / Ubuntu

```bash
sudo apt update
sudo apt install -y mariadb-server pdns-server pdns-backend-mysql pdns-tools
```

If your release doesn't ship a recent PowerDNS (`Unable to locate
package pdns-server`), add the official PowerDNS repository first:

```bash
sudo apt install -y curl gnupg lsb-release
curl -fsSL https://repo.powerdns.com/FD380FBB-pub.asc | sudo gpg --dearmor -o /usr/share/keyrings/powerdns.gpg
echo "deb [signed-by=/usr/share/keyrings/powerdns.gpg] http://repo.powerdns.com/$(lsb_release -cs) auth-48 main" | sudo tee /etc/apt/sources.list.d/powerdns-auth.list
sudo apt update
sudo apt install -y pdns-server pdns-backend-mysql pdns-tools
```

Adjust `auth-48` to the PowerDNS major series you want.

### RHEL / CentOS / Alma / Rocky

```bash
sudo dnf install -y epel-release
sudo rpm -Uvh https://repo.powerdns.com/repo-files/authoritative/powerdns-auth-48.repo
sudo dnf install -y MariaDB-server pdns pdns-backend-mysql pdns-tools
sudo systemctl enable --now mariadb
```

If you use MySQL instead of MariaDB, package names may differ (e.g.
`mysql-server`).

!!! note
    If the `pdns` service fails to start on Ubuntu, a common cause is
    the systemd-resolved stub listener already using port 53; disable
    the stub listener and restart the service.

## 2. Configure pdns.conf

Edit `/etc/powerdns/pdns.conf`:

```ini
# Backend
launch=gmysql
gmysql-host=127.0.0.1
gmysql-dbname=pdnsconsole
gmysql-user=pdnsconsole
gmysql-password=StrongPdnsPass!
gmysql-dnssec=yes

# API / Webserver (required for PDNS Console DNSSEC features)
api=yes
api-key=DevTestKey123
webserver=yes
webserver-address=127.0.0.1
webserver-port=8081
webserver-allow-from=127.0.0.1

# Server identity (must match the console's Server ID setting)
server-id=localhost
```

Notes:

- The database name, user and password must match the database you
  create in the [Installation](installation.md) guide — PowerDNS and
  the console share it.
- `gmysql-dnssec=yes` is required for DNSSEC support.
- Change `api-key` to a secure value of your own, and enter the same
  value in the console under **Admin → DNS Settings** after install.
- For [slave zones](slave-zones.md), the node that serves the
  console's database also needs secondary support enabled
  (`secondary=yes` in `pdns.conf`); without it, transfer requests are
  accepted but never executed.

Restart PowerDNS:

```bash
sudo systemctl enable --now pdns
sudo systemctl restart pdns
sudo systemctl status pdns --no-pager
```

## 3. Verify the API

```bash
curl -s -H 'X-API-Key: DevTestKey123' http://127.0.0.1:8081/api/v1/servers | jq .
```

You should get a JSON array with at least one server (its `id` is the
server-id, `localhost` above). Listing zones works the same way:

```bash
curl -s -H 'X-API-Key: DevTestKey123' http://127.0.0.1:8081/api/v1/servers/localhost/zones | jq .
```

## 4. Security considerations

- Firewall the PowerDNS API port (8081): only the console host should
  reach it. The configuration above binds it to localhost, which is
  the right default when the console runs on the same machine.
- If the console must reach a remote PowerDNS API, put TLS termination
  (a reverse proxy such as Nginx) in front of it — the API itself is
  plain HTTP.
- Rotate the API key periodically, updating both `pdns.conf` and the
  console's System Settings.
- Restrict the database user to the PowerDNS schema only.

With PowerDNS running and its API answering, continue to
[Installation](installation.md) to set up the console itself.
