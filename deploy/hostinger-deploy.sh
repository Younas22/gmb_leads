#!/bin/bash
# CustomerNearMe auto-deploy: GitHub main -> public_html. Run by cron every minute.
# - First run: turns public_html into a git checkout (keeps the "old" folder untouched),
#   copies .env and uploaded files from old/, installs Composer packages, runs migrations.
# - Later runs: deploys only when GitHub has a new commit on main.
# Never deletes untracked files: .env, vendor/, storage files, uploads and old/ stay.

APP_DIR="${APP_DIR:-/home/u893537286/domains/customernearme.com/public_html}"
REPO="${REPO:-https://github.com/Younas22/gmb_leads.git}"
BRANCH="${BRANCH:-main}"
BASE="$(dirname "$APP_DIR")"
LOCK="$BASE/deploy.lock"
# Under cron (no terminal) write everything to deploy.log ourselves
[ -t 1 ] || exec >> "$BASE/deploy.log" 2>&1
PHP="${PHP:-/usr/bin/php}"
[ -x "$PHP" ] || PHP="$(command -v php)"
export COMPOSER_HOME="${COMPOSER_HOME:-$BASE/.composer}"
export HOME="${HOME:-$BASE}"

SKIP_COMPOSER=0
log() { echo "[$(date '+%Y-%m-%d %H:%M:%S')] $*"; }

# One deploy at a time
if command -v flock >/dev/null 2>&1; then
    exec 9>"$LOCK"
    flock -n 9 || exit 0
else
    # No flock: a lock folder (removed when the script ends; a stale one older than 30 min is ignored)
    if ! mkdir "$LOCK.d" 2>/dev/null; then
        [ -n "$(find "$LOCK.d" -maxdepth 0 -mmin +30 2>/dev/null)" ] || exit 0
    fi
    trap 'rmdir "$LOCK.d" 2>/dev/null' EXIT
fi

cd "$APP_DIR" || { log "ERROR: $APP_DIR not found"; exit 1; }

composer_cmd() {
    if command -v composer >/dev/null 2>&1; then
        composer "$@"
    elif command -v composer2 >/dev/null 2>&1; then
        composer2 "$@"
    else
        if [ ! -f "$BASE/composer.phar" ]; then
            log "Downloading composer.phar"
            "$PHP" -r "copy('https://getcomposer.org/download/latest-stable/composer.phar', '$BASE/composer.phar');" || return 1
        fi
        "$PHP" "$BASE/composer.phar" "$@"
    fi
}

after_update() {
    # $1 = previous commit ("" on first deploy)
    if [ "$SKIP_COMPOSER" = 1 ]; then
        log "vendor/ from old/ matches composer.lock: composer install skipped"
        "$PHP" artisan package:discover --ansi 2>&1 | tail -2
    elif [ ! -f vendor/autoload.php ] || [ -z "$1" ] || ! git diff --quiet "$1" HEAD -- composer.lock composer.json; then
        log "composer install"
        if ! composer_cmd install --no-dev --optimize-autoloader --no-interaction --no-progress > "$BASE/composer-last.log" 2>&1; then
            tail -5 "$BASE/composer-last.log"
            if [ -f vendor/autoload.php ]; then
                log "WARNING: composer install failed; keeping the existing vendor/ (see composer-last.log)"
            else
                log "ERROR: composer install failed and there is no vendor/ (see composer-last.log)"
                return 1
            fi
        fi
    fi
    mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
    "$PHP" artisan migrate --force --no-interaction 2>&1 | tail -15
    "$PHP" artisan optimize:clear 2>&1 | tail -3
    return 0
}

# ── First deploy ─────────────────────────────────────────────────────────
if [ ! -d .git ]; then
    log "First deploy into $APP_DIR (PHP: $("$PHP" -r 'echo PHP_VERSION;'))"
    git init -q
    git remote add origin "$REPO"
    printf '/old/\n' >> .git/info/exclude
    git fetch -q --depth 50 origin "$BRANCH" || { log "ERROR: git fetch failed"; rm -rf .git; exit 1; }
    git checkout -q -f -B "$BRANCH" "origin/$BRANCH" || { log "ERROR: checkout failed"; exit 1; }

    if [ -d old ]; then
        [ -f .env ] || { cp -p old/.env .env && log "Copied .env from old/"; }
        # Uploaded / generated files that are not in git (no-clobber: files from git win)
        [ -d old/storage/app ] && cp -rn old/storage/app/. storage/app/ 2>/dev/null && log "Copied storage/app from old/"
        [ -d old/public ] && cp -rn old/public/. public/ 2>/dev/null && log "Copied untracked public files from old/"
        # Same composer.lock as the old deploy: start from its vendor/, composer then only checks it
        if [ ! -d vendor ] && [ -f old/vendor/autoload.php ]; then
            cp -a${CP_LINK:+l} old/vendor vendor && log "Copied vendor/ from old/"
            cmp -s composer.lock old/composer.lock && SKIP_COMPOSER=1
        fi
    fi
    [ -f .env ] || log "WARNING: no .env file; the site will not work until one is added"

    after_update "" && log "First deploy done: $(git log -1 --format='%h %s')"
    exit 0
fi

# ── Later deploys: only when main has moved ─────────────────────────────
git fetch -q origin "$BRANCH" || { log "ERROR: git fetch failed"; exit 1; }
LOCAL="$(git rev-parse HEAD)"
REMOTE="$(git rev-parse "origin/$BRANCH")"
[ "$LOCAL" = "$REMOTE" ] && exit 0

log "Deploying $(git log -1 --format='%h %s' "$REMOTE")"
"$PHP" artisan down --retry=15 >/dev/null 2>&1
git reset -q --hard "$REMOTE"
# New code with old caches (routes/config/views) breaks pages: clear them at once
"$PHP" artisan optimize:clear >/dev/null 2>&1
after_update "$LOCAL"
"$PHP" artisan up >/dev/null 2>&1
log "Deploy done: $(git log -1 --format='%h %s')"
