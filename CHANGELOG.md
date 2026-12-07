# Changelog

All notable changes to PDNS Console are documented in this file.

Versions use the format **1.YYMMDD** — major version 1 followed by the release date (for example, `1.261130` is the November 30, 2026 release). Each version is tagged in git (`1.YYMMDD`) and published as a GitHub Release with these notes; no binary downloads are required — update by pulling the tagged code, as usual.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added

- **REST API v1.** A full JSON API for zones, records, DNSSEC, users, tenants and license status under `/api/v1/`, authenticated with per-user **API keys** (create and revoke them on your Profile page; scopes: read / write / admin; a key inherits its owner's role and tenant assignments). All existing validation applies to API writes, every API write is audit-logged with the key identity, and keys are rate-limited per key. Contract: `docs/openapi.yaml`; guide: `docs/REST_API.md`. This is the foundation for the planned automation integrations (Terraform, ExternalDNS, cert-manager, Certbot).
- **Database schema migrations.** Schema changes now ship as numbered files in `db/migrations/` and are applied automatically at bootstrap (recorded in a new `schema_migrations` table, serialized with a MySQL lock). Fresh installs converge to the same schema via `db/complete-schema.sql`. **Includes migration 0001** (`api_keys` table) — no manual upgrade step is required.

## [1.261130] - 2026-11-30

First release since PDNS Console entered public production. Headlines: slave (secondary) zone support, a fix for the long-standing SOA serial complaints, and an authentication fix on the theme API.

### Added

- **Slave (secondary) zones.** A separate **Add Slave Zone** flow in Zone Management for domains hosted on external DNS servers: give the zone name and master address(es) and PowerDNS transfers the zone in by AXFR and keeps it updated. Slave zones are read-only in the console — the records page shows the master, current serial and last transfer check, with a **Request Transfer Now** button — and they can be deleted from their read-only Edit Zone page (removes only the local copy). Requires a PowerDNS node with secondary support enabled on the console's database. (#8)
- **SOA Serial Format setting** (Admin → DNS Settings). Choose the classic date format (YYYYMMDDNN, still the default) or **Counter** — new zones start at serial 1 and every change increments by 1, for zones that change more than 99 times a day. Existing serials are never rewritten; bumps continue from the current value. (#10)

### Fixed

- **Serial now bumps on DNSSEC changes.** Key create/activate/deactivate/delete, DNSSEC enable/disable, and scheduled rollovers all increment the SOA serial, so secondaries pick up key changes. (#9)
- **Add Zone page shows the real DNS settings.** The "Current DNS Settings" panel now reads the active nameservers and SOA contact the install is actually configured with. It previously displayed fallback hostnames belonging to the maintainer's own install, and fresh installs were seeded with those same hostnames as their nameserver rows; both are corrected. (#6)
- Zone list no longer displays the internal tenant key (`tenant_<id>`) as an "Account" line under each zone name.

### Security

- **Theme API now requires authentication.** `api/theme.php` previously served theme data without any login check and leaked stack traces on errors. It now requires a logged-in session and returns generic error messages. **All installs should update.**

[1.261130]: https://github.com/andersonit/pdnsconsole/releases/tag/1.261130
