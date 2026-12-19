#!/bin/sh
# Run only in a freshly built, trusted staging image, never in the web service.
# The separate owner secret must be injected by the operator at execution time.
set -eu
umask 077
fail() { printf '%s\n' "WT stage migration refused: $1" >&2; exit 1; }
[ "${WT_STAGE_MIGRATE_ONLY:-}" = "1" ] || fail "explicit migration flag required"
[ "${APP_ENV:-}" = "staging" ] && [ "${APP_DEBUG:-}" = "false" ] || fail "incorrect application environment"
[ "${DB_CONNECTION:-}" = "pgsql" ] && [ "${DB_DATABASE:-}" = "wt_redovisning_stage" ] || fail "incorrect database"
[ "${DB_USERNAME:-}" = "nonox_app" ] && [ "${DB_MIGRATION_USERNAME:-}" = "nonox_owner" ] || fail "separate roles required"
[ "${DB_SSLMODE:-}" = "verify-full" ] && [ "${DB_PORT:-5432}" = "5432" ] || fail "verified TLS required"
case "${DB_HOST:-}" in *-pooler.*) fail "direct endpoint required";; *.neon.tech) ;; *) fail "Neon host required";; esac
[ "${DB_HOST:-}" = "${WT_STAGE_DB_HOST:-}" ] || fail "unexpected endpoint"
[ -z "${DB_URL:-}${DB_MIGRATION_URL:-}${DB_MIGRATION_HOST+x}${DB_MIGRATION_PORT+x}${DB_DEMO_URL:-}${DB_DEMO_DATABASE:-}${DB_DEMO_USERNAME:-}${DB_DEMO_PASSWORD:-}" ] || fail "connection overrides forbidden"
[ -n "${DB_MIGRATION_PASSWORD:-}" ] || fail "migration credential missing"
[ "${MAIL_MAILER:-}" = "array" ] && [ "${QUEUE_CONNECTION:-}" = "sync" ] || fail "external mail or queue prohibited"
[ "${NONOX_HOSTED:-}" = "false" ] && [ "${SKATTEVERKET_ENVIRONMENT:-}" = "test" ] || fail "live integrations prohibited"
[ -n "${APP_KEY:-}" ] || fail "temporary application key missing"

export DB_PORT=5432
cd /app
# No cached config or compiled views from any running web instance.
cache="$(mktemp -d)"
trap 'rm -rf "$cache"' EXIT
mkdir -p "$cache/views"
export APP_CONFIG_CACHE="$cache/config.php" APP_SERVICES_CACHE="$cache/services.php"
export APP_PACKAGES_CACHE="$cache/packages.php" APP_EVENTS_CACHE="$cache/events.php"
export APP_ROUTES_CACHE="$cache/routes.php" VIEW_COMPILED_PATH="$cache/views"
export LOG_CHANNEL=stderr CACHE_STORE=array SESSION_DRIVER=array
php /app/deploy/render/check-stage-owner.php
status=0
php artisan migrate --force --database=pgsql_owner || status=$?
grant_status=0
php artisan nonox:db-grants || grant_status=$?
[ "$status" -eq 0 ] || exit "$status"
[ "$grant_status" -eq 0 ] || exit "$grant_status"
php artisan migrate:status --database=pgsql_owner
