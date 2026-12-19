<?php

declare(strict_types=1);

// Guard for the separate, one-off trusted migration process. No secrets in output.
try {
    $host = getenv('DB_HOST');
    if (! preg_match('/^[a-zA-Z0-9.-]+\.neon\.tech$/D', $host) || str_contains($host, '-pooler.')) {
        throw new RuntimeException('tenant database boundary');
    }
    $pdo = new PDO("pgsql:host={$host};port=5432;dbname=wt_redovisning_stage;sslmode=verify-full", 'nonox_owner', getenv('DB_MIGRATION_PASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $valid = $pdo->query("SELECT current_database() = 'wt_redovisning_stage'
        AND current_user = 'nonox_owner'
        AND NOT (rolsuper OR rolcreatedb OR rolcreaterole OR rolreplication OR rolbypassrls)
        AND has_schema_privilege(current_user, 'public', 'CREATE')
        AND has_database_privilege(current_user, current_database(), 'CREATE')
        AND NOT has_database_privilege('nonox_app', current_database(), 'CREATE')
        AND NOT EXISTS (SELECT 1 FROM pg_roles AS elevated WHERE elevated.rolname IN ('neon_superuser', 'pg_read_all_data', 'pg_write_all_data', 'pg_execute_server_program', 'pg_read_server_files', 'pg_write_server_files') AND (pg_has_role('nonox_app', elevated.rolname, 'MEMBER') OR pg_has_role(current_user, elevated.rolname, 'MEMBER')))
        AND NOT pg_has_role('nonox_app', current_user, 'MEMBER')
        AND NOT has_schema_privilege('nonox_app', 'public', 'CREATE')
        AND NOT has_database_privilege('nonox_app', current_database(), 'TEMP')
        AND NOT EXISTS (SELECT 1 FROM pg_tables WHERE schemaname = 'public' AND tableowner <> current_user)
        FROM pg_roles WHERE rolname = current_user")->fetchColumn();
    if ($valid !== true && $valid !== 't' && $valid !== 1) {
        throw new RuntimeException('migration owner or tenant protection missing');
    }
} catch (Throwable) {
    fwrite(STDERR, "WT stage migration refused: isolated target or owner privileges not verified.\n");
    exit(1);
}
