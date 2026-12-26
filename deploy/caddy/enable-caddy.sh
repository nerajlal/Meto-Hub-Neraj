#!/usr/bin/env bash
# One-time VPS cutover from Host Nginx to Caddy with On-Demand TLS for custom merchant domains.
# Run on the VPS as root AFTER deploying the application commit that includes /internal/caddy/allow-domain.
set -Eeuo pipefail
[[ $EUID == 0 ]] || { echo 'Run as root on the VPS.'; exit 1; }

HERE=$(cd "$(dirname "$0")" && pwd)
BASE=/srv/apps/metohub-next
LOCK_DIR=/srv/apps/metohub-next-deploy
install -d -m 700 "$LOCK_DIR"
exec 9>"$LOCK_DIR/lock"
flock -n 9 || { echo 'A deployment is running; retry after it finishes.'; exit 1; }

[[ -f "$BASE/shared/app.env" && -d "$BASE/runtime" ]] || { echo 'Production MetoHub installation not found.'; exit 1; }
[[ -f /etc/nginx/metohub-wildcard/fullchain.pem && -f /etc/nginx/metohub-wildcard/privkey.pem ]] || {
    echo 'Wildcard certificate missing at /etc/nginx/metohub-wildcard/. Run wildcard setup first.'; exit 1;
}

# Verify deployed app includes StoreDomains::canServeTls & CaddyDomainController
cd "$BASE/runtime"
docker compose exec -T app php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!class_exists(App\Http\Controllers\CaddyDomainController::class)) {
    fwrite(STDERR, "Deploy the Caddy custom-domain support commit to prod first.\n");
    exit(1);
}
'

# Install Caddy from official repository if not already installed
if ! command -v caddy >/dev/null 2>&1; then
    apt-get update
    apt-get install -y debian-keyring debian-archive-keyring apt-transport-https curl gnupg
    curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/gpg.key' | gpg --dearmor -o /usr/share/keyrings/caddy-stable-archive-keyring.gpg
    curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/debian.deb.txt' | tee /etc/apt/sources.list.d/caddy-stable.list >/dev/null
    apt-get update
    apt-get install -y caddy
fi

# Ensure caddy user can read the wildcard certificate installed by acme.sh
chown root:caddy /etc/nginx/metohub-wildcard
chmod 750 /etc/nginx/metohub-wildcard
chown root:caddy /etc/nginx/metohub-wildcard/fullchain.pem /etc/nginx/metohub-wildcard/privkey.pem
chmod 640 /etc/nginx/metohub-wildcard/fullchain.pem /etc/nginx/metohub-wildcard/privkey.pem

# Backup current Nginx & app.env before making changes
BACKUP=$BASE/caddy-cutover-backup-$(date -u +%Y%m%dT%H%M%SZ)
install -d -m 700 "$BACKUP"
cp -p "$BASE/shared/app.env" "$BACKUP/app.env"
nginx -T > "$BACKUP/nginx.conf" 2>&1 || true
[[ ! -f /etc/caddy/Caddyfile ]] || cp -p /etc/caddy/Caddyfile "$BACKUP/Caddyfile"
chmod 600 "$BACKUP/"*

# Read or generate shared CADDY_TLS_ASK_SECRET
SECRET=$(sed -n 's/^CADDY_TLS_ASK_SECRET=//p' "$BASE/shared/app.env" | head -n 1 || true)
if [[ -z "$SECRET" ]]; then
    SECRET=$(openssl rand -hex 32)
fi

python3 - "$BASE/shared/app.env" "$SECRET" <<'PY'
from pathlib import Path
import sys

p = Path(sys.argv[1])
secret = sys.argv[2]
lines = [
    l for l in p.read_text().splitlines()
    if not l.startswith('CADDY_TLS_ASK_SECRET=') and not l.startswith('STOREFRONT_AUTO_DOMAIN_TLS=')
]
lines.append(f'CADDY_TLS_ASK_SECRET={secret}')
lines.append('STOREFRONT_AUTO_DOMAIN_TLS=true')
p.write_text('\n'.join(lines) + '\n')
PY

# Render Caddyfile and validate syntax before touching Nginx
TMP_CADDY=$(mktemp /tmp/Caddyfile.XXXXXX)
sed "s|__CADDY_ASK_SECRET__|$SECRET|g" "$HERE/Caddyfile.template" > "$TMP_CADDY"
caddy validate --config "$TMP_CADDY" --adapter caddyfile

