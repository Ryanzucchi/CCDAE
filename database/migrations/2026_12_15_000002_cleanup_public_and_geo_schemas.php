<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PUBLIC_DOMAIN_TABLES = [
        'chuva_registrada',
        'temperatura_registrada',
        'vento_registrado',
        'pressao_atmosferica',
        'radiacao_solar',
        'indice_uv',
        'particulas_ar',
        'eventos_climaticos',
        'regiao_climatica_distrito',
        'regioes_climaticas',
        'estacoes_meteorologicas',
        'cabeamentos',
        'equipamentos_infraestrutura',
        'antenas',
        'postes',
        'centrais_distribuicao',
        'osm_buildings',
        'infracoes_transito',
        'registro_transitos',
        'via_transitos',
        'distritos',
        'geoveil_saved_geometries',
    ];

    private const GEO_LARAVEL_TABLES = [
        'sessions',
        'password_reset_tokens',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'migrations',
        'users',
    ];

    private const DOMAIN_TARGET_SCHEMAS = [
        'distritos' => 'geo',
        'regioes_climaticas' => 'climate',
        'centrais_distribuicao' => 'infrastructure',
        'postes' => 'infrastructure',
        'via_transitos' => 'mobility',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::transaction(function (): void {
            // 1. Merge any users from geo.users into public.users (keeping existing public.users).
            if (Schema::hasTable('geo.users') && Schema::hasTable('public.users')) {
                DB::statement("
                    INSERT INTO public.users (name, email, email_verified_at, password, remember_token, created_at, updated_at)
                    SELECT g.name, g.email, g.email_verified_at, g.password, g.remember_token, g.created_at, g.updated_at
                    FROM geo.users g
                    WHERE NOT EXISTS (
                        SELECT 1 FROM public.users p WHERE LOWER(p.email) = LOWER(g.email)
                    )
                ");
                DB::statement("SELECT setval(pg_get_serial_sequence('public.users', 'id'), COALESCE((SELECT MAX(id) FROM public.users), 1))");
            }

            // 2. Repoint foreign keys on domain schemas that still reference public.<domain_table>.
            $fks = DB::select("
                SELECT
                    tc.table_schema,
                    tc.table_name,
                    tc.constraint_name,
                    kcu.column_name,
                    ccu.table_name AS foreign_table_name,
                    ccu.column_name AS foreign_column_name,
                    rc.delete_rule,
                    rc.update_rule
                FROM information_schema.table_constraints tc
                JOIN information_schema.key_column_usage kcu
                    ON tc.constraint_name = kcu.constraint_name
                    AND tc.table_schema = kcu.table_schema
                JOIN information_schema.constraint_column_usage ccu
                    ON ccu.constraint_name = tc.constraint_name
                JOIN information_schema.referential_constraints rc
                    ON rc.constraint_name = tc.constraint_name
                    AND rc.constraint_schema = tc.table_schema
                WHERE tc.constraint_type = 'FOREIGN KEY'
                    AND ccu.table_schema = 'public'
                    AND tc.table_schema <> 'public'
            ");

            foreach ($fks as $fk) {
                $targetSchema = self::DOMAIN_TARGET_SCHEMAS[$fk->foreign_table_name] ?? null;
                if ($targetSchema === null) {
                    continue;
                }

                $onDelete = match ($fk->delete_rule) {
                    'CASCADE' => 'ON DELETE CASCADE',
                    'SET NULL' => 'ON DELETE SET NULL',
                    'SET DEFAULT' => 'ON DELETE SET DEFAULT',
                    'RESTRICT' => 'ON DELETE RESTRICT',
                    default => '',
                };

                $onUpdate = match ($fk->update_rule) {
                    'CASCADE' => 'ON UPDATE CASCADE',
                    'SET NULL' => 'ON UPDATE SET NULL',
                    'SET DEFAULT' => 'ON UPDATE SET DEFAULT',
                    'RESTRICT' => 'ON UPDATE RESTRICT',
                    default => '',
                };

                DB::statement("ALTER TABLE {$fk->table_schema}.{$fk->table_name} DROP CONSTRAINT IF EXISTS \"{$fk->constraint_name}\"");
                DB::statement("
                    ALTER TABLE {$fk->table_schema}.{$fk->table_name}
                    ADD CONSTRAINT \"{$fk->constraint_name}\"
                    FOREIGN KEY (\"{$fk->column_name}\")
                    REFERENCES {$targetSchema}.{$fk->foreign_table_name}(\"{$fk->foreign_column_name}\")
                    {$onDelete} {$onUpdate}
                ");
            }

            // 3. Repoint tiles.distritos view from public.distritos to geo.distritos.
            DB::statement('
                CREATE OR REPLACE VIEW tiles.distritos AS
                SELECT id, nome, cidade, geom
                FROM geo.distritos
                WHERE geom IS NOT NULL
            ');

            // 4. Drop leftover domain tables from public.
            foreach (self::PUBLIC_DOMAIN_TABLES as $table) {
                DB::statement("DROP TABLE IF EXISTS public.{$table} CASCADE");
            }

            // 5. Drop misplaced Laravel system tables from geo.
            foreach (self::GEO_LARAVEL_TABLES as $table) {
                DB::statement("DROP TABLE IF EXISTS geo.{$table} CASCADE");
            }
        });
    }

    public function down(): void
    {
        // Cleanup migration is intentionally irreversible for duplicate leftover tables.
    }
};
