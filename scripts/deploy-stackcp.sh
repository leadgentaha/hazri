#!/usr/bin/env bash
# Deploy Hazri to StackCP (hr.tahafaisal.me). Run from the project folder on the Mac:
#   PHP84=/full/path/to/php8.4 scripts/deploy-stackcp.sh                 # normal release
#   PHP84=/full/path/to/php8.4 scripts/deploy-stackcp.sh --first-install # very first time only
#   scripts/deploy-stackcp.sh --find-php                                 # list PHP builds on the server
# PHP84 is the full path of PHP 8.4 shown in StackCP's SSH login message.
# Plain `php` on StackCP is an 8.3 system build and cannot run this release.
set -euo pipefail

HOST="${HOST:-unimore.pk@ssh.gb.stackcp.com}"
REMOTE_DIR="${REMOTE_DIR:-hazri}"
MODE="${1:-release}"

if [[ "$MODE" == "--find-php" ]]; then
    ssh "$HOST" 'for p in /usr/bin/php* /usr/local/bin/php* /opt/*/bin/php* /usr/local/php*/bin/php; do [ -x "$p" ] && echo "$p  $("$p" -r "echo PHP_VERSION;" 2>/dev/null)"; done 2>/dev/null | sort -u'
    exit 0
fi

: "${PHP84:?Set PHP84 to the server path of PHP 8.4 (run scripts/deploy-stackcp.sh --find-php)}"

if [[ -n "$(git status --porcelain)" ]]; then
    echo "Commit or stash your changes first: the release is built from the last commit." >&2
    exit 1
fi

echo "==> Checking the server's PHP"
ssh "$HOST" "\"$PHP84\" -r 'exit(version_compare(PHP_VERSION, \"8.4.1\", \">=\") ? 0 : 1);'" \
    || { echo "PHP84 on the server is not 8.4.1 or newer." >&2; exit 1; }

echo "==> Running tests locally"
php artisan test

BUILD="$(mktemp -d)"
chmod 755 "$BUILD"
trap 'rm -rf "$BUILD"' EXIT
echo "==> Building release $(git rev-parse --short HEAD) in $BUILD"
git archive HEAD | tar -x -C "$BUILD"
( cd "$BUILD" \
    && composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --quiet \
    && npm ci --silent && npm run build --silent \
    && rm -rf node_modules tests .claude "Claude outputs" \
    && git -C "$OLDPWD" rev-parse HEAD > REVISION )

echo "==> Uploading to $HOST:$REMOTE_DIR"
ssh "$HOST" "mkdir -p $REMOTE_DIR"
if [[ "$MODE" != "--first-install" ]]; then
    ssh "$HOST" "cd $REMOTE_DIR && [ -f .env ] && \"$PHP84\" artisan down --retry=60 || true"
fi
rsync -az --delete \
    --exclude='/.env' \
    --exclude='/storage/app/' \
    --exclude='/storage/logs/' \
    --exclude='/storage/framework/sessions/' \
    --exclude='/storage/framework/cache/' \
    --exclude='/database/*.sqlite' \
    "$BUILD"/ "$HOST:$REMOTE_DIR/"
ssh "$HOST" "cd $REMOTE_DIR && chmod 755 . public && chmod 644 public/.htaccess && mkdir -p storage/app/private storage/logs storage/framework/{sessions,cache/data,views} bootstrap/cache && chmod -R u+rwX,go-rwx storage bootstrap/cache"

if ! ssh "$HOST" "test -f $REMOTE_DIR/.env"; then
    echo "No .env on the server yet. Create ~/$REMOTE_DIR/.env from the template in deployment.md," >&2
    echo "run chmod 600 on it, then run this script again with --first-install." >&2
    exit 1
fi

if [[ "$MODE" == "--first-install" ]]; then
    echo "==> First install"
    ssh "$HOST" "cd $REMOTE_DIR && grep -q '^APP_KEY=base64:' .env || \"$PHP84\" artisan key:generate --force"
    ssh "$HOST" "cd $REMOTE_DIR && \"$PHP84\" artisan migrate --force && \"$PHP84\" artisan db:seed --force"
    ssh -t "$HOST" "cd $REMOTE_DIR && \"$PHP84\" artisan hazri:admin"
else
    ssh "$HOST" "cd $REMOTE_DIR && \"$PHP84\" artisan migrate --force"
fi
ssh "$HOST" "cd $REMOTE_DIR && \"$PHP84\" artisan optimize && \"$PHP84\" artisan up"

echo "==> Done. Check https://hr.tahafaisal.me/up and sign in."
echo "    Download a backup from StackCP (Backup / Restore) and keep it off the server."
