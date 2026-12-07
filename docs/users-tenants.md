# Users, Tenants & Permissions

PDNS Console has two kinds of organization: **tenants**, which own
zones, and **user accounts**, which are assigned to tenants and act on
their zones. This page covers the model, the roles, and account
security (MFA and password recovery).

## Roles

There are two roles:

| Role | Can do |
|---|---|
| **Super admin** | Everything: all tenants and zones, all Admin pages (settings, branding, users, tenants, license, audit log), all API keys. The account created by `cli/create_admin.php` is a super admin. |
| **Tenant admin** | Manages zones and records for the tenants they're assigned to, creates Dynamic DNS tokens for those zones, and manages their own profile, MFA and API keys. Sees **My Tenants** instead of the full tenant administration. |

Tenant admin is the default role for accounts created in the console.
There is no public sign-up — every account is created by an
administrator.

Tenancy is enforced in the data layer, not by hiding pages: a tenant
admin asking for another tenant's zone gets "not found," in the UI and
in the REST API alike. A user's API keys inherit exactly the user's
role and tenant assignments (see [REST API](rest-api.md)).

## Tenants

Manage tenants under **Admin → Tenants** (super admin) — tenant
admins see their own under **My Tenants**. Each tenant has:

- **Name** and optional **contact email**
- **Zone Limit** — the maximum number of zones the tenant may own.
  The default for new tenants comes from **Admin → System Settings →
  Default Tenant Domain Limit**; 0 means unlimited. (This is separate
  from the installation-wide license limit — see
  [Licensing](licensing.md). A zone creation has to pass both.)
- **SOA Contact Override** — a per-tenant SOA contact email, used for
  that tenant's new zones instead of the global SOA contact.

Users can be assigned to multiple tenants, and a tenant can have many
users; assignments are made on the user form (**Assign to Tenants**).

## User accounts

Under **Admin → Users** a super admin can:

- Create accounts (username, email, password, role, tenant
  assignments). Passwords must be at least 8 characters.
- Edit accounts, change roles and tenant assignments, and set a new
  password.
- Deactivate an account (`is_active` off) — a deactivated user can't
  log in, and their API keys stop working.
- **Reset MFA** for a user who has lost their authenticator.

## Two-factor authentication (MFA)

Every user can enable TOTP two-factor authentication from their
**Profile** page: scan the QR code with an authenticator app and
confirm a code. MFA secrets and backup codes are stored encrypted
(AES-256) using your install's `ENCRYPTION_KEY`. Backup codes are
single-use — keep them somewhere safe; they're the way back in if the
authenticator is lost and no super admin is available.

If a user loses both their authenticator and their backup codes, a
super admin resets MFA from **Admin → Users**. As a last resort on a
locked-out install, the CLI scripts do it from the server:

```bash
php cli/reset_mfa.php              # clear a user's MFA
php cli/reset_admin_password.php   # reset an admin password
```

## Password recovery

Users who forget their password use the **Forgot password** link on
the login page. The console emails a single-use reset link — which
means password recovery only works once you've configured outgoing
mail under **Admin → Email Settings** (SMTP host, port, security,
credentials and from address). There's a **send test email** action on
that page to verify the setup. Reset links use the
`password_reset_tokens` table and expire after use.

## Sessions

Sessions are stored in the database (`user_sessions`), not in PHP's
file store — that's what lets the console run on multiple web servers
behind a load balancer. **Admin → System Settings → Session Timeout**
controls how long a session lasts, and `cron/session_cleanup.php`
(hourly in the standard crontab) removes expired ones.
