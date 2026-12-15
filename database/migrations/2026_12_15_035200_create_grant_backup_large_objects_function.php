<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Libera leitura dos large objects para o papel user_backup.
 *
 * A função fica com o usuário que roda o migrate (o da aplicação).
 * Esse usuário é o dono dos large objects gravados pelo i-Educar,
 * então o backup não precisa de superusuário.
 *
 * Crie o papel antes de migrar:
 *   CREATE ROLE user_backup WITH LOGIN PASSWORD 'senha';
 *   GRANT pg_read_all_data TO user_backup;
 *   GRANT pg_checkpoint TO user_backup;
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.grant_backup_large_objects()
            RETURNS void
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = pg_catalog
            AS $func$
            DECLARE
              lob oid;
            BEGIN
              FOR lob IN SELECT oid FROM pg_catalog.pg_largeobject_metadata LOOP
                IF NOT has_largeobject_privilege('user_backup'::name, lob, 'SELECT'::text) THEN
                  EXECUTE format('GRANT SELECT ON LARGE OBJECT %s TO user_backup', lob);
                END IF;
              END LOOP;
            END;
            $func$;
        SQL);

        DB::unprepared('REVOKE ALL ON FUNCTION public.grant_backup_large_objects() FROM PUBLIC');

        $roleExists = DB::selectOne("SELECT 1 FROM pg_catalog.pg_roles WHERE rolname = 'user_backup'");

        if ($roleExists !== null) {
            DB::unprepared('GRANT EXECUTE ON FUNCTION public.grant_backup_large_objects() TO user_backup');
            DB::unprepared('SELECT public.grant_backup_large_objects()');
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP FUNCTION IF EXISTS public.grant_backup_large_objects()');
    }
};
