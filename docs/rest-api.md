# REST API

PDNS Console ships a JSON REST API for zones, records, DNSSEC, users,
tenants and license status — the same operations the web UI performs,
with the same validation, for scripts and automation. The full
contract is the OpenAPI 3 specification:
**[openapi.yaml](openapi.yaml)** (served with these docs; also in the
repository at `docs/openapi.yaml`). This page covers authentication,
scopes, tenancy and conventions.

## Getting a key

1. Log in to the web console and open your **Profile** page.
2. In the **API Keys** card, name the key, pick a scope and an optional
   expiry, and click **Create Key**.
3. Copy the key immediately — it is shown **once**. Only a SHA-256
   hash is stored; a lost key cannot be recovered, only revoked and
   replaced.

![The API Keys card on the Profile page](images/api-keys.png)

Keys look like `pdns_` followed by 48 hex characters. Super admins see
(and can revoke) every key from the same page; everyone else manages
only their own.

## Authentication

Send the key as a Bearer token on every request:

```bash
curl -H "Authorization: Bearer pdns_YOURKEY" \
     https://your-console.example/api/v1/zones
```

The `X-API-Key: pdns_YOURKEY` header is accepted as a fallback.

Missing, invalid, revoked or expired keys return `401`. A key whose
owner's account has been deactivated returns `403`.

## Scopes

Scopes are hierarchical — `write` includes `read`, `admin` includes
both:

| Scope | Can do |
|---|---|
| `read` | List/view zones and records, DNSSEC status, `GET /version` |
| `write` | + create/update/delete zones and records, DNSSEC enable/disable/rollover |
| `admin` | + users, tenants, license status, global SOA serial format |

Admin endpoints also require the key **owner** to be a super admin. An
admin-scope key owned by a tenant admin cannot use them.

## Tenancy

A key acts as its owner: same role, same tenants. Tenant admins only
ever see their own tenants' zones — asking for another tenant's zone
returns `404`, exactly as if it did not exist. Super admin keys see
all zones; zone creation then requires `tenant_id` unless the install
has exactly one tenant.

## Endpoint overview

| Area | Endpoints |
|---|---|
| Index & health | `GET /api/v1/` · `GET /api/v1/health` (the only unauthenticated endpoints) · `GET /api/v1/version` |
| Zones | `GET/POST /api/v1/zones` · `GET/PATCH/DELETE /api/v1/zones/{id}` (PATCH changes a slave zone's masters) |
| Records | `GET/POST /api/v1/zones/{id}/records` · `POST /api/v1/zones/{id}/records/bulk` · `GET/PUT/DELETE /api/v1/zones/{id}/records/{record_id}` |
| DNSSEC | `GET /api/v1/zones/{id}/dnssec` · `POST .../dnssec/enable` · `POST .../dnssec/disable` · `POST .../dnssec/rollover` |
| Users (admin) | `GET/POST /api/v1/users` · `GET /api/v1/users/{id}` |
| Tenants (admin) | `GET /api/v1/tenants` · `GET /api/v1/tenants/{id}` |
| License (admin) | `GET /api/v1/license` |
| Settings (admin) | `GET/PUT /api/v1/settings/soa-serial-format` |

## Conventions

- Base path: `/api/v1/`.
- Success responses: `{"data": ..., "meta": {...}}`. `meta` appears on
  list endpoints and carries `page`, `per_page`, `total`,
  `total_pages`. Pagination parameters: `page` (default 1) and
  `per_page` (default 25, max 100).
- Errors: `{"error": {"code": "...", "message": "..."}}` with a
  matching HTTP status — `400` malformed JSON, `401` bad key, `403`
  insufficient scope / slave-zone write, `404` not found (or not your
  tenant's), `405` wrong method, `409` zone name already exists,
  `422` validation failure (all web-UI record validation applies,
  including SPF/DKIM/DMARC semantic checks), `429` rate limited,
  `502` the PowerDNS API failed a DNSSEC operation.
- Deletes return `204 No Content`.
- Record names may be relative (`www`), fully qualified, or `@` for
  the zone apex; responses always show the fully qualified name.
- Slave zones are read-only through the API, exactly as in the UI.

## Rate limiting

300 requests per key per 60-second window. Exceeding it returns `429`
with a `Retry-After` header; the key is throttled until the window
resets.

## Audit logging

Every write made through the API is written to the audit log with the
acting user, the action, and the API key's id and name in the entry
metadata (`via: api`). Failed authentications and rate-limit events
are logged too.

## Quick examples

```bash
# Create a zone (super admin key, or tenant key with one tenant)
curl -X POST -H "Authorization: Bearer $KEY" -H 'Content-Type: application/json' \
     -d '{"name":"example.org","tenant_id":2}' \
     https://your-console.example/api/v1/zones

# Add a record
curl -X POST -H "Authorization: Bearer $KEY" -H 'Content-Type: application/json' \
     -d '{"name":"www","type":"A","content":"192.0.2.10","ttl":3600}' \
     https://your-console.example/api/v1/zones/7/records

# Bulk add
curl -X POST -H "Authorization: Bearer $KEY" -H 'Content-Type: application/json' \
     -d '{"records":[{"name":"mail","type":"A","content":"192.0.2.20"},
                      {"name":"@","type":"MX","content":"mail.example.org","prio":10}]}' \
     https://your-console.example/api/v1/zones/7/records/bulk

# DNSSEC status / enable / rollover
curl -H "Authorization: Bearer $KEY" https://your-console.example/api/v1/zones/7/dnssec
curl -X POST -H "Authorization: Bearer $KEY" https://your-console.example/api/v1/zones/7/dnssec/enable
curl -X POST -H "Authorization: Bearer $KEY" -H 'Content-Type: application/json' \
     -d '{"keytype":"zsk","algorithm":"ECDSAP256SHA256"}' \
     https://your-console.example/api/v1/zones/7/dnssec/rollover
```
