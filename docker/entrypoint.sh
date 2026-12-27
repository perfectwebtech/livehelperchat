#!/bin/sh
# Container entrypoint for Live Helper Chat.
#
#  1. keeps settings/settings.ini.php on the persistent data volume
#  2. waits for the database
#  3. installs on first boot when LHC_ADMIN_PASSWORD is provided
#  4. applies the bundled database schema (LHC_AUTO_MIGRATE=1, the default)
#  5. runs the given command (apache2-foreground, or docker/scheduler.sh)
set -eu

APP_DIR="${LHC_APP_DIR:-/var/www/html}"
TOOLS_DIR="${LHC_TOOLS_DIR:-/opt/lhc}"
DATA_DIR="${LHC_DATA_DIR:-/data}"
cd "$APP_DIR"

log() { echo "[lhc-entrypoint] $*"; }

# 1. persistent settings file -------------------------------------------------
mkdir -p "$DATA_DIR/settings"
if [ ! -L settings/settings.ini.php ]; then
    if [ -f settings/settings.ini.php ] && [ ! -f "$DATA_DIR/settings/settings.ini.php" ]; then
        mv settings/settings.ini.php "$DATA_DIR/settings/settings.ini.php"
    fi
    rm -f settings/settings.ini.php
    ln -s "$DATA_DIR/settings/settings.ini.php" settings/settings.ini.php
fi

# 1b. refuse the placeholder secrets from .env.example ---------------------------
# A forgotten "change-me-..." value would otherwise become the live admin or
# database password, or a guessable secret for autologin and password links.
check_secret() {
    name="$1"; min="$2"
    value="$(printenv "$name" || true)"
    [ -n "$value" ] || return 0
    case "$value" in
        change-me*) log "ERROR: $name still has the placeholder value from .env.example; set a real value"; exit 1 ;;
    esac
    if [ "${#value}" -lt "$min" ]; then
        log "ERROR: $name must be at least $min characters (generate one with: openssl rand -hex 40)"
        exit 1
    fi
}
if [ "${LHC_ALLOW_PLACEHOLDER_SECRETS:-0}" != "1" ]; then
    check_secret LHC_SECRET_HASH 32
    check_secret LHC_ADMIN_PASSWORD 1
    check_secret LHC_DB_PASSWORD 1
    check_secret MARIADB_ROOT_PASSWORD 1
fi

# 2. database reachable? -------------------------------------------------------
if [ -n "${LHC_DB_HOST:-}" ]; then
    log "waiting for database ${LHC_DB_HOST}:${LHC_DB_PORT:-3306}"
    php -r '
        $env = function ($n, $d = "") { $v = getenv($n); if ($v === false && ($f = getenv($n . "_FILE")) && is_readable($f)) { $v = rtrim(file_get_contents($f), "\r\n"); } return $v === false ? $d : $v; };
        $dsn = "mysql:host=" . $env("LHC_DB_HOST") . ";port=" . $env("LHC_DB_PORT", "3306");
        for ($i = 0; $i < 60; $i++) {
            try { new PDO($dsn, $env("LHC_DB_USER"), $env("LHC_DB_PASSWORD")); exit(0); } catch (Exception $e) { sleep(2); }
        }
        fwrite(STDERR, "database not reachable: " . $e->getMessage() . "\n"); exit(1);
    '
fi

# Data files shipped in the image (GeoIP database) live under var/, which is a
# volume: refresh them from the image so an upgrade does not leave old copies.
if [ -d "$TOOLS_DIR/var-dist/external" ]; then
    mkdir -p var/external
    cp -a "$TOOLS_DIR/var-dist/external/." var/external/
fi

# Writable for www-data (owner and group): the installer also checks the group bits.
fix_permissions() {
    chown -R www-data:www-data cache var "$DATA_DIR" 2>/dev/null || true
    chmod -R ug+rwX cache var "$DATA_DIR" 2>/dev/null || true
    chown www-data:www-data settings 2>/dev/null || true
    chmod ug+rwX settings 2>/dev/null || true
}
fix_permissions

is_installed() {
    php -r '$c = @include "settings/settings.ini.php"; exit(is_array($c) && !empty($c["settings"]["site"]["installed"]) ? 0 : 1);'
}

ROLE="${LHC_ROLE:-web}"

# Only the web container installs and migrates; other roles wait for it.
if [ "$ROLE" != "web" ]; then
    until is_installed; do
        log "role=$ROLE waiting for the web container to finish installation"
        sleep 5
    done
fi

# 3. first boot install --------------------------------------------------------
if [ "$ROLE" = "web" ] && ! is_installed; then
    if [ -n "${LHC_ADMIN_PASSWORD:-}${LHC_ADMIN_PASSWORD_FILE:-}" ] && [ "${LHC_SKIP_INSTALL:-0}" != "1" ]; then
        # Tables but no "installed" flag: an earlier first boot was interrupted
        # (container killed, out of memory). Installing again would fail on
        # "table exists" in a restart loop, so stop with instructions instead.
        if [ -n "${LHC_DB_HOST:-}" ] && php -r '
            $env = function ($n, $d = "") { $v = getenv($n); if ($v === false && ($f = getenv($n . "_FILE")) && is_readable($f)) { $v = rtrim(file_get_contents($f), "\r\n"); } return $v === false ? $d : $v; };
            try {
                $db = new PDO("mysql:host=" . $env("LHC_DB_HOST") . ";port=" . $env("LHC_DB_PORT", "3306") . ";dbname=" . $env("LHC_DB_DATABASE"), $env("LHC_DB_USER"), $env("LHC_DB_PASSWORD"));
                exit($db->query("SHOW TABLES LIKE \"lh_users\"")->fetchColumn() ? 0 : 1);
            } catch (Exception $e) { exit(1); }
        '; then
            log "ERROR: the database already has Live Helper Chat tables but this installation is not marked as installed."
            log "An earlier first-boot install was probably interrupted. Either restore a backup (deploy/restore.sh),"
            log "or, if this is a new server with no data, empty the database and start again:"
            log "  docker compose down -v && docker compose up -d"
            exit 1
        fi
        log "not installed yet, installing from environment"
        php "$TOOLS_DIR/install-from-env.php"
    else
        log "not installed yet; open /index.php/install/install or set LHC_ADMIN_PASSWORD for an automatic install"
    fi
fi

# 4. schema migrations ---------------------------------------------------------
if [ "$ROLE" = "web" ] && is_installed && [ "${LHC_AUTO_MIGRATE:-1}" = "1" ]; then
    log "applying bundled database schema"
    php cli/update-db.php || log "schema update reported errors (see above); continuing"
fi

# Files created above as root must stay writable for Apache.
fix_permissions

exec "$@"
