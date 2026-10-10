<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlatformRuntimeStorageTest extends TestCase
{
    public function test_cache_locks_and_sessions_stay_central_after_tenant_switch(): void
    {
        $this->assertSame('landlord', config('cache.stores.database.connection'));
        $this->assertSame('landlord', config('cache.stores.database.lock_connection'));
        $this->assertSame('landlord', config('session.connection'));
        // A company connection has no infrastructure tables. Switching the default
        // connection must not move shared runtime writes into that company.
        config(['database.connections.tenant.database' => ':memory:']);
        DB::purge('tenant');
        DB::setDefaultConnection('tenant');
        $cache = Cache::store('database');
        $cache->put('v1-login-limit-check', 1, 60);
        $this->assertSame(1, $cache->get('v1-login-limit-check'));
        $lock = $cache->lock('v1-runtime-check', 10);
        $this->assertTrue($lock->get());
        $this->assertFalse($cache->lock('v1-runtime-check', 10)->get());
        $this->assertTrue($lock->release());
        $sessions = new DatabaseSessionHandler(DB::connection(config('session.connection')), config('session.table'), 120);
        $sessions->write('v1-session-check', 'fictional-session');
        $this->assertSame('fictional-session', $sessions->read('v1-session-check'));
        $this->assertSame(1, DB::connection('landlord')->table('platform_sessions')->count());
        $this->assertFalse(DB::connection('tenant')->getSchemaBuilder()->hasTable('platform_cache'));
        $this->assertFalse(DB::connection('tenant')->getSchemaBuilder()->hasTable('platform_sessions'));
    }
}
