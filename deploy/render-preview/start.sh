#!/bin/sh
set -eu
fail() { printf '%s\n' "WT disposable preview refused: $1" >&2; exit 1; }
[ "${WT_DISPOSABLE_PREVIEW:-}" = "1" ] || fail "explicit disposable preview consent required"
[ "${APP_ENV:-}" = staging ] || fail "staging environment required"
[ "${APP_DEBUG:-}" = false ] || fail "debug disabled required"
WT_PREVIEW_ACCESS="${WT_PREVIEW_ACCESS:-}"
[ "${#WT_PREVIEW_ACCESS}" -ge 16 ] || fail "preview access password must have at least 16 characters"
[ -z "${DB_URL:-}${DB_HOST:-}${DB_PASSWORD:-}${DB_MIGRATION_URL:-}${DB_MIGRATION_PASSWORD:-}${DB_DEMO_URL:-}${DB_DEMO_PASSWORD:-}" ] || fail "external database configuration is forbidden"
export APP_URL="${RENDER_EXTERNAL_URL:-${APP_URL:-}}"
case "$APP_URL" in https://*) ;; *) fail "HTTPS app URL required";; esac

# The only persistent authority is the container itself. The web role has no owner credentials.
printf '%s\n' "$WT_PREVIEW_ACCESS" | htpasswd -B -i -c /run/wt-preview.htpasswd preview >/dev/null
chown root:www-data /run/wt-preview.htpasswd
chmod 0640 /run/wt-preview.htpasswd
unset WT_PREVIEW_ACCESS
export APP_KEY="$(php -r 'echo "base64:".base64_encode(random_bytes(32));')"
export SESSION_SECURE_COOKIE=true SESSION_DRIVER=file CACHE_STORE=file MAIL_MAILER=array QUEUE_CONNECTION=sync
export NONOX_HOSTED=false SKATTEVERKET_ENVIRONMENT=test WT_BRAND_NAME='WT Redovisning' WT_PREVIEW_LANDING=false
export NONOX_DEMO_MAX_LIVE=3 NONOX_DEMO_MAX_BUILDING=1 NONOX_DEMO_HOURS=2 NONOX_DEMO_QUEUE=sync
export DB_CONNECTION=pgsql DB_HOST=/run/wt-preview-pg DB_PORT=5432 DB_DATABASE=nonox_demo_render
export DB_USERNAME=nonox_app DB_PASSWORD='' DB_SSLMODE=disable
export DB_MIGRATION_HOST=/run/wt-preview-pg DB_MIGRATION_USERNAME=nonox_owner
export DB_DEMO_DATABASE=nonox_demo_render_demo DB_DEMO_USERNAME=nonox_demo DB_DEMO_PASSWORD=''
export PGTZ=UTC

# A brand-new local cluster on each container boot; no existing data is dropped or attached.
# No TCP listener and no password authentication, including for its owner.
pgbin=/usr/lib/postgresql/17/bin
pgdata=$(mktemp -d /tmp/wt-preview-pg.XXXXXX)
chown postgres:postgres "$pgdata"
install -d -o postgres -g postgres -m 0755 "$DB_HOST"
runuser -u postgres -- "$pgbin/initdb" -D "$pgdata" --auth-local=peer --auth-host=reject --encoding=UTF8 --locale=C >/dev/null
cat > "$pgdata/pg_hba.conf" <<'HBA'
local all                     postgres       peer
local nonox_demo_render       nonox_owner    peer
local nonox_demo_render       nonox_app      peer map=wtweb
local nonox_demo_render_demo  nonox_demo     peer map=wtweb
local all                     all            reject
HBA
cat > "$pgdata/pg_ident.conf" <<'IDENT'
wtweb www-data nonox_app
wtweb www-data nonox_demo
IDENT
runuser -u postgres -- "$pgbin/pg_ctl" -D "$pgdata" -l "$pgdata/server.log" -o "-c listen_addresses='' -c unix_socket_directories=$DB_HOST -c shared_buffers=32MB -c max_connections=20 -c max_locks_per_transaction=256 -c timezone=UTC" -w start >/dev/null
psql_admin() { runuser -u postgres -- psql -X -v ON_ERROR_STOP=1 -h "$DB_HOST" -p "$DB_PORT" "$@"; }
psql_admin -d postgres <<'SQL'
CREATE ROLE nonox_owner LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS;
CREATE ROLE nonox_app LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS;
CREATE ROLE nonox_readonly NOLOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS;
CREATE ROLE nonox_demo LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS;
CREATE DATABASE nonox_demo_render OWNER nonox_owner;
CREATE DATABASE nonox_demo_render_demo OWNER nonox_demo;
REVOKE CONNECT ON DATABASE nonox_demo_render, nonox_demo_render_demo FROM PUBLIC;
SQL
psql_admin -d "$DB_DATABASE" -f /app/database/roles/roles.sql

