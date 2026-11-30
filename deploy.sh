#!/usr/bin/env bash
#
# Server deploy:  ./deploy.sh            deploy the latest origin/main
#                 ./deploy.sh <commit>   deploy a given commit or tag (rollback)
#
# Fetches the code, then with the site in maintenance mode: updates the code,
# runs composer install (when composer.lock changed), the migrations, rebuilds
# the Laravel caches, runs npm ci / npm run build (when the front
# end changed), brings the site back up and checks that it answers. If a step
# fails the site stays in maintenance mode, so nobody sees a half-deployed site.
#
# Optional settings (environment variables):
#   PHP_BIN=/opt/alt/php83/usr/bin/php     a PHP 8.3+ CLI (default: `php` when it is 8.3+, else the
#                                          first 8.3+ in /opt/alt (CloudLinux) or /opt/cpanel (cPanel))
#   COMPOSER_BIN="php $HOME/composer.phar" when `composer` is not on PATH
#   DEPLOY_BRANCH=main                     branch to deploy
#   HEALTH_URL=https://example.com         site to check (default: APP_URL)
#   FORCE=1                                redo every step even if nothing changed
#
# Server-only Apache directives (on cPanel: the handler that runs this folder on PHP 8.3 while
# the domain stays on another version) go in .htaccess.local, which is not in git; every deploy
# puts it on top of public/.htaccess.
#
# Output is also appended to storage/logs/deploy.log.

set -Eeuo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BRANCH="${DEPLOY_BRANCH:-main}"
PHP_BIN="${PHP_BIN:-}"
FORCE="${FORCE:-0}"
LOCK_DIR="$APP_DIR/.git/deploy.lock"
WENT_DOWN=0
PREV_COMMIT=""
NEW_COMMIT=""

