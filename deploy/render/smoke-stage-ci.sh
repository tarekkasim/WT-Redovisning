#!/usr/bin/env bash
# Synthetic smoke test only: isolated, disposable PostgreSQL with a locally
# generated TLS certificate, no external database, real credentials or services.
set -euo pipefail
umask 077
tls_dir="$(mktemp -d)"
network=wt-stage-ci
db=wt-stage-ci-db
web=wt-stage-ci-web
host=wt-ci-only.neon.tech
db_name=wt_redovisning_stage
cleanup() {
  docker rm -f "$web" "$db" >/dev/null 2>&1 || true
  docker network rm "$network" >/dev/null 2>&1 || true
  rm -rf "$tls_dir"
}
trap cleanup EXIT
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj "/CN=$host" \
  -addext "subjectAltName=DNS:$host" -addext 'basicConstraints=critical,CA:TRUE' \
  -keyout "$tls_dir/server.key" -out "$tls_dir/server.crt" >/dev/null 2>&1
chmod 755 "$tls_dir"
chmod 644 "$tls_dir/server.crt"
# The image's actual PostgreSQL user owns the test server key.
docker pull postgres:18
docker run --rm -v "$tls_dir:/tls" --entrypoint sh postgres:18 \
  -c 'chown postgres:postgres /tls/server.key && chmod 600 /tls/server.key'
docker network create --internal "$network"
docker run -d --name "$db" --network "$network" --network-alias "$host" \
  -e POSTGRES_PASSWORD=synthetic-ci-admin -e POSTGRES_DB="$db_name" \
  -v "$tls_dir:/tls:ro" postgres:18 \
  -c ssl=on -c ssl_cert_file=/tls/server.crt -c ssl_key_file=/tls/server.key
ready=false
for attempt in {1..60}; do
  if docker exec "$db" pg_isready -h 127.0.0.1 -U postgres -d "$db_name" >/dev/null 2>&1; then
    ready=true
    break
  fi
  sleep 1
done
if [ "$ready" != true ]; then docker logs "$db"; exit 1; fi
docker exec -i "$db" psql -U postgres -d "$db_name" -v ON_ERROR_STOP=1 < database/roles/roles.sql
docker exec -i "$db" psql -U postgres -d "$db_name" -v ON_ERROR_STOP=1 <<'SQL'
ALTER ROLE nonox_owner LOGIN PASSWORD 'synthetic-ci-owner';
ALTER ROLE nonox_app LOGIN PASSWORD 'synthetic-ci-app';
GRANT CREATE ON DATABASE wt_redovisning_stage TO nonox_owner;
SQL

app_key="base64:$(openssl rand -base64 32)"
common_args=(
  --network "$network"
  -v "$tls_dir/server.crt:/ci-ca.crt:ro"
  -e PGSSLROOTCERT=/ci-ca.crt
  -e APP_ENV=staging -e APP_DEBUG=false -e "APP_KEY=$app_key"
  -e APP_URL=https://ci.invalid -e SESSION_SECURE_COOKIE=true
  -e DB_CONNECTION=pgsql -e "DB_HOST=$host" -e "WT_STAGE_DB_HOST=$host"
  -e DB_PORT=5432 -e "DB_DATABASE=$db_name" -e DB_USERNAME=nonox_app
  -e DB_PASSWORD=synthetic-ci-app -e DB_MIGRATION_USERNAME=nonox_owner
  -e DB_SSLMODE=verify-full -e MAIL_MAILER=array -e QUEUE_CONNECTION=sync
  -e NONOX_HOSTED=false -e SKATTEVERKET_ENVIRONMENT=test
  -e WT_BRAND_NAME='WT Redovisning' -e WT_PREVIEW_LANDING=false
)
# The owner secret exists only in this short-lived migration container.
docker run --rm "${common_args[@]}" -e WT_STAGE_MIGRATE_ONLY=1 \
  -e DB_MIGRATION_PASSWORD=synthetic-ci-owner --entrypoint /bin/sh \
  wt-redovisning-stage /app/deploy/render/migrate-stage.sh

# Prove the same connection authenticates as the expected runtime role, then
# require the exact SQLSTATE for insufficient privilege (not any SQL error).
[ "$(docker exec "$db" psql -U nonox_app -d "$db_name" -At -c 'SELECT current_user')" = nonox_app ]
for statement in 'CREATE TABLE stage_forbidden (id integer)' 'UPDATE audit_logs SET id = id WHERE false' 'BEGIN; TRUNCATE audit_logs; ROLLBACK;'; do
  if denial="$(docker exec "$db" psql -U nonox_app -d "$db_name" -v ON_ERROR_STOP=1 -v VERBOSITY=verbose -c "$statement" 2>&1)"; then
    echo "Runtime role unexpectedly permitted a forbidden operation"
    exit 1
  fi
  if ! grep -q '42501' <<< "$denial"; then
    printf '%s\n' "$denial" >&2
    echo "Expected insufficient_privilege SQLSTATE"
    exit 1
  fi
done

# Start an independent web container using only the limited app credential.
docker run -d --name "$web" "${common_args[@]}" -e WT_STAGE_ONLY=1 wt-redovisning-stage
ready=false
for attempt in {1..60}; do
  if docker exec "$web" php -r 'exit(@file_get_contents("http://127.0.0.1:10000/up") === false ? 1 : 0);' >/dev/null 2>&1; then
    ready=true
    break
  fi
  if [ "$(docker inspect -f '{{.State.Running}}' "$web")" != true ]; then break; fi
  sleep 1
done
if [ "$ready" != true ]; then docker logs "$web"; exit 1; fi
echo 'Synthetic TLS installation, privilege denial and web health passed'
