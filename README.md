# PDNS Console

**A modern web console for PowerDNS authoritative servers** — multi-tenant, white-label zone and record management with the deepest DNSSEC automation of any open-source PowerDNS UI.

Free for up to 5 domains with full functionality. A commercial license (one-time purchase) unlocks unlimited domains: [pdnsconsole.com](https://pdnsconsole.com)

**[Try the live demo](https://pdnsconsole.com/demo.php)** — fully functional, no signup.

Current release: **1.261130** (November 30, 2026) — see the [changelog](https://github.com/andersonit/pdnsconsole/releases) for what's new. Actively maintained.

**Stay in the loop** — join the [announcements mailing list](https://lists.pdnsconsole.com/subscription/form) for release notices and important updates (a few emails a year, unsubscribe anytime).

### Why PDNS Console?

- **Built for ISPs and hosting providers** — true multi-tenancy (tenant organizations with per-tenant domain limits and isolation) under **your brand**: white-label site name, logo, and footer, so your customers see your console, not ours.
- **DNSSEC done properly** — enable/disable per zone, key generation (CSK/KSK/ZSK), rollover your way (add, immediate, or **timed with automated cron lifecycle**), a DS assistance panel, and **registrar DS verification**: the console checks that the DS records published at your registrar actually match your keys.
- **Serious about account security** — super admin / tenant admin roles, TOTP two-factor authentication, audit logging, CAPTCHA, and maintenance mode.
- **Slave zones for external masters** — add domains hosted on someone else's primary and manage them read-only, with on-demand "Request Transfer Now."
- **Dynamic DNS built in** — ddclient-compatible API with per-domain tokens and rate limiting, for home and dynamic-IP hosts.
- **Your choice of SOA serial format** — date-based or a simple counter, set per installation.
- **Runs your way** — database-backed sessions for clustered/HA web servers, white-label branding, and a shared-MySQL design that fits how PowerDNS clusters actually deploy.

### Features

- Multi-tenant architecture with tenant isolation and per-tenant domain limits
- Role-based access control (Super Admin, Tenant Admin)
- DNS record management: A, AAAA, CNAME, MX, TXT, SRV, PTR, and admin-configurable custom record types (NS/SOA managed by the system)
- Forward and reverse DNS zones (zone-aware filtering; PTR in reverse zones)
- Enhanced TXT validation: SPF, DKIM, and DMARC semantic checks, plus a TXT Assist builder for composing them
- Slave zones (external master, read-only, on-demand transfer)
- DNSSEC: full UI for enable/disable, key generation, rollover (Add / Immediate / Timed), DS assistance, registrar DS verification
- Dynamic DNS API: ddclient-compatible A/AAAA updates with per-token rate limiting
- Record comments: per-record comment plus zone-level info comment
- Two-Factor Authentication (TOTP) with encrypted backup codes
- Human verification: Cloudflare Turnstile or Google reCAPTCHA
- Maintenance mode, audit logging, CSV import/export (NS/SOA excluded)
- White-label branding and themes
- Database-backed sessions (HA/cluster friendly)
- Licensing: free up to 5 domains; commercial license unlocks unlimited

## 📚 Documentation

Full documentation lives at **[pdnsconsole.com/docs](https://pdnsconsole.com/docs/)** — installation, day-to-day use, and administration are covered there instead of in this README.

**Requirements in brief:** PHP 8.x with the PDO MySQL extension, MariaDB 10.x or MySQL 8.0+, a web server (Nginx examples included; Apache works), and PowerDNS Authoritative with the gmysql backend.

Start here:

- [Installation](https://pdnsconsole.com/docs/installation/) — step-by-step setup, including installing against an **existing** PowerDNS database (`db/migrate_from_powerdns.sql`) vs. a fresh one (`db/complete-schema.sql`)
- [PowerDNS Setup](https://pdnsconsole.com/docs/powerdns-setup/) — the pdns.conf settings the console needs (DNSSEC + API)
- [Getting Started](https://pdnsconsole.com/docs/getting-started/) — first login, DNS defaults, your first zone
- [Upgrading](https://pdnsconsole.com/docs/upgrading/) and [Troubleshooting](https://pdnsconsole.com/docs/troubleshooting/)

Optional sample data for testing/demo installs: `bash scripts/create_sample_data.sh` (uses your `config/config.php`; review the script first).

## 🎨 Theming

PDNS Console ships 25+ Bootswatch themes (Spacelab by default). Super admins pick the theme under **Admin → System Settings**; changes apply immediately to all users. Branding (site name, logo, footer) is covered in the [Administration](https://pdnsconsole.com/docs/administration/) docs.

## 🔐 Security Features

- **AES-256 Encryption** for sensitive data (MFA secrets, backup codes)
- **Database Sessions** for load balancer compatibility
- **CSRF Protection** on all forms
- **SQL Injection Prevention** with prepared statements
- **XSS Protection** with output escaping
- **Password Hashing** using PHP's password_hash()
- **Rate Limiting** for API endpoints
- **Session Security** with IP and user-agent validation

## 🔑 Two-Factor Authentication

- Optional TOTP (Time-based One-Time Password) support
- Encrypted storage of MFA secrets and backup codes
- QR code generation for authenticator apps
- Super admin can reset 2FA for other users
- CLI script for emergency 2FA reset

## 📊 Multi-Tenant Architecture

- **Tenants** - Organizational units that own domains
- **Domain Limits** - Configurable per tenant (0 = unlimited)
- **User Assignment** - Users can belong to multiple tenants
- **Data Isolation** - SQL-level filtering ensures tenant separation

## 🌐 Dynamic DNS API

Compatible with ddclient and other dynamic DNS clients:

```bash
# Update A record
curl -X PUT "https://yourserver/api/dynamic_dns.php" \
  -u "<token>:<secret>" \
  -d "hostname=test.example.com&myip=1.2.3.4"
```

Rate limiting: 3 requests per 3 minutes, then 1 request per 10 minutes.

See the detailed guide in the [Dynamic DNS documentation](https://pdnsconsole.com/docs/dynamic-dns/).

API endpoint: `webroot/api/dynamic_dns.php` (routed via your web server).

Example ddclient configuration is provided in the documentation.

## 💾 Database Schema

The system extends the standard PowerDNS MySQL schema with additional tables:

### PowerDNS Core Tables
- `domains` - DNS zones
- `records` - DNS records
- `supermasters` - Auto-provisioning
- `comments` - Record comments
- `domainmetadata` - Domain metadata
- `cryptokeys` - DNSSEC keys
- `tsigkeys` - Transaction signatures

### PDNS Console Extensions
- `admin_users` - Administrative users
- `tenants` - Multi-tenant organizations
- `user_tenants` - User-to-tenant mapping
- `domain_tenants` - Domain-to-tenant mapping
- `global_settings` - Configuration, branding, licensing key and installation id
- `nameservers` - Managed NS set used for automatic NS/SOA management
- `user_sessions` - Database sessions (cluster-friendly)
- `user_mfa` - Encrypted TOTP secrets and backup codes
- `custom_record_types` - Admin-configurable record types
- `dynamic_dns_tokens` - Tokens and rate-limit state for Dynamic DNS API
- `record_comments` - Per-record single comment storage
- `audit_log` - Activity tracking
- `password_reset_tokens` - Secure password reset workflow

## 🔄 Status & Roadmap

- Core platform, multi-tenant auth, sessions, and theming: Complete
- Records management with enhanced TXT validation and CSV import/export: Complete (future: import dry-run/diff)
- Dynamic DNS API with rate limiting: Complete
- DNSSEC (enable/disable, keys, rollover, DS assistance, registrar verification): Complete — see the [DNSSEC documentation](https://pdnsconsole.com/docs/dnssec/)
- Licensing system (freemium + commercial): Complete
- Upcoming: expanded audit coverage, CSV import dry-run/diff, optional bulk DNSSEC helpers

## 🤝 Contributing

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Add tests if applicable
5. Submit a pull request

## 📄 License

PDNS Console License (source-available). Free for non-commercial use managing up to 5 domains per installation. Commercial license required for more domains or commercial use. See [LICENSE.md](LICENSE.md) and https://pdnsconsole.com.

## 🆘 Support

- **Community Support**: GitHub Issues
- **Commercial Support**: Available with commercial license
- **Documentation**: https://pdnsconsole.com/docs/

## 🏗️ Architecture

```
┌─────────────────┐    ┌──────────────┐    ┌─────────────────┐
│   Web Browser   │◄──►│ PDNS Console │◄──►│    PowerDNS     │
└─────────────────┘    └──────────────┘    └─────────────────┘
                              │                       │
                              ▼                       ▼
                       ┌──────────────┐    ┌─────────────────┐
                       │    MySQL     │◄──►│ PowerDNS MySQL  │
                       │  (Console)   │    │    Backend      │
                       └──────────────┘    └─────────────────┘
```

## 🎯 Roadmap

- [ ] CSV import dry-run + diff/upsert reporting
- [ ] Expanded audit coverage (auth events, API usage, comment changes)
- [x] REST API for external integrations — shipped (see the [REST API documentation](https://pdnsconsole.com/docs/rest-api/))
- [ ] DNS zone templates
- [ ] Optional bulk DNSSEC operations
- [ ] Extension system for validators
- [x] Secondary/slave zones (read-only, on-demand transfer) — shipped (see [Slave Zones](https://pdnsconsole.com/docs/slave-zones/))


**PDNS Console** — Professional DNS management made simple.
