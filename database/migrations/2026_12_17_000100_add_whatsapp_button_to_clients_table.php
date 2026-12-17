<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Botón de WhatsApp para la web del cliente: número, texto, mensaje inicial
     * y código que se ejecuta al dar clic (p. ej. la conversión de Google Ads).
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('whatsapp_number', 25)->nullable()->after('notes');
            $table->string('whatsapp_label', 80)->nullable()->after('whatsapp_number');
            $table->string('whatsapp_message', 500)->nullable()->after('whatsapp_label');
            $table->text('whatsapp_onclick')->nullable()->after('whatsapp_message');
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn(['whatsapp_number', 'whatsapp_label', 'whatsapp_message', 'whatsapp_onclick']);
        });
    }
};
