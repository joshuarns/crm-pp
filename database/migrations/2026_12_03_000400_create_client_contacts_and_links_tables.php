<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ficha de la empresa: varios contactos y enlaces (sitio, redes, manual de marca…).
     * El antiguo «contacto» único de la empresa pasa a ser su contacto principal.
     */
    public function up(): void
    {
        Schema::create('client_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('position')->nullable(); // puesto
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        Schema::create('client_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->string('url', 2048);
            $table->timestamps();
        });

        $now = now();
        foreach (DB::table('clients')->whereNotNull('contact_name')->where('contact_name', '!=', '')->get() as $client) {
            DB::table('client_contacts')->insert([
                'client_id' => $client->id,
                'name' => $client->contact_name,
                'email' => $client->email,
                'phone' => $client->phone,
                'is_primary' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('contact_name');
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('contact_name')->nullable()->after('name');
        });

        foreach (DB::table('client_contacts')->where('is_primary', true)->get() as $contact) {
            DB::table('clients')->where('id', $contact->client_id)->update(['contact_name' => $contact->name]);
        }

        Schema::dropIfExists('client_links');
        Schema::dropIfExists('client_contacts');
    }
};
