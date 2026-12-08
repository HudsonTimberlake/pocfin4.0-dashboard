#!/usr/bin/env bash
#
# Puts the last commit of the dashboard live at dashboard.pocfin.com over SSH, without cPanel
# uploads: builds a zip of the last commit (PHP packages without dev tools, the built CSS and
# JavaScript, no .env, tests or node_modules), uploads it, and on the server switches the dashboard
# to maintenance, swaps in the new public/build, extracts the zip over ~/pocfin-dashboard (.env,
# sessions and logs are kept: the zip has none of them), rebuilds the caches and brings it back.
# The dashboard has no database, so there are no migrations.
#
# Usage:
#   scripts/deploy.sh            build, show what will go live, ask, deploy
#   scripts/deploy.sh --check    only test the connection to the server
#   scripts/deploy.sh --dry-run  build and show what would go live, change nothing
#   scripts/deploy.sh --yes      don't ask "Go ahead?" (Claude, after you said so in chat)
#
# Same server and SSH login as the API: the `pocfin` entry in ~/.ssh/config (key ~/.ssh/pocfin,
# passphrase in the Mac's Keychain). See docs/deploy.md.
set -euo pipefail

SSH_HOST="${DEPLOY_SSH_HOST:-pocfin}"
APP_DIR="pocfin-dashboard"        # on the server, under the home folder
PHP="${DEPLOY_PHP:-/usr/local/bin/php}"   # PHP 8.4 on the server
URL="https://dashboard.pocfin.com"

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="$ROOT/deploy-out"
ZIP="$OUT/pocfin-dashboard.zip"

remote() {
    ssh -o ConnectTimeout=15 -o ServerAliveInterval=15 -o LogLevel=ERROR "$SSH_HOST" "$@"
}

MODE="deploy"
ASK=1
for option in "$@"; do
    case "$option" in
        --check) MODE="check" ;;
        --dry-run) MODE="dry-run" ;;
        --yes) ASK=0 ;;
        *) echo "Unknown option: $option (use --check, --dry-run or --yes)"; exit 1 ;;
    esac
done

# Unlock the key from the Keychain if the agent doesn't hold it yet.
KEY="$HOME/.ssh/pocfin"
fingerprint="$(ssh-keygen -lf "$KEY.pub" 2>/dev/null | awk '{print $2}')"
if [ -n "$fingerprint" ] && ! ssh-add -l 2>/dev/null | grep -qF "$fingerprint"; then
    ssh-add --apple-load-keychain >/dev/null 2>&1 || true
    if ! ssh-add -l 2>/dev/null | grep -qF "$fingerprint"; then
        if [ -t 0 ]; then
            echo "Unlocking the SSH key (only the first time: the Keychain keeps it)…"
            ssh-add --apple-use-keychain "$KEY"
        else
            echo "The SSH key is locked. In Terminal, run once:  ssh-add --apple-use-keychain $KEY"
            exit 1
        fi
    fi
fi

echo "Checking the connection to the server…"
if ! remote "test -f ~/$APP_DIR/.env && test -d ~/$APP_DIR/public && test -x $PHP && command -v unzip >/dev/null"; then
    echo
    echo "Couldn't reach the server, or it's missing something:"
    echo "  - 'Permission denied': run  ssh-add --apple-use-keychain $KEY  and try again."
    echo "  - Otherwise ~/$APP_DIR (with its .env and public/), $PHP or unzip is missing on the server."
    exit 1
fi
remote "cd ~/$APP_DIR && $PHP artisan --version"

if [ "$MODE" = "check" ]; then
    echo "All good: the server is ready for scripts/deploy.sh."
    exit 0
fi

# ---- Warnings about what's about to go live ----
branch="$(git -C "$ROOT" branch --show-current)"
if [ "$branch" != "main" ]; then
    echo
    echo "Note: you're on branch '$branch', not main. Its last commit is what goes live."
fi
if git -C "$ROOT" fetch -q origin main 2>/dev/null; then
    behind="$(git -C "$ROOT" rev-list --count HEAD..origin/main 2>/dev/null || echo 0)"
    if [ "$behind" != "0" ]; then
        echo
        echo "Warning: GitHub's main has $behind commit(s) you don't have here. Putting this live"
        echo "would leave them out. Usually: type n, run  git pull, and run this again."
    fi
