# Deploying the bridge on DigitalOcean with Cloudflare

**Status:** Plan — not yet executed.
**Applies to:** `examples/nvoos-frappe-bridge` (bench app `nvoos_bridge`).
**Audience:** the operator who owns the Frappe site and the Cloudflare zone.
**Companion:** [`operations.md`](operations.md) · [Proposal 187](../../../docs/project/proposals/187-frappe-bridge-proposal.md)

---

## 0. What this plan is

A phased, security-first deployment of the bridge on a DigitalOcean droplet,
with Cloudflare as the only ingress. It covers topology, the origin build,
Cloudflare configuration, secrets, backups, observability, rollout and
acceptance gates.

It is **not** a Velocity or App Platform plan: both run a single build output,
and the bridge needs a full bench (MariaDB, Redis, gunicorn, workers,
scheduler). See §2.

### Non-goals

- Multi-region or multi-site tenancy.
- Porting the bridge to Node.
- Streaming turns. The bridge is JSON-first by design; Cloudflare buffering
  makes SSE a fallback, not a mode to plan around.
- Changing the app. This plan configures infrastructure and settings only.

---

## 1. Architecture

```mermaid
flowchart TB
    U[Browser<br/>session cookie + CSRF] --> CF[Cloudflare edge<br/>TLS, WAF, rate limit, cache]
    CF -->|Tunnel or mTLS| NG[Origin nginx]
    NG --> BE[frappe backend<br/>gunicorn]
    NG --> WS[websocket]
    BE --> DB[(MariaDB)]
    BE --> RD[(Redis cache + queue)]
    WK[workers / scheduler] --> DB
    WK --> RD
    BE -->|server-side Bearer| NV[NV oOS<br/>WordPress or Laravel]
    NV -.->|ERPNext MCP attaches here| ERP[ERPNext MCP server]

    subgraph DO[Droplet]
      NG
      BE
      WS
      DB
      RD
      WK
    end
```

Three trust boundaries matter:

1. **Edge → origin.** Cloudflare terminates public TLS. The origin must accept
   traffic *only* from Cloudflare (§5.6). Otherwise the first thing an attacker
   does is bypass the WAF by hitting the droplet IP.
2. **Origin → NV oOS.** The credential lives in the `Nvoos Bridge Settings`
   Password field, encrypted with the site's `encryption_key`. It never reaches
   the browser. This boundary is unchanged by the hosting choice.
3. **User → bridge.** Frappe session cookie plus a per-session CSRF token; every
   state-changing method is POST-only and CSRF-checked (§7.2).

---

## 2. Why not App Platform or Velocity

| Requirement | Bench needs | PaaS gives |
|---|---|---|
| MariaDB | Yes | Not as a service |
| Redis cache + queue | Yes | No queue semantics |
| Background workers + scheduler | Yes | No |
| `bench migrate` / `bench build` | Yes | No bench |
| Writable site directory | Yes | Ephemeral FS |

Both are fine hosts for a static bundle; neither can run a Frappe app. The
bridge must sit next to the Frappe site.

---

## 3. Sizing and topology options

| Option | Topology | When | ~Cost/mo |
|---|---|---|---|
| **A. Single droplet** (recommended start) | Compose stack on one 2 vCPU / 4 GB droplet | ≤ a few hundred turns/hour, ≤ 10 concurrent users | $24 + $5 Spaces |
| **B. Split data** | App droplet + DO Managed MySQL 8 (not MariaDB) | Only if you already run managed DB | +$15–30 |
| **C. Comfortable** | 4 vCPU / 8 GB, ERPNext on the same site | ERPNext coexists with the bridge | $48 + $5 |

Notes:

- The Vite build needs ~1 GB RAM and Node 24. On a 2 GB box build in CI, not on
  the droplet.
- Frappe expects **MariaDB**. DO Managed MySQL 8 is not a drop-in: collation and
  `utf8mb4` defaults differ and Frappe's schema assumes MariaDB behaviour. Option
  B is listed for completeness, not recommended.
- Bundled Redis is fine at this scale; the network hop to Managed Redis costs
  more latency than it saves.

---

## 4. Phase 0 — provision the origin

### 4.1 Droplet

| Setting | Value |
|---|---|
| Image | Ubuntu 24.04 LTS |
| Plan | Basic, 2 vCPU / 4 GB (see §3) |
| Region | Nearest to the NV oOS target and the user base |
| Auth | SSH key only; disable password auth |
| Hostname | `bridge-origin` |
| Backups | Weekly droplet snapshots **and** §8 offsite backups |

