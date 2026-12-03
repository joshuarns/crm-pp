<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tipo de proyecto (catálogo editable con sus etapas) con el que se creó el proyecto.
        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('project_template_id')->nullable()->after('client_id')
                ->constrained('project_templates')->nullOnDelete();
        });

        Schema::table('project_templates', function (Blueprint $table) {
            $table->unsignedInteger('position')->default(0)->after('color');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_template_id');
        });

        Schema::table('project_templates', function (Blueprint $table) {
            $table->dropColumn('position');
        });
    }
};