# Migrations run before a network listener exists, with a different Unix user for the main schema.
# Never load view/config cache writable by the web process into this owner invocation.
owner_cache=$(mktemp -d /tmp/wt-owner-cache.XXXXXX)
chown nonox_owner:nonox_owner "$owner_cache"
runuser -u nonox_owner -- env DB_DATABASE=nonox_demo_render DB_USERNAME=nonox_owner CACHE_STORE=array \
    APP_CONFIG_CACHE="$owner_cache/config.php" APP_SERVICES_CACHE="$owner_cache/services.php" \
    APP_PACKAGES_CACHE="$owner_cache/packages.php" APP_EVENTS_CACHE="$owner_cache/events.php" \
    APP_ROUTES_CACHE="$owner_cache/routes.php" VIEW_COMPILED_PATH="$owner_cache" \
    php artisan migrate --force --database=pgsql_owner
psql_admin -d "$DB_DATABASE" -f /app/database/roles/grants.sql
runuser -u www-data -- env DB_DATABASE=nonox_demo_render php artisan migrate --force --database=demo

# Owner has approved disposable, fictional demo data only. Registration and waiting list stay off.
psql_admin -d "$DB_DATABASE" <<'SQL'
INSERT INTO instance_settings (key, value, created_at, updated_at) VALUES
 ('demo.enabled', 'true', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
 ('registration.open', 'false', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
 ('waitlist.open', 'false', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
 ON CONFLICT (key) DO UPDATE SET value=EXCLUDED.value, updated_at=EXCLUDED.updated_at;
SQL

# Check the actual runtime permissions, not just the existence of role names.
result=$(runuser -u www-data -- psql -X -Atq -v ON_ERROR_STOP=1 -h "$DB_HOST" -p "$DB_PORT" -U nonox_app -d "$DB_DATABASE" <<'SQL'
SELECT current_user='nonox_app' AND current_database()='nonox_demo_render'
 AND NOT (rolsuper OR rolcreatedb OR rolcreaterole OR rolreplication OR rolbypassrls)
 AND NOT pg_has_role(current_user,'nonox_owner','MEMBER')
 AND NOT has_schema_privilege(current_user,'public','CREATE')
 AND NOT has_database_privilege(current_user,current_database(),'TEMP')
 AND NOT has_database_privilege('nonox_demo',current_database(),'CONNECT')
 AND NOT has_function_privilege(current_user,'pg_catalog.lo_create(oid)','EXECUTE')
 AND NOT has_function_privilege(current_user,'pg_catalog.lo_creat(integer)','EXECUTE')
 AND NOT has_function_privilege(current_user,'pg_catalog.lo_from_bytea(oid,bytea)','EXECUTE')
 AND NOT has_function_privilege(current_user,'pg_catalog.lo_import(text)','EXECUTE')
 AND NOT has_function_privilege(current_user,'pg_catalog.lo_import(text,oid)','EXECUTE')
 AND NOT has_table_privilege(current_user,'public.audit_logs','UPDATE')
 AND NOT EXISTS (SELECT 1 FROM pg_tables WHERE schemaname='public' AND tableowner=current_user)
 FROM pg_roles WHERE rolname=current_user;
SQL
)
[ "$result" = t ] || fail "runtime role or data boundary failed"
# Reject accidental owner login from the web Unix account.
if runuser -u www-data -- psql -X -Atq -h "$DB_HOST" -U nonox_owner -d "$DB_DATABASE" -c 'SELECT 1' >/dev/null 2>&1; then
    fail "web process can authenticate as owner"
fi
printf '%s\n' "WT disposable demo initialized; local database role checks passed."
exec apache2-foreground
