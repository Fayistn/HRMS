<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! app()->environment('testing') || config('database.connections.landlord.driver') !== 'sqlite' || config('database.connections.landlord.database') !== ':memory:' || config('database.connections.tenant.driver') !== 'sqlite') {
            throw new \RuntimeException('Tests require isolated SQLite connections. Refusing to migrate any other database.');
        }

        Artisan::call('migrate:fresh', [
            '--database' => 'landlord',
            '--path' => 'database/migrations/landlord',
            '--force' => true,
        ]);

        Artisan::call('db:seed', [
            '--class' => 'Database\\Seeders\\LandlordDatabaseSeeder',
            '--database' => 'landlord',
            '--force' => true,
        ]);

        DB::setDefaultConnection('landlord');
    }

    protected function tearDown(): void
    {
        DB::purge('tenant');
        File::deleteDirectory(storage_path('framework/testing/tenants'));

        parent::tearDown();
    }
}
