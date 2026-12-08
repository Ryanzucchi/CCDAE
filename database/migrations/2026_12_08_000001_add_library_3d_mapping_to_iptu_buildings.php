<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = DB::getDriverName() === 'pgsql' ? 'iptu.' : '';

        if (! Schema::hasColumn($prefix.'buildings', 'library_model_id')) {
            Schema::table($prefix.'buildings', function (Blueprint $table): void {
                $table->string('library_model_id', 80)->nullable()->after('architectural_family')->index();
                $table->decimal('model_scale_x', 8, 3)->nullable()->after('library_model_id');
                $table->decimal('model_scale_y', 8, 3)->nullable()->after('model_scale_x');
                $table->decimal('model_scale_z', 8, 3)->nullable()->after('model_scale_y');
                $table->decimal('model_rotation_deg', 7, 2)->nullable()->after('model_scale_z');
                $table->decimal('anchor_lng', 10, 7)->nullable()->after('model_rotation_deg');
                $table->decimal('anchor_lat', 10, 7)->nullable()->after('anchor_lng');
            });
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                DROP VIEW IF EXISTS tiles.iptu_buildings;
                CREATE VIEW tiles.iptu_buildings AS
                SELECT
                    id,
                    internal_code,
                    property_id,
                    distrito_id,
                    neighborhood,
                    typology,
                    architectural_family,
                    estimated_height_m,
                    floors_count,
                    data_origin,
                    validation_status,
                    has_3d_model,
                    geometry AS geom,
                    library_model_id,
                    model_scale_x::double precision AS model_scale_x,
                    model_scale_y::double precision AS model_scale_y,
                    model_scale_z::double precision AS model_scale_z,
                    model_rotation_deg::double precision AS model_rotation_deg,
                    anchor_lng::double precision AS anchor_lng,
                    anchor_lat::double precision AS anchor_lat
                FROM iptu.buildings
                WHERE geometry IS NOT NULL;
            SQL);
        }
    }

    public function down(): void
    {
        $prefix = DB::getDriverName() === 'pgsql' ? 'iptu.' : '';

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                DROP VIEW IF EXISTS tiles.iptu_buildings;
                CREATE VIEW tiles.iptu_buildings AS
                SELECT
                    id,
                    internal_code,
                    property_id,
                    distrito_id,
                    neighborhood,
                    typology,
                    architectural_family,
                    estimated_height_m,
                    floors_count,
                    data_origin,
                    validation_status,
                    has_3d_model,
                    geometry AS geom
                FROM iptu.buildings
                WHERE geometry IS NOT NULL;
            SQL);
        }

        if (Schema::hasColumn($prefix.'buildings', 'library_model_id')) {
            Schema::table($prefix.'buildings', function (Blueprint $table): void {
                $table->dropColumn([
                    'library_model_id',
                    'model_scale_x',
                    'model_scale_y',
                    'model_scale_z',
                    'model_rotation_deg',
                    'anchor_lng',
                    'anchor_lat',
                ]);
            });
        }
    }
};
