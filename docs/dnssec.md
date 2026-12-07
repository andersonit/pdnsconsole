# DNSSEC

PDNS Console manages DNSSEC through the PowerDNS HTTP API: enabling
and disabling signing per zone, generating keys, running rollovers,
and helping you get DS records published at your registrar — including
checking afterwards that what the registrar published actually matches
your keys.

![The DNSSEC panel, with a zone's keys and DS records](images/dnssec.png)

## Before you start

DNSSEC features need two things:

- PowerDNS configured with `gmysql-dnssec=yes` and its HTTP API
  enabled (see [PowerDNS Server Setup](powerdns-setup.md)).
- The console pointed at that API: **Admin → System Settings →
  PowerDNS API** (host, port, server ID, API key). The API key is stored
  encrypted.

## Key concepts

| Term | Meaning |
|---|---|
| **CSK** | Combined Signing Key — one key signs the zone and has a DS record at the parent. The simple modern choice. |
| **KSK** | Key Signing Key — signs the DNSKEY set only; has a DS at the parent. |
| **ZSK** | Zone Signing Key — signs the zone's records; no DS at the parent. |
| **Hold period** | Days the old and new keys coexist during a timed rollover before the old key is deactivated. |
| **Deletion grace** | Additional days after deactivation before an old key is permanently deleted. |

The default for new keys is a **CSK** with **ECDSAP256SHA256** —
short signatures, current best practice.

## Enabling DNSSEC

Open the zone's **DNSSEC** page and choose **Enable**. The console
creates a key through the PowerDNS API, starts signing, and bumps the
zone's SOA serial (serials also bump on every later key operation, so
secondaries always pick up key changes). Disabling is the reverse —
but only disable a live zone after the DS records are removed at the
parent, or resolvers will treat the zone as bogus.

## The DS panel and registrar verification

When a zone is signed, the DNSSEC page shows a **DS assistance
panel**: the DS records for your active KSK/CSK keys, with a copy
button and a checklist for publishing them at your registrar or parent
zone.

The panel also **verifies the parent**: it looks up the DS records
actually published at the parent and compares them with your keys, and
tells you when a published DS no longer matches any active key — the
classic post-rollover leftover that causes validation failures weeks
later.

The usual procedure:

1. Copy the DS records from the panel.
2. Publish them at your registrar / parent zone.
3. Wait for the parent's TTL to propagate (often 1–24 hours).
4. Let the panel's verification confirm the match.
5. Spot-check from the command line if you like:

```bash
dig +dnssec example.com DS
dig +multi example.com DNSKEY
```

## Rollover modes

When you generate a replacement key, you choose how the changeover
happens:

- **Add** — create an additional active key; nothing is retired
  automatically. You manage the lifecycle by hand.
- **Immediate Replace** — create the new key and immediately
  deactivate the older active key(s) of the same type and algorithm.
  For urgent rekeys.
- **Timed Rollover** — create the new key now; the old key keeps
  signing alongside it for the hold period, then the cron job
  deactivates it, and after the deletion grace period removes it.
  This is the mode for routine, scheduled rotation.

### How a timed rollover runs

1. You generate a new key in Timed mode. Both keys sign; publish the
   new key's DS at the parent.
2. The rollover cron (`cron/dnssec_rollover.php`, run every 15 minutes
   by the [standard crontab](installation.md#9-schedule-the-cron-jobs))
   watches the hold period.
3. When the hold elapses, the cron deactivates the old key and stamps
   the deactivation time.
4. After the deletion grace period, the cron permanently deletes the
   deactivated key.
5. The same cron also *initiates* rollovers on its own: when a key
   group has a single active key older than the rollover interval, it
   starts a timed rollover for it.

The key table's lifecycle column shows where each key stands —
Active, Rollover, Pending Retire, or Inactive with a deletion
countdown — and safety prompts guard the dangerous manual actions
(deactivating your only key, deleting a key a DS still points at).
Keys that are retiring in a timed rollover can't be deleted manually
out from under the schedule.

### Rollover tuning

The cron script reads these environment variables (defaults shown):

```bash
ROLLOVER_INTERVAL_DAYS=90   # age at which the cron starts a rollover
HOLD_PERIOD_DAYS=7          # coexistence before old key deactivates
DELETION_GRACE_DAYS=7       # days after deactivation before deletion
DEFAULT_ALGORITHM=ECDSAP256SHA256
DEFAULT_KEYTYPE=csk
RSA_BITS=2048
```

The hold period can also be set globally in **Admin → DNS Settings →
DNSSEC Timed Rollover Hold (days)**, so you don't need environment
variables for the common case. Missed cron runs delay a rollover but
never corrupt its state — the lifecycle is driven by markers stored
with the zone, not by the cron's memory.

## Audit trail

DNSSEC actions are written to the [audit log](administration.md#audit-log):
enable/disable, key create, rollover start and completion, key
activate/deactivate/delete (manual or cron), and rectify — each with
the zone, rollover mode and key IDs involved.

## Troubleshooting

| Symptom | Likely cause | Action |
|---|---|---|
| Rollover never completes | Cron not running | Run `cron/dnssec_rollover.php` by hand and check output; confirm the crontab entry exists |
| DS validation fails after a rollover | Parent DS not updated, or propagation not finished | Re-publish the DS from the panel; wait a full parent TTL; verify with `dig +dnssec` |
| Old key deleted sooner than expected | Deletion grace too short | Raise `DELETION_GRACE_DAYS` for the cron environment |
| Keys won't generate | PowerDNS API auth failing, or DNSSEC off in the backend | Check `pdns.conf` (`gmysql-dnssec=yes`, `api-key`) against Admin → System Settings |
