#!/bin/bash
# Publish cron and logrotate configs and ensure log destinations are ready.
# Must be run as root: sudo scripts/publish-artifacts.sh

set -euo pipefail

REPO_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
LOG_DIR="$REPO_ROOT/logs"
LOG_USER="redrover"
CRON_DEST="/etc/cron.d/utility-app"
LOGROTATE_DEST="/etc/logrotate.d/utility-app"

if [[ $EUID -ne 0 ]]; then
    echo "Error: must be run as root (use sudo $0)" >&2
    exit 1
fi

# Debian's cron ignores every job in a cron.d file whose last line has no
# newline, and says so only in its own log.
if [[ -n "$(tail -c1 "$REPO_ROOT/artifacts/cron.tab")" ]]; then
    echo "Error: artifacts/cron.tab must end in a newline" >&2
    exit 1
fi

# ── Log directory ─────────────────────────────────────────────────────────────

if [[ ! -d "$LOG_DIR" ]]; then
    mkdir -p "$LOG_DIR"
    echo "Created $LOG_DIR"
fi

chown "$LOG_USER:$LOG_USER" "$LOG_DIR"
chmod 755 "$LOG_DIR"

for log in sync-products.log sync-paid-orders.log sync-products-full.log score-vips.log sync-print-route.log sync-disputes.log fulfill-shippo-labels.log; do
    touch "$LOG_DIR/$log"
    chown "$LOG_USER:$LOG_USER" "$LOG_DIR/$log"
    chmod 640 "$LOG_DIR/$log"
done

echo "Log directory $LOG_DIR is ready (owner: $LOG_USER)"

# ── cron.d ────────────────────────────────────────────────────────────────────

install -o root -g root -m 644 "$REPO_ROOT/artifacts/cron.tab" "$CRON_DEST"
echo "Installed $CRON_DEST"

# ── logrotate.d ───────────────────────────────────────────────────────────────

install -o root -g root -m 644 "$REPO_ROOT/artifacts/logrotate.conf" "$LOGROTATE_DEST"
echo "Installed $LOGROTATE_DEST"

# ── nginx config ─────────────────────────────────────────────────────────────

NGINX_DEST="/home/redrover/environments/php84/servers/utility.decantalize.com.conf"

install -o "$LOG_USER" -g "$LOG_USER" -m 644 "$REPO_ROOT/artifacts/nginx.conf" "$NGINX_DEST"
echo "Installed $NGINX_DEST"

sudo -u "$LOG_USER" /home/redrover/bin/rsa php84
echo "Sent SIGHUP to php84 nginx (config reload)"

echo "Done."