step() { printf '\n[%s] %s\n' "$(date +%H:%M:%S)" "$*"; }
info() { printf '    %s\n' "$*"; }
fail() { printf '\nERROR: %s\n' "$*" >&2; exit 1; }
yesno() { if [ "$1" = 1 ]; then echo yes; else echo no; fi; }
short() { git rev-parse --short "$1"; }
artisan() { "$PHP_BIN" artisan "$@" --no-ansi; }
php_ok() { command -v "$1" >/dev/null 2>&1 && "$1" -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' 2>/dev/null; }

# True when one of the given paths differs between the live commit and the one being deployed.
changed() { [ "$FORCE" = 1 ] || ! git diff --quiet "$PREV_COMMIT" "$NEW_COMMIT" -- "$@"; }

# Puts .htaccess.local on top of public/.htaccess (git reset has just restored the plain one).
apply_local_htaccess() {
    [ -f .htaccess.local ] || return 0
    { cat .htaccess.local; echo; cat public/.htaccess; } > public/.htaccess.tmp
    mv public/.htaccess.tmp public/.htaccess
}

on_exit() {
    local status=$?
    rmdir "$LOCK_DIR" 2>/dev/null || true
    if [ "$status" -ne 0 ] && [ "$WENT_DOWN" = 1 ]; then
        printf '\nDEPLOY FAILED. The site is still in maintenance mode (visitors see the 503 page).\n'
        printf 'Fix the problem above and run ./deploy.sh again,\n'
        printf 'or go back to the previous code with: ./deploy.sh %s\n' "$(short "$PREV_COMMIT")"
        printf '(%s artisan up brings the site back as it is now.)\n' "$PHP_BIN"
    fi
}

main() {
    cd "$APP_DIR"
    # Also log to storage/logs/deploy.log. The script re-runs itself through tee rather than
    # exec > >(tee ...), because process substitution needs /dev/fd, which Hostinger lacks.
    if [ -z "${DEPLOY_LOGGED:-}" ]; then
        DEPLOY_LOGGED=1 "$BASH" "$APP_DIR/deploy.sh" "$@" 2>&1 | tee -a storage/logs/deploy.log
        exit "${PIPESTATUS[0]}"
    fi
    SECONDS=0

    echo "=============================================================================="
    step "Deploy started in $APP_DIR"

    # --- Checks: nothing touches the live site until these pass -------------------
    [ -f .env ] || fail ".env is missing. Create it from .env.example with the production values."
    git rev-parse --is-inside-work-tree >/dev/null 2>&1 || fail "$APP_DIR is not a git clone."
    # Qwarterz needs PHP 8.3+. The host's default `php` can be older; CloudLinux keeps
    # the other versions in /opt/alt, cPanel's EasyApache in /opt/cpanel.
    if [ -n "$PHP_BIN" ]; then
        php_ok "$PHP_BIN" || fail "PHP 8.3+ is required but $PHP_BIN is not (or is missing). Set PHP_BIN."
    else
        local candidate
        for candidate in php /opt/alt/php8{3,4,5}/usr/bin/php /opt/cpanel/ea-php8{3,4,5}/root/usr/bin/php; do
            if php_ok "$candidate"; then
                PHP_BIN="$candidate"
                break
            fi
        done
        [ -n "$PHP_BIN" ] || fail "No PHP 8.3+ CLI found. Set PHP_BIN to one."
    fi
    info "PHP $("$PHP_BIN" -r 'echo PHP_VERSION;') ($PHP_BIN)"

    mkdir "$LOCK_DIR" 2>/dev/null || fail "Another deploy is running (if not, remove $LOCK_DIR)."
    trap on_exit EXIT
    trap 'printf "\nFailed (line %s): %s\n" "$LINENO" "$BASH_COMMAND" >&2' ERR

    step "Fetching origin"
    git fetch --prune origin
    local target="${1:-origin/$BRANCH}"
    PREV_COMMIT="$(git rev-parse HEAD)"
    NEW_COMMIT="$(git rev-parse --verify --quiet "$target^{commit}")" || fail "Unknown commit, tag or branch: $target"
    local local_changes
    local_changes="$(git status --porcelain --untracked-files=no)"
    if [ -f .htaccess.local ]; then
        # public/.htaccess carries .htaccess.local on top: an expected edit, not one to report.
        local_changes="$(printf '%s\n' "$local_changes" | grep -vx ' M public/.htaccess' || true)"
    fi

    local need_composer=0 need_npm=0 need_build=0
    if changed composer.json composer.lock || [ ! -f vendor/autoload.php ]; then need_composer=1; fi
    if changed package.json package-lock.json || [ ! -d node_modules ]; then need_npm=1; fi
    if [ "$need_npm" = 1 ] || changed resources vite.config.js composer.lock || [ ! -f public/build/manifest.json ]; then
        need_build=1
    fi

    if [ "$NEW_COMMIT" = "$PREV_COMMIT" ] && [ -z "$local_changes" ] && [ "$FORCE" != 1 ] \
        && [ "$need_composer" = 0 ] && [ "$need_build" = 0 ]; then
        info "Already on $(git log -1 --format='%h %s'). Nothing to deploy."
        info "Run FORCE=1 ./deploy.sh to redo every step anyway."
        exit 0
    fi

    if [ "$NEW_COMMIT" = "$PREV_COMMIT" ]; then
        info "Re-deploying $(short "$NEW_COMMIT")"
    elif git merge-base --is-ancestor "$NEW_COMMIT" "$PREV_COMMIT"; then
        info "Rolling back $(short "$PREV_COMMIT") -> $(short "$NEW_COMMIT"). Migrations are NOT rolled back."
    else
        info "Updating $(short "$PREV_COMMIT") -> $(short "$NEW_COMMIT"):"
        git log -n 20 --oneline --no-decorate "$PREV_COMMIT..$NEW_COMMIT" | sed 's/^/      /'
    fi
    if [ -n "$local_changes" ]; then
        info "These server-side edits to tracked files will be discarded:"
        printf '%s\n' "$local_changes" | sed 's/^/      /'
    fi
    info "composer install: $(yesno "$need_composer")   npm ci: $(yesno "$need_npm")   npm run build: $(yesno "$need_build")"

    local composer=()
    if [ "$need_composer" = 1 ]; then
        if [ -n "${COMPOSER_BIN:-}" ]; then
            read -r -a composer <<< "$COMPOSER_BIN"
        elif command -v composer >/dev/null 2>&1; then
            # A composer phar runs with the PHP its shebang finds; use PHP_BIN instead.
            local composer_path first_line=""
            composer_path="$(command -v composer)"
            IFS= read -r first_line < "$composer_path" || true
            case "$first_line" in
                *php*) composer=("$PHP_BIN" "$composer_path") ;;
                *) composer=("$composer_path") ;;
            esac
        elif [ -f "$HOME/composer.phar" ]; then
            composer=("$PHP_BIN" "$HOME/composer.phar")
        elif [ -f /opt/cpanel/composer/bin/composer ]; then
            composer=("$PHP_BIN" /opt/cpanel/composer/bin/composer)
        else
            fail "composer not found. Install it or set COMPOSER_BIN=\"php /path/to/composer.phar\"."
        fi
    fi

    if [ "$need_npm" = 1 ] || [ "$need_build" = 1 ]; then
        # Non-interactive SSH shells do not load nvm by themselves.
        if ! command -v npm >/dev/null 2>&1 && [ -s "$HOME/.nvm/nvm.sh" ]; then
            set +u
            . "$HOME/.nvm/nvm.sh" || true
            set -u
        fi
        command -v npm >/dev/null 2>&1 || fail "npm not found. Node.js 20.19+ or 22.12+ is needed to build the front end."
        node -e 'const [a, b] = process.versions.node.split(".").map(Number);
            process.exit(a > 22 || (a === 22 && b >= 12) || (a === 20 && b >= 19) ? 0 : 1)' \
            || fail "Node.js $(node -v) is too old for Vite; 20.19+ or 22.12+ is needed."
    fi

    # --- From here on the site is in maintenance mode -----------------------------
    # (On the very first deploy there is no vendor/ yet, so artisan cannot run.)
    if [ -f vendor/autoload.php ]; then
        step "Maintenance mode on"
        artisan down --retry=60 --refresh=15
        WENT_DOWN=1
    fi

    step "Updating code to $(short "$NEW_COMMIT")"
    git reset --hard "$NEW_COMMIT"
    apply_local_htaccess

    if [ "$need_composer" = 1 ]; then
        step "composer install"
        COMPOSER_MEMORY_LIMIT=-1 "${composer[@]}" install --no-dev --prefer-dist --optimize-autoloader \
            --no-interaction --no-progress --no-ansi
    fi

    # First deploy on a fresh .env: an app without a key cannot serve any page.
    if ! grep -qE '^APP_KEY=.+' .env; then
        step "Generating APP_KEY"
        artisan key:generate --force
    fi

    step "Running migrations"
    artisan migrate --force

    # With ln instead of artisan storage:link: hosts like Hostinger disable PHP's symlink() and exec().
    if [ ! -e public/storage ]; then
        step "Linking public/storage"
        ln -s "$APP_DIR/storage/app/public" public/storage
    fi

    step "Rebuilding Laravel caches"
    artisan optimize:clear
    # Not `artisan optimize`: with cached routes, Laravel 12 answers 405 on the home page when the
    # app runs in a sub-folder (/qwarterz/public/). Config, events and views are cached; routes aren't.
    artisan config:cache
    artisan event:cache
    artisan view:cache

    if [ "$need_npm" = 1 ]; then
        step "npm ci"
        npm ci --include=dev --no-audit --no-fund
    fi
    if [ "$need_build" = 1 ]; then
        # Runs after view:cache because Tailwind also scans the compiled views in storage/framework/views.
        # Thread caps: shared hosting limits processes per account, and the Rust tools (Vite's
        # Rolldown, Tailwind's engine) and esbuild (Go) otherwise start one thread per CPU of the
        # whole server and crash.
        step "npm run build"
        RAYON_NUM_THREADS=2 TOKIO_WORKER_THREADS=2 GOMAXPROCS=2 UV_THREADPOOL_SIZE=2 npm run build
    fi

    step "Restarting queue workers"
    artisan queue:restart

    step "Maintenance mode off"
    artisan up
    WENT_DOWN=0

    # --- Health check ---------------------------------------------------------------
    step "Checking the site"
    local site_url="${HEALTH_URL:-}"
    if [ -z "$site_url" ]; then
        site_url="$(sed -n 's/^APP_URL=//p' .env | tail -n 1 | tr -d "\"' \r")"
    fi
    site_url="${site_url%/}"

    if ! command -v curl >/dev/null 2>&1; then
        info "curl is not installed; open $site_url in a browser to check."
    elif [ -z "$site_url" ]; then
        info "APP_URL is empty in .env; set it (or HEALTH_URL) so the site can be checked."
    else
        local healthy=1 path code attempt
        for path in /up /; do
            for attempt in 1 2 3; do
                code="$(curl -sS -L -o /dev/null -w '%{http_code}' --max-time 30 "$site_url$path" 2>/dev/null || true)"
                [ "$code" = 200 ] && break
                [ "$attempt" = 3 ] || sleep 5
            done
            if [ "$code" = 200 ]; then
                info "OK    $code  $site_url$path"
            else
                info "FAIL  $code  $site_url$path"
                healthy=0
            fi
        done

        if [ "$healthy" = 0 ]; then
            local log
            log="$(ls -t storage/logs/laravel*.log 2>/dev/null | head -n 1 || true)"
            if [ -n "$log" ]; then
                printf '\nLast lines of %s:\n' "$log"
                tail -n 40 "$log"
            fi
            fail "The site is up but did not answer with 200. To go back run: ./deploy.sh $(short "$PREV_COMMIT")"
        fi
    fi

    step "Deployed $(git log -1 --format='%h %s') in ${SECONDS}s"
}

# Inside a function so bash has read the whole script before git reset replaces this file.
main "$@"
exit