recover() {
    result=$?
    trap - ERR
    echo "Cutover failed; restoring previous Nginx and environment. Backup: $BACKUP" >&2
    systemctl stop caddy >/dev/null 2>&1 || true
    systemctl disable caddy >/dev/null 2>&1 || true
    cp -p "$BACKUP/app.env" "$BASE/shared/app.env"
    cd "$BASE/runtime" && docker compose --project-name metohub-next-test up -d --no-deps --no-build --pull never --force-recreate app >/dev/null 2>&1 || true
    cd "$BASE/runtime" && docker compose --project-name metohub-next-test up -d --no-deps --no-build --pull never --force-recreate --wait --wait-timeout 180 web >/dev/null 2>&1 || true
    cd "$BASE/runtime" && docker compose --project-name metohub-next-test up -d --no-deps --no-build --pull never --force-recreate worker scheduler >/dev/null 2>&1 || true
    systemctl enable --now nginx >/dev/null 2>&1 || true
    rm -f "$TMP_CADDY"
    exit "$result"
}
trap recover ERR

# Recreate production app AND web containers first (before worker's 300s grace period)
cd "$BASE/runtime"
docker compose --project-name metohub-next-test up -d --no-deps --no-build --pull never --force-recreate app
docker compose --project-name metohub-next-test up -d --no-deps --no-build --pull never --force-recreate --wait --wait-timeout 180 web
docker compose --project-name metohub-next-test up -d --no-deps --no-build --pull never --force-recreate worker scheduler

# Verify allow-domain rejects unauthorized host with 403 and accepts metohub.cloud with 200
ok_code=$(curl -sS --retry 5 --retry-delay 1 -o /dev/null -w '%{http_code}' "http://127.0.0.1:8892/internal/caddy/allow-domain?token=$SECRET&domain=metohub.cloud")
if [[ "$ok_code" != 200 ]]; then
    echo "Expected 200 from allow-domain for metohub.cloud, got $ok_code" >&2
    false
fi
bad_code=$(curl -sS --retry 5 --retry-delay 1 -o /dev/null -w '%{http_code}' "http://127.0.0.1:8892/internal/caddy/allow-domain?token=$SECRET&domain=unconfigured-check.invalid")
if [[ "$bad_code" != 403 ]]; then
    echo "Expected 403 from allow-domain for unknown domain, got $bad_code" >&2
    false
fi

# Record whether legacy Glov upstreams are active before switching Nginx -> Caddy
GLOV_CHECK_DOMAINS=()
if curl -fsS --max-time 3 http://127.0.0.1:8003/ >/dev/null 2>&1; then
    GLOV_CHECK_DOMAINS+=(glovstore.metora.in)
fi
if curl -fsS --max-time 3 http://127.0.0.1:8002/ >/dev/null 2>&1; then
    GLOV_CHECK_DOMAINS+=(test-glovstore.metora.in)
fi

# Install Caddyfile, disable Nginx, and start Caddy
install -m 644 -o root -g root "$TMP_CADDY" /etc/caddy/Caddyfile
rm -f "$TMP_CADDY"
systemctl disable --now nginx
systemctl enable --now caddy

# Update wildcard acme.sh renewal hook so future wildcard renewals reload Caddy instead of Nginx
if [[ -x /opt/metohub-acme/source/acme.sh ]]; then
    /opt/metohub-acme/source/acme.sh --install-cert -d metohub.cloud --ecc \
        --home /opt/metohub-acme/source --config-home /opt/metohub-acme/state --cert-home /opt/metohub-acme/state/certs \
        --key-file /etc/nginx/metohub-wildcard/privkey.pem \
        --fullchain-file /etc/nginx/metohub-wildcard/fullchain.pem \
        --reloadcmd 'caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile && systemctl reload caddy' >/dev/null 2>&1 || true
fi

# Verify HTTPS routing for MetoHub (and any active Glov apps)
for domain in metohub.cloud test.metohub.cloud "${GLOV_CHECK_DOMAINS[@]}"; do
    echo "Verifying https://$domain/"
    curl -fsS --retry 8 --retry-all-errors --retry-delay 2 --max-time 30 --resolve "$domain:443:127.0.0.1" "https://$domain/" >/dev/null
done

# Verify unassigned wildcard still returns 404
wc_code=$(curl -sS --resolve wildcard-check-unassigned.metohub.cloud:443:127.0.0.1 -o /dev/null -w '%{http_code}' https://wildcard-check-unassigned.metohub.cloud/)
if [[ "$wc_code" != 404 ]]; then
    echo "Expected 404 for unassigned wildcard subdomain, got $wc_code" >&2
    false
fi

trap - ERR
echo "Caddy On-Demand TLS is now live. Any active Pro/Enterprise/Trial store custom domain will provision HTTPS automatically. Backup: $BACKUP"
