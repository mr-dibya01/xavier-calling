<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LabPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'testing';
        config([
            'app.env' => 'testing',
            'session.driver' => 'array',
            'cache.default' => 'array',
            'database.default' => 'lab_test',
            'database.connections.lab_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        Http::preventStrayRequests();

        DB::connection()->getPdo()->exec(<<<'SQL'
            CREATE TABLE User (id TEXT PRIMARY KEY, name TEXT, email TEXT, role TEXT, approved INTEGER, counsellorId TEXT, permissions TEXT);
            CREATE TABLE Lead (id TEXT PRIMARY KEY, phone TEXT, name TEXT, city TEXT, source TEXT, status TEXT, score TEXT, language TEXT, isTest INTEGER, stream TEXT, ownerId TEXT, courseInterest TEXT, createdAt TEXT, updatedAt TEXT);
            CREATE TABLE Counsellor (id TEXT PRIMARY KEY, name TEXT, available INTEGER);
            CREATE TABLE FollowUp (id TEXT PRIMARY KEY, leadId TEXT, counsellorId TEXT, status TEXT, dueAt TEXT, reason TEXT, createdAt TEXT);
            CREATE TABLE WhatsAppMessage (id TEXT PRIMARY KEY, leadId TEXT, status TEXT, createdAt TEXT);
            CREATE TABLE Setting (key TEXT PRIMARY KEY, value TEXT);
            SQL);

        $now = Carbon::now('Asia/Kolkata')->utc()->toDateTimeString();
        DB::table('Lead')->insert([
            ['id' => 'l1', 'phone' => '8895165165', 'name' => '8895165165', 'city' => null, 'source' => 'browser-lab', 'status' => 'NEW', 'score' => 'UNQUALIFIED', 'language' => 'OR', 'isTest' => 1, 'stream' => null, 'ownerId' => null, 'courseInterest' => null, 'createdAt' => $now, 'updatedAt' => $now],
            ['id' => 'l2', 'phone' => '9876543210', 'name' => 'Ritesh Kumar', 'city' => 'Bhubaneswar', 'source' => 'website', 'status' => 'NEW', 'score' => 'HOT', 'language' => 'HI', 'isTest' => 0, 'stream' => 'Hotel Management', 'ownerId' => null, 'courseInterest' => 'BHM', 'createdAt' => $now, 'updatedAt' => $now],
        ]);
    }

    public function test_lab_page_renders_health_rows_prompts_and_deduped_lead_labels(): void
    {
        $admin = new User(['id' => 'adm', 'name' => 'Admin', 'email' => 'admin@test.local', 'role' => 'ADMIN', 'approved' => true]);

        $this->actingAs($admin)
            ->get('/admin/lab')
            ->assertOk()
            ->assertSee('id="lab-health-speech"', false)
            ->assertSee('lab-hdot loading', false)
            ->assertSee('Real human voice')
            ->assertSee('8895165165 · Test lead', false)
            ->assertDontSee('8895165165 · 8895165165', false)
            ->assertSee('Ritesh Kumar · 9876543210', false)
            ->assertSee('data-language="hi"', false)
            ->assertSee('data-prompt="Fees kitni hai?"', false)
            ->assertSee('id="lab-mic-2"', false)
            ->assertSee('id="lab-empty-template"', false)
            ->assertSee('id="lab-hangup" disabled', false)
            ->assertSee('/lab.js?v=3', false);
    }
}
