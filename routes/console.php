<?php

use App\Domain\Tenancy\TenantContext;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// After loading old conversations into n8n (messages dated in the past), or if
// a lead looks out of date: the next view of each agent reads everything again.
Artisan::command('leads:resync', function () {
    $agents = DB::connection(TenantContext::ADMIN_CONNECTION)->table('agents')->update(['leads_synced_at' => null]);
    $this->info("Listo: {$agents} agentes van a volver a leer todas sus conversaciones la próxima vez que se abran sus leads.");
})->purpose('Vuelve a copiar todos los contactos de n8n a los leads');
