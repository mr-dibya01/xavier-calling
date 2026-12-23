<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'testing';
        config([
            'session.driver' => 'array',
            'cache.default' => 'array',
            'database.default' => 'legal_test',
            'database.connections.legal_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);

        DB::connection()->getPdo()->exec('CREATE TABLE Setting ("key" TEXT PRIMARY KEY, "value" TEXT);');
    }

    public function test_public_privacy_policy_and_terms_pages_render(): void
    {
        $this->get('/privacy-policy')
            ->assertOk()
            ->assertSee('Privacy Policy')
            ->assertSee('Information We Collect')
            ->assertSee('App Permissions');

        $this->get('/terms-and-conditions')
            ->assertOk()
            ->assertSee('Terms &amp; Conditions', false)
            ->assertSee('Authorised Access Only')
            ->assertSee('Calling &amp; Messaging Conduct', false);

        $this->get('/login')
            ->assertOk()
            ->assertSee('/privacy-policy')
            ->assertSee('/terms-and-conditions');
    }
}