Cloud-init (first boot):

```yaml
#cloud-config
users:
  - name: deploy
    groups: sudo, docker
    shell: /bin/bash
    ssh_authorized_keys:
      - ssh-ed25519 AAAA... operator@laptop
package_update: true
packages: [ufw, fail2ban, unattended-upgrades, git, curl, ca-certificates]
runcmd:
  - sed -i 's/^#\?PasswordAuthentication.*/PasswordAuthentication no/' /etc/ssh/sshd_config
  - systemctl restart ssh
  - ufw default deny incoming
  - ufw default allow outgoing
  - ufw allow 22/tcp
  - ufw allow 80/tcp
  - ufw allow 443/tcp
  - ufw --force enable
  - systemctl enable --now fail2ban unattended-upgrades
```

Once §5.6 (Cloudflare Tunnel) is live, close 80/443:

```sh
ufw delete allow 80/tcp
ufw delete allow 443/tcp
```

### 4.2 Host hardening checklist

- [ ] `PermitRootLogin no`, `PasswordAuthentication no`.
- [ ] `unattended-upgrades` enabled for security pockets.
- [ ] `fail2ban` jail on `sshd`.
- [ ] Cloud Firewall attached to the droplet: 22 from operator IPs only.
- [ ] Non-root `deploy` user owns `/opt/nvoos` and the compose project.
- [ ] Time sync (`systemd-timesyncd`) — CSRF and session expiry are time-based.
- [ ] Disk alert at 70 %.

---

## 5. Phase 1 — Cloudflare

### 5.1 DNS

| Record | Name | Value | Proxy |
|---|---|---|---|
| A | `bridge` | droplet IP | **Proxied (orange)** |
| AAAA | `bridge` | droplet IPv6 | Proxied, if used |
| TXT | `_dmarc`, SPF | as needed | n/a |

Rules:

- No grey-clouded (`DNS only`) record for the bridge hostname. A DNS-only
  record publishes the origin IP and defeats §5.6.
- If you need a temporary bypass for debugging, use a **Cloudflare Tunnel**
  with a separate `origin-debug` hostname behind Access — never a public A record.

### 5.2 TLS

| Setting | Value | Why |
|---|---|---|
| SSL/TLS mode | **Full (strict)** | Origin must present a valid cert; blocks MITM on the edge→origin hop |
| Edge certificate | Universal SSL | Free, auto-renewed |
| Origin certificate | **Cloudflare Origin CA** (15-year, `bridge.example.com`) | Only trusted by Cloudflare; survives edge cert rotation |
| Minimum TLS | 1.2 | 1.3 where clients allow |
| Always Use HTTPS | On | |
| Automatic HTTPS Rewrites | On | |
| HSTS | On, `max-age=15552000`, no `preload`, no `includeSubDomains` initially | Enable only after §12 G3 passes |

### 5.3 Caching

The bridge's HTML and API must never be cached at the edge.

| Rule | Expression | Action |
|---|---|---|
| API bypass | `starts_with(http.request.uri.path, "/api/")` | Bypass cache |
| Desk bypass | `starts_with(http.request.uri.path, "/app")` | Bypass cache |
| Bridge page bypass | `http.request.uri.path eq "/nvoos"` | Bypass cache |
| Assets | `starts_with(http.request.uri.path, "/assets/")` | Eligible, Edge TTL 1 year, Browser TTL 1 year |

Assets are content-hashed by Vite, so a 1-year TTL is safe; a rebuild changes
the filename.

### 5.4 WAF and rate limiting

Server-side rules already reject the wrong verb and the wrong role (§7.2). The
edge rules exist to absorb noise before it reaches gunicorn.

Custom rules (Free plan allows 5):

```
# 1. Only POST may reach a state-changing bridge method
(http.request.uri.path contains "/api/method/nvoos_bridge.api.chat"
 or http.request.uri.path contains "/api/method/nvoos_bridge.api.test_connection"
 or http.request.uri.path contains "/api/method/nvoos_bridge.api.clear_cache")
and http.request.method ne "POST"
→ Block

# 2. Block obvious secret probing
(http.request.uri.path contains ".env"
 or http.request.uri.path contains ".git"
 or http.request.uri.path contains "wp-config")
→ Block

# 3. Never let a bot challenge break the SPA's XHR
http.request.uri.path contains "/api/method/"
→ Skip: Bot Fight Mode, Browser Integrity Check
```

