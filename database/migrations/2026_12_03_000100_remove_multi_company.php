<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tablas que estaban aisladas por empresa (tenant). */
    private const TENANT_TABLES = ['task_events', 'task_comments', 'tasks', 'projects', 'clients', 'users'];

    /**
     * Pasa de multi-empresa a una sola organización:
     * - las empresas existentes se convierten en clientes («Empresas» en la UI),
     * - los super-admin pasan a ser administradores,
     * - se eliminan company_id, is_super_admin y la tabla companies.
     */
    public function up(): void
    {
        $now = now();

        // 1) Cada empresa dada de alta pasa a ser un cliente (si aún no existe uno con ese nombre).
        foreach (DB::table('companies')->orderBy('id')->get() as $company) {
            if (! DB::table('clients')->where('name', $company->name)->exists()) {
                DB::table('clients')->insert([
                    'company_id' => $company->id,
                    'name' => $company->name,
                    'color' => $company->brand_color ?: '#4f46e5',
                    'active' => $company->active,
                    'created_at' => $company->created_at ?? $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // 2) Los super-admin se vuelven administradores de la organización.
        $adminRoleId = DB::table('roles')->where('name', 'administrador')->value('id');
        if ($adminRoleId) {
            foreach (DB::table('users')->where('is_super_admin', true)->pluck('id') as $userId) {
                DB::table('model_has_roles')->insertOrIgnore([
                    'role_id' => $adminRoleId,
                    'model_type' => 'App\\Models\\User',
                    'model_id' => $userId,
                ]);
            }
        }

        // 3) Quitar índices que incluyen company_id.
        Schema::table('projects', function (Blueprint $table) {
            $table->dropForeign(['company_id']);
        });
        Schema::table('projects', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'key']);
            $table->dropColumn('company_id');
            $table->unique('key');
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropForeign(['company_id']);
        });
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'status']);
            $table->dropColumn('company_id');
            $table->index('status');
        });

        // 4) Quitar company_id del resto de tablas.
        foreach (['task_events', 'task_comments', 'clients', 'users'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('company_id');
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_super_admin');
        });

        Schema::dropIfExists('companies');
    }

    /**
     * Restaura la estructura (sin datos de empresa: todo queda en una empresa «Principal»).
     */
    public function down(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('brand_color', 20)->default('#4f46e5');
            $table->longText('logo')->nullable();
            $table->string('timezone')->default('America/Mexico_City');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        $companyId = DB::table('companies')->insertGetId([
            'name' => 'Principal', 'slug' => 'principal', 'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_super_admin')->default(false)->after('active');
        });

        foreach (self::TENANT_TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('company_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            });
            DB::table($name)->update(['company_id' => $companyId]);
        }

        Schema::table('projects', function (Blueprint $table) {
            $table->dropUnique(['key']);
            $table->unique(['company_id', 'key']);
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->index(['company_id', 'status']);
        });
    }
};
