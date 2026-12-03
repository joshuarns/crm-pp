<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            // Orden de la etapa dentro del proyecto (independiente de la columna del tablero).
            $table->unsignedInteger('stage_position')->default(0)->after('position');
            // Duración prevista en días, para calcular las fechas en cadena.
            $table->unsignedSmallInteger('duration_days')->nullable()->after('stage_position');
            $table->index(['project_id', 'stage_position']);
        });

        // Las etapas existentes conservan el orden en que se crearon.
        DB::table('tasks')->update(['stage_position' => DB::raw('number')]);
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'stage_position']);
            $table->dropColumn(['stage_position', 'duration_days']);
        });
    }
};