Rate limiting (Free plan allows 1 rule — put it here):

```
Expression: http.request.uri.path contains "/api/method/"
Characteristics: IP
Requests: 60 per 1 minute
Action: Managed Challenge (then Block at 120/min)
```

This complements, not replaces, **Settings → Rate limit per hour**, which counts
per Frappe user and survives an IP change.

> Plan limits move. Verify the current Free/Pro custom-rule and rate-limit counts
> in the dashboard before depending on a number here.

### 5.5 Headers and features

| Feature | Setting | Why |
|---|---|---|
| Rocket Loader | **Off** | Rewrites `<script>` tags and breaks ES modules; the app is a module bundle |
| Email Address Obfuscation | Off | Mutates HTML |
| Auto Minify | Off (deprecated) | Would double-minify hashed assets |
| Browser Integrity Check | On | Cheap bot filtering |
| Bot Fight Mode | On, **skipped for `/api/method/`** | JS challenges break XHR |
| WebSockets | On | Desk realtime; the bridge does not need it |
| 0-RTT | Off | Replay risk on POST |

Response headers (Transform Rules → Modify Response Header):

```
Content-Security-Policy: default-src 'self';
  script-src 'self';
  style-src 'self' 'unsafe-inline';
  img-src 'self' data:;
  font-src 'self';
  connect-src 'self';
  frame-ancestors 'self';
  base-uri 'none';
  form-action 'self'
X-Content-Type-Options: nosniff
Referrer-Policy: strict-origin-when-cross-origin
Permissions-Policy: camera=(), microphone=(), geolocation=()
```

**Font note.** The kit's stylesheet imports Inter from `fonts.googleapis.com`.
That is why `font-src 'self'` is only valid once Inter is self-hosted. Either
self-host the woff2 files in `frontend/` (recommended — one fewer third party and
a faster first paint), or relax `style-src`/`font-src` to the Google origins.
Do not ship both: pick one and keep the policy tight.

Apply `frame-ancestors 'self'` globally; Desk uses framed views. If you only care
about `/nvoos`, scope a stricter `'none'` rule to that path.

### 5.6 Origin lockdown — pick one

**Option 1 (recommended): Cloudflare Tunnel.** No inbound ports at all.

```sh
cloudflared tunnel login
cloudflared tunnel create bridge
cloudflared tunnel route dns bridge bridge.example.com
```

`/etc/cloudflared/config.yml`:

```yaml
tunnel: bridge
credentials-file: /etc/cloudflared/<tunnel-id>.json
ingress:
  - hostname: bridge.example.com
    service: http://127.0.0.1:8080
  - service: http_status:404
```

```sh
cloudflared service install
systemctl enable --now cloudflared
ufw delete allow 80/tcp && ufw delete allow 443/tcp
```

Then set nginx to listen on `127.0.0.1:8080` only.

**Option 2: Authenticated Origin Pulls (mTLS).**

1. Cloudflare → SSL/TLS → Origin Server → enable **Authenticated Origin Pulls**.
2. Install the Cloudflare client CA on the origin and require it:

```nginx
ssl_client_certificate /etc/ssl/cloudflare-origin-pull-ca.pem;
ssl_verify_client on;
```

3. Restrict the firewall to Cloudflare's published ranges
   (`https://www.cloudflare.com/ips-v4` and `ips-v6`) and refresh them on a timer.

Option 1 is strictly better: nothing to allowlist and no origin IP to leak.

### 5.7 Optional: Cloudflare Access

The bridge has its own authorisation (Frappe roles). Access adds an identity gate
in front of it.

| Scope | Effect | Caveat |
|---|---|---|
| Whole host `bridge.example.com` | Strongest: no request reaches nginx without an Access JWT | Every user needs an IdP account; API clients need a service token |
| Paths `/app`, `/nvoos` only | Convenient: Desk and the bridge page are gated, `/api/method` stays Frappe-authenticated | An attacker can still reach `/api/method` (and gets 403 without a session) |
| Nothing | Frappe session + roles only | Acceptable for a small, known user set |

Start with the path-scoped option; move to whole-host once every user is in the
IdP.

---

## 6. Phase 2 — build the origin stack

### 6.1 Compose

```sh
git clone https://github.com/frappe/frappe_docker /opt/nvoos/compose
cd /opt/nvoos/compose
cp example.env .env
```

