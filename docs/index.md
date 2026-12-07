# PDNS Console Documentation

**PDNS Console** is a web console for PowerDNS authoritative servers —
multi-tenant, white-label zone and record management with deep DNSSEC
automation. It is built for ISPs, hosting providers and MSPs who run
PowerDNS for other people, and for anyone who wants a serious web UI
over their own authoritative DNS.

The console and PowerDNS share one MySQL/MariaDB database: PowerDNS
serves the zones, the console manages them. Everything runs on your own
server as a single PHP application — no external services, no phone
home, and the license works fully offline.

Highlights:

- **True multi-tenancy** — tenant organizations with per-tenant domain
  limits and isolation, under your brand: white-label site name, logo
  and footer, so your customers see your console, not ours.
- **DNSSEC done properly** — per-zone enable/disable, key generation
  (CSK/KSK/ZSK), rollover your way (add, immediate, or timed with an
  automated cron lifecycle), a DS assistance panel, and registrar DS
  verification: the console checks that the DS records published at
  your registrar actually match your keys.
- **Slave zones** — domains hosted on someone else's primary, managed
  read-only, with on-demand "Request Transfer Now."
- **A full REST API** — zones, records, DNSSEC, users and tenants,
  authenticated with scoped per-user API keys, plus a
  ddclient-compatible Dynamic DNS API with per-domain tokens.
- **Account security** — super admin / tenant admin roles, TOTP
  two-factor authentication, audit logging, login CAPTCHA, and
  maintenance mode.
- **Your choice of SOA serial format** — classic date-based serials or
  a simple counter, set per installation.
- **Database-backed sessions**, so the console can run behind a load
  balancer on clustered web servers.

PDNS Console is source-available under the **PDNS Console License**:
free for up to 5 domains with full functionality; a one-time commercial
license unlocks unlimited domains. See [Licensing](licensing.md).

![The super admin dashboard](images/dashboard.png)

## How these docs are organized

- **[Installation](installation.md)** — requirements and the complete
  manual install, for a fresh server or an existing PowerDNS setup.
- **[PowerDNS Server Setup](powerdns-setup.md)** — installing and
  configuring the PowerDNS authoritative server itself, if you don't
  already run one.
- **[Getting Started](getting-started.md)** — first login, your first
  tenant, and your first zone.
- **[Zones & Records](zones-and-records.md)** — day-to-day zone and
  record management, bulk operations, CSV import/export, and comments.
- **[Slave Zones](slave-zones.md)** — secondary zones hosted on
  external masters.
- **[DNSSEC](dnssec.md)** — keys, rollovers, DS records and registrar
  verification.
- **[Users, Tenants & Permissions](users-tenants.md)** — roles, tenant
  limits, MFA and password recovery.
- **[REST API](rest-api.md)** and **[Dynamic DNS](dynamic-dns.md)** —
  the two APIs, for automation and for dynamic-IP hosts.
- **[Administration](administration.md)** — settings, branding, themes,
  email, audit log and maintenance mode.
- **[Upgrading](upgrading.md)** and
  **[Troubleshooting & FAQ](troubleshooting.md)** — keeping an install
  current, and fixing the common problems.

Current release: **1.261130** (November 30, 2026). Release notes are in
the [changelog](https://github.com/andersonit/pdnsconsole/releases).
