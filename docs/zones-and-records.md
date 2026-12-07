# Zones & Records

Day-to-day DNS work happens in **Zones**. This page covers creating
zones (including reverse zones), managing records, bulk operations,
CSV import/export, and comments.

![Adding a record to a zone](images/records.png)

## Zones

### Creating a zone

**Zones → Add Zone** creates a native zone owned by a tenant. The
console generates the SOA and NS records from your
[DNS Settings](administration.md#dns-settings) — the active
nameservers and the SOA contact — so set those before creating zones.

**Bulk Add Zones** creates many zones at once: pick the tenant and
paste one zone name per line.

### Reverse zones

The Add Zone page has a **Reverse Zone** flow for reverse DNS: enter
the subnet and the console generates the zone name for you (for
example, `1.168.192.in-addr.arpa` for `192.168.1.0/24`) along with a
preview of the zone and its automatically generated records. PTR
records are then managed like any other record, and the record list
filters sensibly inside reverse zones.

### Editing and deleting zones

**Edit Zone** changes a zone's settings; deleting a zone removes it
and all of its records from the database — and therefore from
PowerDNS. There is no undo, so export first if you might need the
contents (see CSV export below).

## Records

### Record types

Built-in types are A, AAAA, CNAME, MX, TXT, SRV and PTR. NS and SOA
records are managed by the system — they come from your DNS Settings
and zone configuration, and are not edited as ordinary records. A
super admin can allow additional record types under **Admin → Record
Types**; they then become available in the add/edit forms.

### Adding and editing records

Open a zone and choose **Add Record**. Names may be relative (`www`),
fully qualified, or `@` for the zone apex. Every change bumps the
zone's SOA serial automatically — in the format your install is
configured for (see [SOA serial format](#soa-serial-format)).

**Bulk Add** (on the records page) adds several records in one pass,
which is the fast way to reproduce a standard set — web, mail, and
verification records — on a new zone.

### TXT validation and TXT Assist

TXT records are validated semantically on save, in both the web UI
and the API:

- **SPF**, **DKIM** and **DMARC** values are parsed and checked; a
  malformed value is rejected with an explanation rather than
  published broken.
- The **TXT Assist** builder (on the add/edit form) composes SPF,
  DMARC and DKIM values from fields, so you don't have to hand-write
  the syntax.

### Comments

Records can carry a **per-record comment**, and each zone can have a
**zone-level info comment** — handy for noting what a record is for,
or which customer asked for it. Comments are stored with the zone
data and shown in the record list.

### CSV import and export

Each zone's records page offers CSV **export** and **import**, for
moving record sets between zones or in from a spreadsheet. NS and SOA
records are excluded from both directions — they are system-managed.
Import validates records the same way the add form does.

## SOA serial format

Serial behavior is an installation-wide setting: **Admin → DNS
Settings → SOA Serial Format**.

- **Date** (default) — the classic `YYYYMMDDNN` format.
- **Counter** — new zones start at serial 1 and every change
  increments by 1; made for zones that change more than 99 times a
  day, where the date format runs out of room.

Whichever format you choose, existing serials are never rewritten:
bumps continue from a zone's current value. Serial bumps happen on
every record change and on DNSSEC key operations, so secondaries
always pick up changes.

## Searching and scale

The zone list is the home page for everything you own (or, for tenant
admins, everything your tenants own). Zones you can't see aren't
hidden by a filter — tenancy is enforced in the data layer, so a user
only ever sees their own tenants' zones. See
[Users, Tenants & Permissions](users-tenants.md).