`.env` essentials:

```
SITES=bridge.example.com
DB_PASSWORD=<32 random bytes, stored in the password manager>
MARIADB_ROOT_PASSWORD=<32 random bytes>
ADMIN_PASSWORD=<strong, rotated after first login>
FRAPPE_VERSION=version-15
ERPNEXT_VERSION=version-15
```

Bring up:

```sh
docker compose --env-file .env \
  -f compose.yaml \
  -f overrides/compose.mariadb.yaml \
  -f overrides/compose.redis.yaml \
  -f overrides/compose.nginx.yaml up -d
```

Terminate TLS either at Cloudflare with an Origin CA cert mounted into nginx, or
at cloudflared (§5.6 Option 1) with nginx on plain HTTP bound to loopback.

### 6.2 Install the app

The app is a **subdirectory of the monorepo**, so `bench get-app <url>` cannot
find it. Mount the checkout into every container that runs bench code
(`backend`, `queue-short`, `queue-long`, `scheduler`):

```yaml
# docker-compose.override.yml
services:
  backend:
    volumes:
      - /opt/nvoos/src/examples/nvoos-frappe-bridge:/home/frappe/frappe-bench/apps/nvoos_bridge
  queue-short:
    volumes:
      - /opt/nvoos/src/examples/nvoos-frappe-bridge:/home/frappe/frappe-bench/apps/nvoos_bridge
  queue-long:
    volumes:
      - /opt/nvoos/src/examples/nvoos-frappe-bridge:/home/frappe/frappe-bench/apps/nvoos_bridge
  scheduler:
    volumes:
      - /opt/nvoos/src/examples/nvoos-frappe-bridge:/home/frappe/frappe-bench/apps/nvoos_bridge
```

Then, in the backend container:

```sh
cd /home/frappe/frappe-bench
echo "nvoos_bridge" >> sites/apps.txt
pip install -e apps/nvoos_bridge          # required before install-app
bench --site bridge.example.com install-app nvoos_bridge
bench --site bridge.example.com migrate
```

Build the UI:

```sh
cd apps/nvoos_bridge/frontend
npm ci && npm run build                    # needs Node 24
cd /home/frappe/frappe-bench
bench build --app nvoos_bridge
```

The build writes to `nvoos_bridge/public/nvoos_bridge/` (gitignored). The
`/nvoos` page reads `.vite/manifest.json` and degrades to a "not built yet"
message rather than a 500 when the bundle is missing.

### 6.3 Site configuration

```sh
bench --site bridge.example.com set-config host_name https://bridge.example.com
bench --site bridge.example.com set-config disable_signup 1
bench --site bridge.example.com set-config developer_mode 0      # must be off
bench --site bridge.example.com enable-scheduler
```

Reverse-proxy correctness: nginx must forward the scheme Cloudflare saw, or
Frappe will emit `http://` redirects and mark session cookies non-Secure.

```nginx
proxy_set_header X-Forwarded-Proto $http_x_forwarded_proto;
proxy_set_header X-Forwarded-For   $proxy_add_x_forwarded_for;
proxy_set_header Host              $host;
```

Verify: `curl -sI https://bridge.example.com/api/method/ping | grep -i set-cookie`
must show `Secure; HttpOnly; SameSite=Lax`.

### 6.4 Desk configuration

| Setting | Value |
|---|---|
| Nvoos Bridge Settings → Enabled | On |
| Backend | `wordpress` or `laravel` |
| Base URL | HTTPS origin of the NV oOS target, no trailing slash |
| Assistant ID | The assistant every turn uses |
| Credential | Assistant credential; blank keeps the stored value |
| Verify TLS | On |
| Request timeout | **≤ 90 s** (see §6.5) |
| Rate limit per hour | 120 (or your policy) |
| Audit | On; `include content` off |
| Roles | `Nvoos Bridge User` for chat, `Nvoos Bridge Manager` for Settings/Health/Audit |
| 2FA | Required for `Administrator` and every System Manager |

Then **Test connection**. Health is `ok` when `/features` answers and
`endpoint_gaps` is empty.

### 6.5 Cloudflare timeout interaction

Cloudflare's proxy timeout is 100 s (higher on Enterprise). The client's
`request_timeout` is clamped to 120 s by the DocType, so a slow upstream can
produce a **524** at the edge while gunicorn is still waiting.

