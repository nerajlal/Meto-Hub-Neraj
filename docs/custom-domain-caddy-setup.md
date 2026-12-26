# Automatic Custom Domain HTTPS (Caddy On-Demand TLS)

This setup replaces host Nginx on `200.234.39.67` with **Caddy On-Demand TLS** so every merchant's custom domain (e.g. `crunchikosnack.in`) works automatically with free Let's Encrypt HTTPS—with **zero terminal commands per customer**.

## How it works
1. Merchant upgrades/is in trial and saves `mybrand.in` in **Admin → Settings → Domain**.
2. Merchant sets DNS at their registrar (GoDaddy / Namecheap / Cloudflare):
   - `A` record `@` → `200.234.39.67`
   - `CNAME` record `www` → `metohub.cloud`
3. When the first visitor opens `https://mybrand.in` (or `https://www.mybrand.in`), Caddy asks Laravel:
   `GET http://127.0.0.1:8892/internal/caddy/allow-domain?token=<secret>&domain=mybrand.in`
4. Laravel verifies:
   - The `token` matches `CADDY_TLS_ASK_SECRET` (or loopback/private request if unset)
   - An active, non-frozen tenant owns that domain (including automatic `www.` ↔ root matching) and has `custom_domain` access (`StoreDomains::canServeTls`)
5. If approved (`200 OK`), Caddy automatically provisions and renews the Let's Encrypt TLS certificate and proxies traffic to Laravel (`127.0.0.1:8892`). Unknown/unassigned domains get `403` and no certificate is ever issued.
6. Requests to `www.mybrand.in` automatically 301-redirect to `mybrand.in` (or vice versa, matching the canonical domain saved by the merchant) in `IdentifyStorefrontTenant`.

## One-time VPS activation
1. Deploy this commit first (`./deploy.sh test --push` then `./deploy.sh prod`).
2. SSH to `root@200.234.39.67` and run the cutover script once:
   ```bash
   bash /srv/apps/metohub-next/current/deploy/caddy/enable-caddy.sh
   ```
   *(Replace `current` with the release directory path if needed, or run directly from `/srv/apps/metohub-next/releases/<sha>/deploy/caddy/enable-caddy.sh`.)*
