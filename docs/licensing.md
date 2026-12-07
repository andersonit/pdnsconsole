# Licensing

PDNS Console is licensed under the **PDNS Console License**
(source-available). The model is simple, perpetual, and works fully
offline — there is no license server to check in with and no
subscription.

## The free tier

Every installation starts on the free tier:

- **Full functionality** — every feature in these docs works,
  including DNSSEC automation, slave zones, both APIs and
  multi-tenancy.
- **Up to 5 domains** per installation, native and slave zones
  combined.
- **Free for non-commercial use.**

Nothing is crippled or time-limited; the only ceiling is the domain
count.

## Commercial licenses

A commercial license — a **one-time purchase** from
[pdnsconsole.com](https://pdnsconsole.com) — is required when:

- your installation manages **more than 5 domains**, or
- you use PDNS Console **commercially** (for example, offering DNS
  services to third parties, or as part of a product).

It unlocks **unlimited domains** on that installation. The full terms
are in `LICENSE.md` in the repository; the license is perpetual and
never converts or expires — the terms you bought under are the terms
that apply, for good.

## How activation works

License keys are cryptographically signed and **bound to a single
installation**:

1. Open **Admin → License**. The page shows your install's
   **Installation Code** and current license status.
2. When you purchase, your key is issued against that installation
   code.
3. Paste the key into the **License Key** field on the same page and
   save. The console verifies the signature locally — no network call
   is made — and the status updates to licensed with no domain limit.

Because a key is bound to its installation, a key from another install
won't verify on yours, and reinstalling on a new database produces a
new installation code. Keep your installation code with your purchase
records.

## Checking status

- **Admin → License** shows the current tier, domains used vs. the
  limit, and the installed key's status.
- From the shell: `php cli/license_status.php` prints the same status
  and the current domain count — handy for monitoring scripts.
- The REST API exposes it to admin-scope keys at `GET /api/v1/license`.

When a free-tier installation reaches 5 domains, zone creation (in the
UI and the API) stops with a "domain limit reached" message; existing
zones keep working and resolving normally. Raising a tenant's own
zone limit doesn't change this — the license limit is
installation-wide and is checked independently.