Set `Request timeout` to **90 s or less**. The bridge surfaces upstream slowness
as `504 upstream_timeout` only when it owns the timeout; a 524 arrives as
`upstream_timeout` too, but with no useful body.

---

## 7. Phase 3 — security controls

### 7.1 Secrets inventory

| Secret | Where it lives | Rotation |
|---|---|---|
| NV oOS credential | `Nvoos Bridge Settings` Password field, encrypted with the site `encryption_key` | Mint new upstream, paste, Test connection, revoke old |
| Frappe `encryption_key` | `sites/<site>/site_config.json` (`chmod 600`) | Requires re-entering every Password field — plan a window |
| DB passwords | `.env` on the origin (600, `deploy` only) | Restart stack after rotate |
| Origin CA private key | `/etc/ssl/private/` (600) | Reissue in Cloudflare, reload nginx |
| Cloudflare API token | Operator machine only, scoped to the zone, never on the origin | 90-day rotation |
| SSH keys | Operator machine + droplet `authorized_keys` | Per-person keys, remove on offboarding |

Never put the NV oOS credential in `.env`, compose, a systemd unit, or a Docker
label. It belongs in the app's Password field, which is the only place the client
reads it from.

### 7.2 Controls already in the app

These are properties of the code, not the deployment; verify them after every
upgrade:

- Seven whitelisted methods; **no guest methods**.
- `chat`, `test_connection`, `clear_cache` are POST-only and CSRF-checked by
  Frappe; a GET returns 403, a POST without the token returns 400.
- `health`, `test_connection`, `clear_cache` require `Nvoos Bridge Manager`;
  `boot`, `features`, `assistants`, `chat` require a bridge role.
- The browser never receives the base URL, tenant id, or credential.
- Upstream error bodies are never echoed; errors are a stable code + sentence.
- Audit rows are written with `ignore_permissions` and no role has write access.
- `ignore_permissions` appears exactly twice (audit, health snapshot).

### 7.3 Origin configuration

- [ ] `developer_mode` absent or `0` — this is what enforces HTTPS on Base URL.
- [ ] `disable_signup 1`; users are provisioned by an admin.
- [ ] No `allow_cors` override.
- [ ] Only 80/443 reachable, and only from Cloudflare (§5.6).
- [ ] Docker daemon not exposed on TCP; `deploy` in `docker` group.
- [ ] MariaDB and Redis published to `127.0.0.1` only (compose overrides).
- [ ] `docker compose ps` shows no host port on `mariadb`, `redis-cache`,
      `redis-queue`.
- [ ] Frappe and ERPNext pinned to a minor version; upgrades are deliberate.

### 7.4 What Cloudflare cannot protect

| Risk | Control |
|---|---|
| An authorised user abusing their role | Least privilege; audit rows; per-user rate limit |
| Origin compromise (credential readable in memory) | Patch cadence; no shell on the host for non-operators |
| Malicious dependency in the SPA | Exact-pinned kit, lockfile committed, `npm ci`, secret grep in `verify.sh` |
| Insider reading the audit table | Read-only DB replica or export-only access |
| DDoS on the NV oOS target itself | Cloudflare in front of NV oOS too, not just the bridge |

---

## 8. Backups and disaster recovery

```sh
# Nightly, 02:15, from the backend container or a bench host
bench --site bridge.example.com backup --with-files
```

Ship offsite to DO Spaces (S3-compatible):

```sh
aws --endpoint-url https://<region>.digitaloceanspaces.com \
    s3 sync /home/frappe/frappe-bench/sites/bridge.example.com/private/backups \
    s3://nvoos-bridge-backups/db/<site>/ --delete
```

| Target | Value |
|---|---|
| RPO | 24 h (nightly), 1 h if you add binlog shipping |
| RTO | 2 h (rebuild droplet from snapshot, restore latest dump) |
| Retention | 30 daily, 12 monthly |
| Encryption | Spaces SSE + client-side `age`/GPG for the credential-bearing dumps |
| Drill | Quarterly restore into a throwaway site; record the elapsed time |

Restore:

```sh
bench --site restore.example.com restore \
  /path/<timestamp>-bridge_example_com-database.sql.gz \
  --with-public-files  /path/<timestamp>-files.tar \
  --with-private-files /path/<timestamp>-private-files.tar
```

A backup you have never restored is a hypothesis, not a backup.

---

## 9. Observability

