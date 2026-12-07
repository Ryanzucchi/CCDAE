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

        Schema::table($prefix.'blocks', function (Blueprint $table): void {
            $table->string('eii_imagery_status', 30)->default('pending')->after('data_origin')->index();
            $table->string('eii_imagery_path', 255)->nullable()->after('eii_imagery_status');
            $table->string('eii_titiler_url', 512)->nullable()->after('eii_imagery_path');
            $table->json('eii_sources_used')->nullable()->after('eii_titiler_url');
            $table->decimal('eii_resolution_m', 8, 4)->nullable()->after('eii_sources_used');
            $table->timestamp('eii_generated_at')->nullable()->after('eii_resolution_m');
        });
    }

    public function down(): void
    {
        $prefix = DB::getDriverName() === 'pgsql' ? 'iptu.' : '';

        Schema::table($prefix.'blocks', function (Blueprint $table): void {
            $table->dropColumn([
                'eii_imagery_status',
                'eii_imagery_path',
                'eii_titiler_url',
                'eii_sources_used',
                'eii_resolution_m',
                'eii_generated_at',
            ]);
        });
    }
};
