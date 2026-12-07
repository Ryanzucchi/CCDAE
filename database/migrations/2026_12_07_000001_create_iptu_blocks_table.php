<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blocks', function (Blueprint $table): void {
            $table->id();
            $table->string('block_code', 64)->unique();
            $table->unsignedBigInteger('distrito_id')->nullable()->index();
            $table->string('neighborhood', 120)->nullable()->index();
            $table->decimal('area_m2', 14, 2)->nullable();
            $table->decimal('perimeter_m', 12, 2)->nullable();
            $table->unsignedInteger('buildings_count')->default(0);
            $table->decimal('built_area_m2', 14, 2)->default(0);
            $table->json('streets')->nullable();
            $table->string('data_origin', 30)->default('generated');
            $table->timestamps();
        });

        $prefix = DB::getDriverName() === 'pgsql' ? 'iptu.' : '';

        Schema::table($prefix.'buildings', function (Blueprint $table): void {
            $table->unsignedBigInteger('block_id')->nullable()->after('property_id')->index();
        });

        Schema::table($prefix.'properties', function (Blueprint $table): void {
            $table->unsignedBigInteger('block_id')->nullable()->after('distrito_id')->index();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::transaction(function (): void {
                $currentSchema = DB::selectOne('SELECT current_schema() AS schema')->schema ?? 'public';
                DB::statement('CREATE SCHEMA IF NOT EXISTS iptu');
                DB::statement("ALTER TABLE {$currentSchema}.blocks SET SCHEMA iptu");
                DB::statement('ALTER TABLE iptu.blocks ADD COLUMN geometry geometry(MultiPolygon, 4326)');
                DB::statement('CREATE INDEX iptu_blocks_geometry_gist ON iptu.blocks USING GIST (geometry)');

                DB::statement('CREATE SCHEMA IF NOT EXISTS tiles');
                DB::unprepared(<<<'SQL'
                    CREATE OR REPLACE VIEW tiles.iptu_blocks AS
                    SELECT
                        id,
                        block_code,
                        distrito_id,
                        neighborhood,
                        area_m2,
                        buildings_count,
                        built_area_m2,
                        geometry AS geom
                    FROM iptu.blocks
                    WHERE geometry IS NOT NULL;

                    COMMENT ON VIEW tiles.iptu_blocks IS '{"description":"Quadras urbanas extraídas da malha viária","minzoom":12,"maxzoom":22}';
                SQL);
            });
        } else {
            Schema::table('blocks', fn (Blueprint $table) => $table->json('geometry')->nullable());
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::transaction(function (): void {
                DB::statement('DROP VIEW IF EXISTS tiles.iptu_blocks');
                $currentSchema = DB::selectOne('SELECT current_schema() AS schema')->schema ?? 'public';
                DB::statement("ALTER TABLE IF EXISTS iptu.blocks SET SCHEMA {$currentSchema}");
            });
        }

        $prefix = DB::getDriverName() === 'pgsql' ? 'iptu.' : '';
        Schema::table($prefix.'properties', fn (Blueprint $table) => $table->dropColumn('block_id'));
        Schema::table($prefix.'buildings', fn (Blueprint $table) => $table->dropColumn('block_id'));
        Schema::dropIfExists('blocks');
    }
};
