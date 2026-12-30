<?php

namespace Tests;

use App\Domain\Tenancy\TenantContext;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Features;

/**
 * Feature tests run against PostgreSQL with Row Level Security active, using
 * the runtime and platform roles on separate connections. Transactions cannot
 * span both, so the database is truncated between tests instead of rolled back.
 *
 * The n8n "agentes" tables (tests/Fixtures/agentes-schema.sql) live in the
 * same test database and are read through the `agentes` connection.
 */
abstract class TestCase extends BaseTestCase
{
    use DatabaseTruncation;

    /** @var list<string> */
    protected array $connectionsToTruncate = ['pgsql_owner'];

    /** Reference data seeded once by migrate:fresh. */
    protected array $exceptTables = ['roles', 'permissions', 'role_has_permissions'];

    /**
     * @return array<string, mixed>
     */
    protected function migrateFreshUsing(): array
    {
        return [
            '--database' => 'pgsql_owner',
            '--seed' => true,
            '--seeder' => ReferenceDataSeeder::class,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.agentes' => config('database.connections.'.TenantContext::ADMIN_CONNECTION)]);
        DB::purge('agentes');
        config(['database.connections.modulos' => config('database.connections.pgsql')]);
        DB::purge('modulos');

        if (! DB::connection('pgsql_owner')->getSchemaBuilder()->hasTable('estados_mensaje')) {
            DB::connection('pgsql_owner')->unprepared((string) file_get_contents(__DIR__.'/Fixtures/agentes-schema.sql'));
        }

        // The runtime role stands in for portal_modulos: also subject to RLS.
        // The schema only adds, so it is applied again whenever the copy changes.
        $schema = (string) file_get_contents(__DIR__.'/Fixtures/modulos-schema.sql');
        $version = md5($schema);

        if (DB::connection('pgsql_owner')->scalar("SELECT obj_description(to_regnamespace('modulos'), 'pg_namespace')") !== $version) {
            DB::connection('pgsql_owner')->unprepared(str_replace('portal_modulos', (string) config('database.connections.pgsql.username'), $schema));
            DB::connection('pgsql_owner')->statement("COMMENT ON SCHEMA modulos IS '{$version}'");
        }

        // The modules connection is outside the test's transaction: what a test wrote stays, so every test starts clean.
        DB::connection('pgsql_owner')->statement('TRUNCATE modulos.empresas CASCADE');
    }

    protected function tearDown(): void
    {
        if ($this->app?->resolved(TenantContext::class)) {
            $this->app->make(TenantContext::class)->clear();
        }

        parent::tearDown();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
