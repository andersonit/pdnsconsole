# Slave Zones

A **slave zone** (secondary zone) is a domain whose primary copy lives
on someone else's DNS server. PowerDNS transfers the zone in by AXFR
from that external master and keeps it updated; PDNS Console lets you
see and manage the local copy — read-only, because the master is the
source of truth.

Use slave zones when:

- A customer's or partner's primary DNS lives elsewhere, but your
  PowerDNS servers act as secondaries.
- You're shadowing zones from another provider for redundancy.
- You're preparing a migration and want the zone present and current
  before you take it over (importing it as a native zone is a separate
  operation; a slave zone stays a slave).

## Adding a slave zone

1. Open **Zones → Add Slave Zone**.
2. Enter the zone name.
3. Enter the master address(es) — the external primary's IP (a port
   can be included, e.g. `192.0.2.53:5300`).
4. Pick the owning tenant and save.

![Adding a slave zone](images/add-slave-zone.png)

The console creates only the zone row — no records are entered by
hand. PowerDNS then transfers the zone from the master, and the
console requests a transfer immediately on creation so records appear
without waiting for the master's notify or refresh timers.

!!! warning "Secondary support must be enabled"
    The PowerDNS node that serves the console's database must have
    secondary support enabled (`secondary=yes` in `pdns.conf`).
    Without it, a transfer request is accepted by the PowerDNS API but
    never executed, and the zone stays empty. See
    [PowerDNS Server Setup](powerdns-setup.md).

## Working with a slave zone

Open the zone and its records page shows a banner with:

- the **master** the zone transfers from,
- the zone's current **serial** as published by the master,
- the **last transfer check** time,
- a **Request Transfer Now** button, which asks PowerDNS to re-transfer
  the zone immediately (AXFR retrieve) instead of waiting for the
  refresh interval.

Records are **read-only**: add, edit and delete are disabled in the
UI, refused in the record layer, and refused through the REST API —
any change you made locally would be overwritten by the next transfer
and would diverge from the master. To change content, change it on the
master and request a transfer.

If a zone hasn't completed its first transfer yet, the records page
says so and points you at **Request Transfer Now** — check the master
is reachable from your PowerDNS server and that it permits AXFR to
your server's address.

## Changing the master

A slave zone's master list can be changed after creation — in the web
UI from the zone's edit page, and through the REST API with a `PATCH`
on the zone (the only zone property the API allows patching). The next
transfer then comes from the new master.

## Deleting a slave zone

Slave zones delete from their read-only **Edit Zone** page. Deleting
removes only your local copy — the zone, its transferred records and
its console bookkeeping. The master's zone is untouched, and if the
master still lists your server as a secondary it may re-notify; the
zone does not come back on its own.

## Licensing

Slave zones are zones: they count toward the installation's domain
total for [licensing](licensing.md) purposes, the same as native
zones.
