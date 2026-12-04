<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const IPTU_TABLES = [
        'properties',
        'buildings',
        'building_sources',
        'building_matches',
        'building_models',
        'building_model_versions',
        'imagery_sources',
        'imagery_acquisitions',
        'imagery_assets',
        'building_detections',
        'reconstruction_jobs',
        'building_validations',
    ];

    public function up(): void
    {
        Schema::create('properties', function (Blueprint $table): void {
            $table->id();
            $table->string('cadastral_code', 80)->nullable()->unique();
            $table->unsignedBigInteger('distrito_id')->nullable()->index();
            $table->string('neighborhood', 120)->nullable()->index();
            $table->string('address')->nullable();
            $table->string('address_number', 30)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->decimal('parcel_area_m2', 14, 2)->nullable();
            $table->string('land_use', 60)->nullable();
            $table->string('data_origin', 30)->default('estimated');
            $table->decimal('confidence', 5, 4)->nullable();
            $table->date('reference_date')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('buildings', function (Blueprint $table): void {
            $table->id();
            $table->string('internal_code', 64)->unique();
            $table->foreignId('property_id')->nullable()->constrained('properties')->nullOnDelete();
            $table->unsignedBigInteger('distrito_id')->nullable()->index();
            $table->unsignedBigInteger('osm_building_id')->nullable()->index();
            $table->string('external_source_id', 160)->nullable()->index();
            $table->string('neighborhood', 120)->nullable()->index();
            $table->string('address')->nullable();
            $table->decimal('footprint_area_m2', 14, 2)->nullable();
            $table->decimal('perimeter_m', 12, 2)->nullable();
            $table->decimal('estimated_height_m', 8, 2)->nullable();
            $table->unsignedSmallInteger('floors_count')->nullable();
            $table->string('typology', 60)->nullable()->index();
            $table->string('architectural_family', 60)->nullable()->index();
            $table->string('roof_shape', 50)->nullable();
            $table->string('roof_material', 50)->nullable();
            $table->string('data_origin', 30)->default('estimated')->index();
            $table->string('height_origin', 30)->default('estimated');
            $table->timestampTz('acquired_at')->nullable();
            $table->date('reference_date')->nullable();
            $table->decimal('confidence', 5, 4)->nullable();
            $table->string('validation_status', 40)->default('pendente')->index();
            $table->string('processing_status', 40)->default('pendente')->index();
            $table->boolean('has_3d_model')->default(false)->index();
            $table->json('attribute_origins')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('building_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('provider', 40)->index(); // osm, overture, microsoft, global_building_atlas, imagery, manual
            $table->string('source_id', 160);
            $table->string('source_release', 80)->nullable();
            $table->decimal('area_m2', 14, 2)->nullable();
            $table->decimal('height_m', 8, 2)->nullable();
            $table->unsignedSmallInteger('floors_count')->nullable();
            $table->decimal('confidence', 5, 4)->nullable();
            $table->json('raw_attributes')->nullable();
            $table->timestampTz('imported_at');
            $table->timestamps();
            $table->unique(['provider', 'source_id']);
        });

        Schema::create('building_matches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('building_id')->constrained('buildings')->cascadeOnDelete();
            $table->foreignId('building_source_id')->constrained('building_sources')->cascadeOnDelete();
            $table->decimal('iou_score', 5, 4)->nullable();
            $table->decimal('distance_m', 10, 2)->nullable();
            $table->decimal('area_ratio', 8, 4)->nullable();
            $table->decimal('confidence', 5, 4)->default(0);
            $table->string('match_status', 30)->default('auto')->index(); // auto, needs_review, confirmed, rejected
            $table->json('comparison_metrics')->nullable();
            $table->timestamps();
            $table->unique(['building_id', 'building_source_id']);
        });

        Schema::create('building_models', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('building_id')->constrained('buildings')->cascadeOnDelete();
            $table->string('model_code', 80)->unique();
            $table->string('architectural_family', 60);
            $table->unsignedInteger('current_version')->default(1);
            $table->string('format', 16)->default('glb');
            $table->string('lod1_path')->nullable();
            $table->string('lod2_path')->nullable();
            $table->string('lod3_path')->nullable();
            $table->string('data_origin', 30)->default('generated');
            $table->json('generation_params')->nullable();
            $table->timestampTz('generated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('building_model_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('building_model_id')->constrained('building_models')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('lod_level', 10)->default('lod2');
            $table->string('file_path');
            $table->unsignedBigInteger('file_size_bytes')->nullable();
            $table->string('checksum', 64)->nullable();
            $table->unsignedInteger('polygon_count')->nullable();
            $table->json('params_snapshot')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['building_model_id', 'version', 'lod_level'], 'iptu_bmv_model_ver_lod_unique');
        });

        Schema::create('imagery_sources', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique(); // openaerialmap, cbers4a, sentinel2, municipal_ortho
            $table->string('name', 120);
            $table->string('adapter_class')->nullable();
            $table->string('license', 120)->nullable();
            $table->string('attribution')->nullable();
            $table->boolean('requires_auth')->default(false);
            $table->boolean('is_active')->default(true);
            $table->json('config')->nullable();
            $table->timestamps();
        });

        Schema::create('imagery_acquisitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('imagery_source_id')->constrained('imagery_sources')->cascadeOnDelete();
            $table->string('external_id', 160)->nullable()->index();
            $table->string('sensor', 100)->nullable();
            $table->timestampTz('captured_at')->nullable()->index();
            $table->decimal('spatial_resolution_m', 8, 3)->nullable();
            $table->string('crs', 40)->default('EPSG:4326');
            $table->string('processing_level', 40)->nullable();
            $table->decimal('cloud_cover_pct', 5, 2)->nullable();
            $table->string('license', 120)->nullable();
            $table->string('attribution')->nullable();
            $table->string('status', 30)->default('pendente')->index();
            $table->json('bbox')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('imagery_assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('imagery_acquisition_id')->constrained('imagery_acquisitions')->cascadeOnDelete();
            $table->string('role', 30)->default('original'); // original, cog, clipped, preview
            $table->string('format', 20)->default('cog');
            $table->string('storage_disk', 40)->default('local');
            $table->string('file_path');
            $table->unsignedBigInteger('file_size_bytes')->nullable();
            $table->string('checksum', 64)->nullable();
            $table->boolean('has_pyramids')->default(false);
            $table->string('titiler_url')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('building_detections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('imagery_acquisition_id')->nullable()->constrained('imagery_acquisitions')->nullOnDelete();
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('detector_name', 80);
            $table->string('detector_version', 40)->nullable();
            $table->decimal('confidence', 5, 4)->default(0);
            $table->decimal('area_m2', 14, 2)->nullable();
            $table->string('estimated_roof_shape', 50)->nullable();
            $table->string('estimated_roof_material', 50)->nullable();
            $table->string('validation_status', 40)->default('detectada_automaticamente')->index();
            $table->boolean('is_missing_from_osm')->default(false)->index();
            $table->json('attributes')->nullable();
            $table->timestamps();
        });

        Schema::create('reconstruction_jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('job_uuid', 64)->unique();
            $table->string('job_type', 50)->index(); // single, batch, imagery, detection
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('status', 30)->default('pendente')->index();
            $table->unsignedInteger('total_items')->default(0);
            $table->unsignedInteger('processed_items')->default(0);
            $table->unsignedInteger('failed_items')->default(0);
            $table->text('error_message')->nullable();
            $table->json('payload')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('building_validations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('building_id')->constrained('buildings')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('previous_status', 40)->nullable();
            $table->string('new_status', 40);
            $table->string('validation_type', 40)->default('manual'); // manual, automatic
            $table->text('notes')->nullable();
            $table->json('changes')->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE properties ADD COLUMN geometry geometry(MultiPolygon, 4326)');
            DB::statement('CREATE INDEX iptu_properties_geometry_gist ON properties USING GIST (geometry)');

            DB::statement('ALTER TABLE buildings ADD COLUMN geometry geometry(MultiPolygon, 4326)');
            DB::statement('CREATE INDEX iptu_buildings_geometry_gist ON buildings USING GIST (geometry)');

            DB::statement('ALTER TABLE building_sources ADD COLUMN geometry geometry(MultiPolygon, 4326)');
            DB::statement('CREATE INDEX iptu_building_sources_geometry_gist ON building_sources USING GIST (geometry)');

            DB::statement('ALTER TABLE imagery_acquisitions ADD COLUMN footprint geometry(Polygon, 4326)');
            DB::statement('CREATE INDEX iptu_imagery_acquisitions_footprint_gist ON imagery_acquisitions USING GIST (footprint)');

            DB::statement('ALTER TABLE building_detections ADD COLUMN geometry geometry(MultiPolygon, 4326)');
            DB::statement('CREATE INDEX iptu_building_detections_geometry_gist ON building_detections USING GIST (geometry)');

            DB::transaction(function (): void {
                $currentSchema = DB::selectOne('SELECT current_schema() AS schema')->schema ?? 'public';
                DB::statement('CREATE SCHEMA IF NOT EXISTS iptu');
                foreach (self::IPTU_TABLES as $table) {
                    DB::statement("ALTER TABLE {$currentSchema}.{$table} SET SCHEMA iptu");
                }
                DB::statement('CREATE SCHEMA IF NOT EXISTS tiles');
                DB::unprepared(<<<'SQL'
                    CREATE OR REPLACE VIEW tiles.iptu_buildings AS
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

                    CREATE OR REPLACE VIEW tiles.iptu_properties AS
                    SELECT
                        id,
                        cadastral_code,
                        distrito_id,
                        neighborhood,
                        land_use,
                        parcel_area_m2,
                        geometry AS geom
                    FROM iptu.properties
                    WHERE geometry IS NOT NULL;

                    COMMENT ON VIEW tiles.iptu_buildings IS '{"description":"Edificações do Digital Twin IPTU","minzoom":12,"maxzoom":22}';
                    COMMENT ON VIEW tiles.iptu_properties IS '{"description":"Lotes e imóveis cadastrais do IPTU","minzoom":12,"maxzoom":22}';
                SQL);
            });
        } else {
            Schema::table('properties', fn (Blueprint $table) => $table->json('geometry')->nullable());
            Schema::table('buildings', fn (Blueprint $table) => $table->json('geometry')->nullable());
            Schema::table('building_sources', fn (Blueprint $table) => $table->json('geometry')->nullable());
            Schema::table('imagery_acquisitions', fn (Blueprint $table) => $table->json('footprint')->nullable());
            Schema::table('building_detections', fn (Blueprint $table) => $table->json('geometry')->nullable());
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::transaction(function (): void {
                DB::statement('DROP VIEW IF EXISTS tiles.iptu_buildings, tiles.iptu_properties');
                foreach (array_reverse(self::IPTU_TABLES) as $table) {
                    DB::statement("ALTER TABLE IF EXISTS iptu.{$table} SET SCHEMA public");
                }
                DB::statement('DROP SCHEMA IF EXISTS iptu');
            });
        }

        foreach (array_reverse(self::IPTU_TABLES) as $table) {
            Schema::dropIfExists($table);
        }
    }
};
