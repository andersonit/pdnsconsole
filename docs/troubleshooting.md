# Troubleshooting & FAQ

## Locked out

**Lost your password?** Use *Forgot password* on the login page — if
SMTP is configured (Admin → Email Settings). If email isn't available
or you're the only admin, reset from the server shell:

```bash
php cli/reset_admin_password.php   # reset an admin password
php cli/reset_mfa.php              # clear a user's two-factor auth
```

Both scripts live in `cli/` and operate directly on the console
database. A super admin can also reset passwords and MFA for other
users from **Admin → Users**.

## Installation problems

### The Add Zone page shows nameservers that aren't mine

Your install is still using the seeded defaults. Fresh installs start
with placeholder nameservers (`dns1.example.com` / `dns2.example.com`)
in **Admin → DNS Settings**; set your real nameservers and SOA contact
there. The Add Zone page always reflects the live settings.

### Which schema file should I have imported?

- Empty database, fresh PowerDNS + console: `db/complete-schema.sql`.
- An existing PowerDNS database: `db/migrate_from_powerdns.sql`
  (additive; preserves zones and records, safe to re-run).
- `db/pdns-schema.sql` alone is only the PowerDNS core tables — the
  console also needs its own tables. If you imported only that, run
  `db/migrate_from_powerdns.sql` to add them.

### DNSSEC buttons fail or keys won't generate

The console manages DNSSEC through the PowerDNS HTTP API. Check, in
order:

1. `pdns.conf` has `api=yes`, `webserver=yes`, and
   `gmysql-dnssec=yes`.
2. **Admin → System Settings → PowerDNS API** matches `pdns.conf` (host,
   port 8081 by default, server ID, API key).
3. The API answers directly:
   `curl -H 'X-API-Key: <key>' http://127.0.0.1:8081/api/v1/servers`

## Slave zones

### A slave zone stays empty / never transfers

Almost always one of:

- The PowerDNS node serving the console's database doesn't have
  secondary support enabled (`secondary=yes` in `pdns.conf`). Without
  it, transfer requests are accepted but never executed.
- The master doesn't allow AXFR from your server's address.
- The master is unreachable from the PowerDNS server (firewall/NAT).

Use **Request Transfer Now** on the zone's records page to retry on
demand, and check the banner's *last transfer check* time to see
whether attempts are happening. More in [Slave Zones](slave-zones.md).

## DNSSEC

| Symptom | Likely cause | Action |
|---|---|---|
| Timed rollover never completes | The rollover cron isn't running | Confirm the `cron/dnssec_rollover.php` crontab entry; run it by hand and watch the output |
| DS validation fails after a rollover | Parent still publishes the old DS, or propagation hasn't finished | Compare the panel's DS panel against `dig +dnssec <zone> DS`; re-publish and wait a full parent TTL |
| A key was deleted sooner than expected | Deletion grace period too short | Raise `DELETION_GRACE_DAYS` in the cron environment |
| Registrar verification says a DS doesn't match | The parent publishes a DS for a key you no longer have (or vice versa) | Publish the current DS records from the DS panel, remove stale ones at the registrar |

## Licensing

### "Domain limit reached"

Your installation is on the free tier (5 domains, native + slave
combined) or the tenant hit its own zone limit. Existing zones keep
working. See [Licensing](licensing.md) for
activation, and check status with `php cli/license_status.php`.

### My license key won't verify

Keys are signed for one installation. Confirm you pasted the complete
key, and that the **Installation Code** on Admin → License is the one
the key was issued for — a reinstall on a new database generates a new
installation code.

## Dynamic DNS clients get `abuse`

The token exceeded 3 requests in 3 minutes and is throttled for 10
minutes. Point the client at a sane update interval (ddclient's
defaults are fine) and wait out the throttle shown on the zone's
Dynamic DNS page. Details in [Dynamic DNS](dynamic-dns.md).

## Sessions expire too quickly (or users share a server)

Sessions live in the database; if they vanish early, check that
`cron/session_cleanup.php` runs on schedule and that **Admin → System
Settings → Session Timeout** is what you expect. Database sessions are
also what make multi-web-server (HA) installs work — each node must
point at the same database.

## Where to look next

- **Audit Log** (Admin → Audit Log) — who changed what, including API
  and cron actions.
- **PHP/web server error logs** — with `PDNS_ENV=production` the
  console displays no errors in the browser by design; set
  `development` temporarily on a test install to see them.
- **GitHub Issues** — for bugs and questions:
  <https://github.com/andersonit/pdnsconsole/issues>. Commercial
  license holders can also use the support channel on
  [pdnsconsole.com](https://pdnsconsole.com).
