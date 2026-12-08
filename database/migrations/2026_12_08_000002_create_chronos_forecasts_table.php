<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chronos_forecasts', function (Blueprint $table) {
            $table->id();
            $table->string('serie', 64);
            $table->string('scope_type', 32)->default('global');
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->string('modelo', 64)->default('chronos-2-small');
            $table->unsignedInteger('intervalo_minutos')->default(20);
            $table->unsignedInteger('context_points')->default(0);
            $table->unsignedInteger('horizon_steps')->default(12);
            $table->unsignedInteger('step_index')->default(1);
            $table->timestamp('generated_at');
            $table->timestamp('target_timestamp');
            $table->double('predicted_value');
            $table->double('quantile_10')->nullable();
            $table->double('quantile_50')->nullable();
            $table->double('quantile_90')->nullable();
            $table->double('actual_value')->nullable();
            $table->double('abs_error')->nullable();
            $table->boolean('is_backtest')->default(false);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['serie', 'scope_type', 'scope_id', 'target_timestamp'], 'chronos_serie_scope_target_idx');
            $table->index(['serie', 'is_backtest', 'generated_at'], 'chronos_serie_bt_gen_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chronos_forecasts');
    }
};
