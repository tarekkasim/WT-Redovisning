<?php

declare(strict_types=1);

// Never log connection details or exception messages.
try {
    $host = getenv('DB_HOST');
    $port = getenv('DB_PORT') ?: '5432';
    if (! preg_match('/^[a-zA-Z0-9.-]+\.neon\.tech$/D', $host) || $port !== '5432') {
        throw new RuntimeException('tenant database boundary');
    }
    $pdo = new PDO("pgsql:host={$host};port={$port};dbname=wt_redovisning_stage;sslmode=verify-full", 'nonox_app', getenv('DB_PASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $row = $pdo->query("SELECT current_database() = 'wt_redovisning_stage'
        AND current_user = 'nonox_app'
        AND NOT (rolsuper OR rolcreatedb OR rolcreaterole OR rolreplication OR rolbypassrls)
        AND NOT pg_has_role(current_user, 'nonox_owner', 'MEMBER')
        AND NOT has_schema_privilege(current_user, 'public', 'CREATE')
        AND NOT has_database_privilege(current_user, current_database(), 'CREATE')
        AND NOT EXISTS (SELECT 1 FROM pg_roles AS elevated WHERE elevated.rolname IN ('neon_superuser', 'pg_read_all_data', 'pg_write_all_data', 'pg_execute_server_program', 'pg_read_server_files', 'pg_write_server_files') AND pg_has_role(current_user, elevated.rolname, 'MEMBER'))
        AND NOT has_database_privilege(current_user, current_database(), 'TEMP')
        AND to_regclass('public.migrations') IS NOT NULL
        AND NOT has_table_privilege(current_user, 'public.audit_logs', 'UPDATE,DELETE,TRUNCATE')
        AND EXISTS (SELECT 1 FROM pg_trigger WHERE tgrelid = 'public.vouchers'::regclass AND NOT tgisinternal AND tgenabled IN ('O', 'A'))
        AND EXISTS (SELECT 1 FROM pg_trigger WHERE tgrelid = 'public.voucher_rows'::regclass AND NOT tgisinternal AND tgenabled IN ('O', 'A'))
        AND NOT EXISTS (SELECT 1 FROM pg_tables WHERE schemaname = 'public' AND tableowner = current_user)
        FROM pg_roles WHERE rolname = current_user")->fetchColumn();
    if ($row !== true && $row !== 't' && $row !== 1) {
        throw new RuntimeException('database role protections or schema missing');
    }
    $applied = $pdo->query('SELECT migration FROM public.migrations')->fetchAll(PDO::FETCH_COLUMN);
    $files = glob('/app/database/migrations/*.php');
    if ($files === false || $files === []) {
        throw new RuntimeException('migration manifest unavailable');
    }
    foreach ($files as $file) {
        if (! in_array(basename($file, '.php'), $applied, true)) {
            throw new RuntimeException('pending schema migration');
        }
    }
} catch (Throwable) {
    fwrite(STDERR, "WT staging refused to start: isolated database, schema or runtime grants not verified.\n");
    exit(1);
}
