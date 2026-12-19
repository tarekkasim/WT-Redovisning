#!/bin/sh
set -eu
fail() { printf '%s\n' "WT staging refused to start: $1" >&2; exit 1; }
[ "${WT_STAGE_ONLY:-}" = "1" ] || fail "staging flag missing"
[ "${APP_ENV:-}" = "staging" ] || fail "APP_ENV must be staging"
[ "${APP_DEBUG:-}" = "false" ] || fail "debug must be disabled"
[ "${SESSION_SECURE_COOKIE:-}" = "true" ] || fail "secure session cookies required"
[ -z "${WT_STAGE_MIGRATE_ONLY:-}" ] || fail "migration-only flag in web environment"
[ -n "${APP_KEY:-}" ] || fail "APP_KEY is missing"
case "${APP_URL:-}" in https://*) ;; *) fail "HTTPS APP_URL required";; esac
[ "${DB_CONNECTION:-}" = "pgsql" ] || fail "PostgreSQL required"
[ "${DB_DATABASE:-}" = "wt_redovisning_stage" ] || fail "wrong database"
[ "${DB_USERNAME:-}" = "nonox_app" ] || fail "wrong runtime role"
[ "${DB_MIGRATION_USERNAME:-}" = "nonox_owner" ] || fail "separate owner role required"
[ "${DB_SSLMODE:-}" = "verify-full" ] || fail "verified TLS required"
case "${DB_HOST:-}" in *-pooler.*) fail "direct endpoint required";; *.neon.tech) ;; *) fail "Neon host required";; esac
[ "${DB_HOST:-}" = "${WT_STAGE_DB_HOST:-}" ] || fail "host does not match approved staging endpoint"
[ -z "${DB_URL:-}${DB_MIGRATION_URL:-}${DB_MIGRATION_PASSWORD:-}${DB_MIGRATION_HOST:-}${DB_MIGRATION_PORT:-}${DB_DEMO_URL:-}${DB_DEMO_DATABASE:-}${DB_DEMO_USERNAME:-}${DB_DEMO_PASSWORD:-}" ] || fail "database URL or migration secret present"
[ -n "${DB_PASSWORD:-}" ] || fail "runtime credential missing"
[ "${MAIL_MAILER:-}" = "array" ] || fail "outbound mail must stay disabled"
[ "${QUEUE_CONNECTION:-}" = "sync" ] || fail "separate worker not supported in this preview"
[ "${NONOX_HOSTED:-}" = "false" ] || fail "hosted production mode prohibited"
[ "${SKATTEVERKET_ENVIRONMENT:-}" = "test" ] || fail "authority environment must be test"

php /app/deploy/render/check-stage-db.php
exec apache2-foreground
