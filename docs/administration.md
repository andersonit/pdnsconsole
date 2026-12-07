# Administration

Everything in this section lives under the **Admin** menu and requires
a super admin account, except where noted. Settings are stored in the
database (`global_settings`) and take effect immediately — the only
configuration that lives in files is the bootstrap configuration
(`config/config.php` for the database, `config/app.php` for the
environment, URL and encryption key), covered in
[Installation](installation.md).

## System Settings

**Admin → System Settings**:

- **Maintenance Mode** — blocks the console for everyone except super
  admins, who can still log in and work. Turn it on while you perform
  upgrades or database maintenance.
- **Session Timeout** (seconds) — how long a login session lasts.
  Sessions are database-backed; see
  [Users, Tenants & Permissions](users-tenants.md#sessions).
- **Default Tenant Domain Limit** — the zone limit new tenants start
  with (0 = unlimited).
- **Default Records Per Page** — paging size for record lists.
- **System Timezone** — the timezone the console displays and logs in.
- **Max Upload Size** and **Allowed Logo File Types** — limits for
  branding uploads (JPEG, PNG, GIF, WebP, SVG).
- **CAPTCHA Provider** — protect the login form with Cloudflare
  Turnstile or Google reCAPTCHA, with the provider's site and secret
  keys. Leave unset to disable CAPTCHA.
- **PowerDNS API** — host, port, server ID and API key for the
  PowerDNS HTTP API (the key is stored encrypted). DNSSEC features
  don't work until this matches your `pdns.conf`.

## DNS Settings

**Admin → DNS Settings** — the defaults every new zone is built from:

- **Nameservers** — primary, secondary and any additional nameservers.
  These are the install's managed NS set: new zones get their NS
  records from it, and the Add Zone page shows it as the current
  configuration. Fresh installs start with `example.com` placeholders
  — set your real nameservers before creating zones.
- **SOA Contact Email** — the contact written into new zones' SOA
  records (tenants can override it per tenant).
- **Default TTL**, and the SOA **Refresh / Retry / Expire / Minimum
  TTL** values for new zones.
- **SOA Serial Format** — `date` (`YYYYMMDDNN`) or `counter`; see
  [Zones & Records](zones-and-records.md#soa-serial-format).
- **DNSSEC Timed Rollover Hold (days)** — the global hold period for
  timed rollovers; see [DNSSEC](dnssec.md).

## Branding & themes

**Admin → Branding**:

- **Site Name** — shown in the header, page titles and emails.
- **Site Logo** and **Site Favicon** — uploaded images (subject to the
  upload limits in System Settings).
- **Footer Text** — the line at the bottom of every page.

The console's visual theme is a **global** setting — one theme for the
whole install, applied to every user. Super admins pick from the
Bootswatch themes (25+, light and dark: Spacelab, Darkly, Slate,
Solar, Vapor and more) with the theme selector; the change is
immediate and install-wide. White-label branding and the theme
together are how you make the console look like *your* service.

## Email Settings

**Admin → Email Settings** — outgoing SMTP: host, port, security
(TLS/SSL), username, password, and the **From** email address and name.
Email is used for password-reset messages (see
[password recovery](users-tenants.md#password-recovery)). The page has
a **send test email** action — use it after configuring, because
password recovery silently can't work until SMTP does.

## Record Types

**Admin → Record Types** — allow record types beyond the built-in set
(A, AAAA, CNAME, MX, TXT, SRV, PTR). Added types become available in
the record add/edit forms and the API. NS and SOA remain
system-managed regardless.

## Audit Log

**Admin → Audit Log** — who did what, and when: account changes, zone
and record changes, DNSSEC operations, and API activity. Writes made
through the REST API are recorded with the acting user and the API
key's identity (`via: api`) — failed API authentications and
rate-limit events are logged too — and DNSSEC
cron actions are recorded as system actions. When something changed
and nobody remembers changing it, this is the first place to look.

## License

**Admin → License** — installation code, current tier, domain usage,
and key activation. See [Licensing](licensing.md).

## System Information

**Admin → System Information** — a status page for the install
(environment and version details), useful when filing a support
request or a GitHub issue.

## Maintenance mode and upgrades

For planned work: enable **Maintenance Mode**, do the work (see
[Upgrading](upgrading.md)), then turn it off. Super admins are never
locked out, so you can't paint yourself into a corner — and if you
ever lose access entirely, the CLI scripts in
[Troubleshooting](troubleshooting.md#locked-out) recover the install
from the shell.