fi
if [ -n "$(git -C "$ROOT" status --porcelain --untracked-files=no)" ]; then
    echo
    echo "You have changes that aren't committed. Only the last commit goes live:"
    git -C "$ROOT" status --short --untracked-files=no
fi

# ---- Build the zip from the last commit, in a temporary folder ----
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
APP="$WORK/$APP_DIR"

echo
echo "1/4 Copying the last commit…"
mkdir -p "$APP"
git -C "$ROOT" archive HEAD | tar -x -C "$APP"

echo "2/4 Building the CSS and JavaScript…"
# Reuse this Mac's node_modules when they were installed from the same package-lock.json,
# otherwise install fresh ones (slower, but exactly what the commit asks for).
if [ -d "$ROOT/node_modules" ] && git -C "$ROOT" diff --quiet HEAD -- package-lock.json; then
    ln -s "$ROOT/node_modules" "$APP/node_modules"
else
    (cd "$APP" && npm ci --no-audit --no-fund --loglevel=error)
fi
(cd "$APP" && npm run build --silent >/dev/null)
test -f "$APP/public/build/manifest.json" || { echo "The build made no public/build/manifest.json. Stopped."; exit 1; }

echo "3/4 Installing PHP packages (no dev tools)…"
(cd "$APP" && composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet)

echo "4/4 Zipping…"
# Not needed on the server (and nothing private: .env was never in git).
(cd "$APP" && rm -rf node_modules tests .github phpunit.xml .editorconfig scripts docs \
    AGENTS.md CLAUDE.md .phpunit.result.cache public/hot)
# Storage and cache folders must exist (extracting never empties them).
mkdir -p "$APP"/storage/app/public "$APP"/storage/framework/{cache/data,sessions,views} \
    "$APP"/storage/logs "$APP"/bootstrap/cache
mkdir -p "$OUT"
rm -f "$ZIP"
(cd "$WORK" && zip -rqX "$ZIP" "$APP_DIR" -x '*.DS_Store')

echo
echo "About to put this live at $URL:"
git -C "$ROOT" log -1 --format='  commit %h, %cd: %s' --date=format:'%d %b %Y %H:%M'
echo "  zip $(du -h "$ZIP" | cut -f1)"

if [ "$MODE" = "dry-run" ]; then
    echo "Dry run: nothing was changed on the server (zip left in deploy-out/)."
    exit 0
fi

if [ "$ASK" = 1 ]; then
    read -r -p "Go ahead? [y/N] " answer
    if [ "$answer" != "y" ] && [ "$answer" != "Y" ]; then
        echo "Stopped. Nothing was changed on the server."
        exit 0
    fi
fi

echo "Uploading…"
scp -q -o ConnectTimeout=15 -o LogLevel=ERROR "$ZIP" "$SSH_HOST:~/$APP_DIR.zip"

echo "Updating the server…"
# One SSH session. The dashboard goes into maintenance first and always comes back,
# even when a step fails, so it is never left down.
remote "bash -s" <<REMOTE
set -euo pipefail
APP=~/$APP_DIR
up() { cd "\$APP" && $PHP artisan up >/dev/null 2>&1 || true; }
trap up EXIT

cd "\$APP" && $PHP artisan down --retry=15 >/dev/null
# The built files have new names each build: clear the old ones so they don't pile up.
rm -rf "\$APP/public/build"
cd ~ && unzip -oq "$APP_DIR.zip" && rm -f "$APP_DIR.zip"
cd "\$APP"
# Old caches could hold settings, routes or views from the last version; optimize rebuilds them.
rm -f bootstrap/cache/config.php bootstrap/cache/routes-*.php bootstrap/cache/events.php
$PHP artisan view:clear --no-ansi >/dev/null
chmod -R u+rwX storage bootstrap/cache
$PHP artisan optimize --no-ansi
REMOTE

echo
echo "Live: $URL (commit $(git -C "$ROOT" rev-parse --short HEAD))."
