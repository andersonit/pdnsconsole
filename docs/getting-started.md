# Getting Started

This page takes you from a fresh install to a working zone: first
login, the two settings to fix before anything else, your first
tenant, and your first zone and record.

![PDNS Console login page](images/login.png)

## Log in

Browse to your console's URL and sign in with the super admin account
created by `php cli/create_admin.php` during
[installation](installation.md). The super admin sees every tenant,
every zone, and all of the **Admin** pages — it's the account you
administer the install with, not necessarily the account you do
day-to-day DNS work in.

!!! tip "Set up MFA now"
    Before going further, open your **Profile** page and enable
    two-factor authentication (TOTP). The super admin can reset
    anyone's password and MFA — including, if you lock yourself out,
    via the CLI scripts in [Troubleshooting](troubleshooting.md).

## Fix the DNS defaults first

Open **Admin → DNS Settings**. Two things there are used every time a
zone is created:

- **Nameservers** — a fresh install seeds placeholders
  (`dns1.example.com` and `dns2.example.com`). Replace them with your
  real nameserver hostnames.
- **SOA contact** — the email address written into new zones' SOA
  records.

One more page matters here: **Admin → System Settings** holds the
**PowerDNS API** settings (host, port, server ID, API key) — confirm
they match your `pdns.conf`, because DNSSEC features depend on them.
The other defaults on the DNS Settings page (TTL, SOA
refresh/retry/expire, serial format) are fine as shipped; see
[Administration](administration.md) for what they all do.

## Understand tenants in one paragraph

Zones belong to **tenants** — organizational units that own domains.
A tenant can have a zone limit (0 means unlimited) and its own SOA
contact override. Users are assigned to one or more tenants and can
only see and manage those tenants' zones. The super admin sees
everything. If you're a single operator managing your own domains, one
tenant is all you'll ever need; if you host DNS for customers, give
each customer a tenant. The full model is in
[Users, Tenants & Permissions](users-tenants.md).

## Create a tenant

1. Open **Admin → Tenants** and choose **Add Tenant**.
2. Give it a name and, optionally, a contact email.
3. Set the **Zone Limit** — how many zones this tenant may own
   (0 = unlimited), or leave the system default.
4. Save.

## Add your first zone

1. Open **Zones** and choose **Add Zone**.
2. Enter the zone name (e.g. `example.com`) and pick the owning
   tenant.
3. Create it. The console adds the zone with SOA and NS records built
   from your DNS Settings.

![The Add Zone form — pick Forward or Reverse, name the zone, assign a tenant](images/add-zone.png)

![The zone list, with a zone's records one click away](images/zone-list.png)

For zones that live on someone else's primary server, use **Add Slave
Zone** instead — see [Slave Zones](slave-zones.md). To create many
zones at once, **Bulk Add Zones** takes one zone name per line.

## Add a record

1. Open the zone from the zone list.
2. Choose **Add Record**, pick the type, and fill in name, content and
   TTL.
3. Save. The SOA serial is bumped for you on every change.

TXT records get extra help: the **TXT Assist** builder composes SPF,
DKIM and DMARC values, and the console validates their semantics on
save — a malformed DMARC record is rejected with an explanation
instead of being published. Day-to-day record work is covered in
[Zones & Records](zones-and-records.md).

## Where to go next

- Turn on DNSSEC for the zone: [DNSSEC](dnssec.md)
- Create accounts for your team or customers:
  [Users, Tenants & Permissions](users-tenants.md)
- Make the console yours — name, logo, theme:
  [Administration](administration.md)
- Automate against it: [REST API](rest-api.md) ·
  [Dynamic DNS](dynamic-dns.md)
