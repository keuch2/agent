<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Leads are brought up to date from n8n's memory on every view. With months
 * of contacts that took seconds: each agent now remembers up to when it was
 * synced, and only conversations with newer messages are read again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->timestampTz('leads_synced_at')->nullable()->comment('Hora de n8n hasta la que se copiaron los contactos; null = copiar todo');
        });
    }

    public function down(): void
    {
        Schema::table('agents', fn (Blueprint $table) => $table->dropColumn('leads_synced_at'));
    }
};