| Signal | Source | Alert |
|---|---|---|
| Page up | Cloudflare Health Check or DO Uptime on `/api/method/ping` | 2 consecutive failures |
| 5xx rate | Cloudflare analytics | > 1 % over 5 min |
| 524 rate | Cloudflare analytics | Any, sustained 5 min |
| Health snapshot | `bench execute nvoos_bridge.nvoos.health.current_status` or the Health DocType | `down` for 10 min |
| Worker backlog | `bench doctor` / queue length | > 100 for 10 min |
| Disk | DO Monitoring agent | 70 % |
| RAM | DO Monitoring agent | 85 % |
| Audit write failures | `Error Log` where `method like %nvoos%` | Any |

The bridge's own Health DocType is deliberately manager-only; scrape it through
a manager service account or read it in Desk rather than exposing it publicly.

---

## 10. Deployment and rollback

### 10.1 Pipeline

1. CI builds the frontend once (`npm ci && npm run build`) and publishes the
   `public/nvoos_bridge/` artifact.
2. Origin pulls the commit, mounts the artifact, runs:

```sh
bench --site bridge.example.com set-maintenance-mode on
bench --site bridge.example.com migrate
bench build --app nvoos_bridge
bench --site bridge.example.com clear-cache
bench --site bridge.example.com set-maintenance-mode off
```

3. Smoke: `test_connection` → `ok`, one `chat`, one audit row.

### 10.2 Rollback

| Failure | Rollback |
|---|---|
| Bad app release | `git checkout <previous-tag>` in `/opt/nvoos/src`, re-run `bench build`, restart backend |
| Bad migration | Restore the pre-deploy dump into a new site, repoint `host_name`, then swap |
| Bad edge rule | Cloudflare rules are versionable; revert in the dashboard |
| Compromised credential | Rotate upstream first, then the Settings field; revoke the old token |

Keep the previous two release tags on disk; a rollback that needs a fresh clone
is a rollback that happens late.

---

## 11. Rollout plan

| Phase | Scope | Gate |
|---|---|---|
| **P0** Staging | Droplet + compose + fixture target (`node fixtures/nvoos-fixture/server.mjs`) | G1, G2 |
| **P1** Edge | Cloudflare DNS, TLS, WAF, rate limit, cache rules | G2, G3 |
| **P2** Production | Real NV oOS target, roles, 2FA, backups | G4, G5 |
| **P3** Hardening | Tunnel/mTLS, Access, offsite backups, alerting | G6 |
| **P4** Review | Restore drill, credential rotation drill, load sanity | G7 |

---

## 12. Acceptance gates

| Gate | Criterion |
|---|---|
| G1 | Compose stack healthy; `install-app` and `migrate` succeed; roles and three DocTypes present |
| G2 | `/nvoos` renders for a logged-in user; hashed JS/CSS 200; no console errors |
| G3 | TLS mode Full (strict); HSTS off until verified; `Set-Cookie` shows `Secure; HttpOnly`; HTTP redirects to HTTPS |
| G4 | `Test connection` → `ok`; one chat turn; Health `ok`; audit rows for both; no credential in responses, logs or the bundle |
| G5 | Guest GET/POST on every method returns 403; POST without CSRF returns 400; a `Nvoos Bridge User` gets 403 on manager methods |
| G6 | Origin unreachable with the Cloudflare header removed; 80/443 closed (Tunnel) or restricted to Cloudflare ranges; WAF rules fire in log-only first |
| G7 | Restore drill under RTO; credential rotation drill under 15 min; 24 h soak with no 5xx spike |

---

## 13. Cost estimate

| Item | Monthly |
|---|---|
| Droplet 2 vCPU / 4 GB | $24 |
| Spaces (backups) | $5 |
| Snapshots (~20 % of droplet) | ~$5 |
| Cloudflare Free | $0 |
| Cloudflare Pro (optional: managed WAF, more rules) | $20 |
| **Total** | **$34–54** |

---

## 14. Open questions

1. Does the operator team have an IdP for Cloudflare Access, or is local
   Administrator + 2FA acceptable for phase 1?
2. Is Inter self-hosted (tight CSP) or fetched from Google Fonts (looser CSP)?
3. Single site per droplet, or `dns_multitenant` with one site per tenant?
4. Is binlog shipping worth the complexity for a 1 h RPO, or is nightly enough?
5. Who holds the Cloudflare API token, and what is the break-glass path if the
   zone owner is unavailable?
