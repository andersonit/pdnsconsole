# Dynamic DNS

PDNS Console provides a built-in Dynamic DNS endpoint compatible with
ddclient (dyndns2 protocol), for hosts whose IP address changes — home
servers, remote sites, failover endpoints. Each token is bound 1:1 to
a single A or AAAA record, with an optional shared secret and built-in
rate limiting.

## Creating a token

Open the zone, then **Zone → Dynamic DNS**:

1. Create a token bound to a specific A/AAAA record in the zone.
2. Optionally set a **secret** (stored bcrypt-hashed) and an
   **expiration**.
3. Tokens can be enabled, disabled and deleted on the same page, which
   also shows each token's last use, last IP, and current throttle
   state.

## Endpoint

- URL: `/api/dynamic_dns.php` on your console host
- Auth: HTTP Basic — username is the **token**, password is the
  token's **secret** (empty if you didn't set one)
- Methods:
    - `GET` — fetch the current value, or update if `ip`/`myip` is
      provided
    - `POST` — update using `ip` or `myip`
- Responses:
    - JSON by default
    - Plain-text dyndns2 when the User-Agent is `ddclient`,
      `Accept: text/plain` is sent, or `?format=plain` is used:
        - `good <ip>` — updated
        - `nochg <ip>` — unchanged
        - `badauth` — invalid credentials, or token inactive/expired
        - `abuse` — rate limited (a `Retry-After` header is provided)
        - `911` — general error

## Rate limiting

Each token may make **3 requests per 3 minutes**. Exceed it and the
token is throttled for 10 minutes (HTTP `429` + `Retry-After`), and
clients get the dyndns2 `abuse` response. These limits are the
`API_RATE_LIMIT_*` constants in `config/app.php`.

## ddclient example

```ini
protocol=dyndns2
server=<your-console-host>
login=<TOKEN>
password=<SECRET_OR_EMPTY>
<zone-name>
```

ddclient will POST/GET to `/api/dynamic_dns.php` by default for the
dyndns2 protocol.

## Notes

- Only A and AAAA records are supported.
- The zone's SOA serial is updated automatically after a change.
- Audit events are recorded for authentication failures, updates, and
  rate limiting.
