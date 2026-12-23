<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LiveFloorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'testing';
        config([
            'app.env' => 'testing',
            'session.driver' => 'array',
            'cache.default' => 'array',
            'database.default' => 'live_test',
            'database.connections.live_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        Http::preventStrayRequests();

        DB::connection()->getPdo()->exec(<<<'SQL'
            CREATE TABLE User (id TEXT PRIMARY KEY, name TEXT, email TEXT, role TEXT, approved INTEGER, counsellorId TEXT, permissions TEXT);
            CREATE TABLE Lead (id TEXT PRIMARY KEY, phone TEXT, name TEXT, city TEXT, source TEXT, status TEXT, score TEXT, ownerId TEXT, createdAt TEXT, updatedAt TEXT, courseInterest TEXT);
            CREATE TABLE Call (id TEXT PRIMARY KEY, leadId TEXT, counsellorId TEXT, startedAt TEXT, endedAt TEXT, durationSec INTEGER, direction TEXT, status TEXT, toNumber TEXT, fromNumber TEXT, outcome TEXT);
            CREATE TABLE FollowUp (id TEXT PRIMARY KEY, leadId TEXT, counsellorId TEXT, status TEXT, dueAt TEXT, reason TEXT, createdAt TEXT);
            CREATE TABLE CampusVisit (id TEXT PRIMARY KEY, leadId TEXT, status TEXT, createdAt TEXT, scheduledAt TEXT);
            CREATE TABLE Counsellor (id TEXT PRIMARY KEY, name TEXT, available INTEGER);
            CREATE TABLE WhatsAppMessage (id TEXT PRIMARY KEY, leadId TEXT, status TEXT, createdAt TEXT);
            CREATE TABLE Setting (key TEXT PRIMARY KEY, value TEXT);
            SQL);

        $ist = Carbon::now('Asia/Kolkata');
        $today10 = $ist->copy()->setTime(10, 0, 0)->utc()->toDateTimeString();
        $admittedAt = $ist->copy()->subDays(20)->setTime(10, 0, 0)->utc()->toDateTimeString();
        $dueAt = Carbon::now()->subHours(2)->utc()->toDateTimeString();

        DB::table('Counsellor')->insert(['id' => 'c1', 'name' => 'Meera Das', 'available' => 1]);
        DB::table('Lead')->insert([
            ['id' => 'l1', 'phone' => '9876543210', 'name' => 'Ritesh Kumar', 'city' => 'Bhubaneswar', 'source' => 'whatsapp', 'status' => 'NEW', 'score' => 'HOT', 'ownerId' => 'c1', 'createdAt' => $today10, 'updatedAt' => $today10],
            ['id' => 'l2', 'phone' => '9876543211', 'name' => 'Dibyaranjan Barik', 'city' => 'Cuttack', 'source' => 'website', 'status' => 'ENROLLED', 'score' => 'WARM', 'ownerId' => 'c1', 'createdAt' => $admittedAt, 'updatedAt' => $admittedAt],
        ]);
        DB::table('Call')->insert([
            'id' => 'call1', 'leadId' => 'l1', 'counsellorId' => 'c1',
            'startedAt' => $ist->copy()->setTime(11, 0, 0)->utc()->toDateTimeString(),
            'endedAt' => $ist->copy()->setTime(11, 2, 5)->utc()->toDateTimeString(),
            'durationSec' => 125, 'direction' => 'OUTBOUND', 'status' => 'COMPLETED',
            'toNumber' => '9876543210', 'fromNumber' => '1800', 'outcome' => 'INTERESTED',
        ]);
        DB::table('FollowUp')->insert([
            'id' => 'f1', 'leadId' => 'l1', 'counsellorId' => 'c1', 'status' => 'PENDING',
            'dueAt' => $dueAt, 'reason' => 'Call could not be bridged. Counsellor callback.', 'createdAt' => $dueAt,
        ]);
        DB::table('CampusVisit')->insert([
            'id' => 'v1', 'leadId' => 'l1', 'status' => 'BOOKED',
            'createdAt' => $today10, 'scheduledAt' => $ist->copy()->addDay()->setTime(11, 0, 0)->utc()->toDateTimeString(),
        ]);
        DB::table('WhatsAppMessage')->insert([
            'id' => 'w1', 'leadId' => 'l1', 'status' => 'SENT', 'createdAt' => $today10,
        ]);
    }

    private function admin(): User
    {
        return new User(['id' => 'adm', 'name' => 'Admin', 'email' => 'admin@test.local', 'role' => 'ADMIN', 'approved' => true]);
    }

    public function test_live_floor_page_renders_the_interactive_sections(): void
    {
        $this->actingAs($this->admin())
            ->get('/live')
            ->assertOk()
            ->assertSee('Latest calls')
            ->assertSee('Who needs a call')
            ->assertSee('Team today')
            ->assertSee('Aaj kya hua')
            ->assertSee('Ritesh Kumar')
            ->assertSee('Dibyaranjan Barik')
            ->assertSee('Meera Das')
            ->assertSee('id="kpi-seatbar"', false)
            ->assertSee('id="adm-chart"', false)
            ->assertSee('id="call-tabs"', false)
            ->assertSee('id="activity-rows"', false)
            ->assertDontSee('title="Open student file"', false)
            ->assertSee('/live-floor.js?v=2', false);
    }

    public function test_live_feed_surfaces_stats_for_the_dashboard(): void
    {
        $res = $this->actingAs($this->admin())->getJson('/live/feed')->assertOk();

        $res->assertJsonStructure([
            'liveCount', 'todayLeads', 'yesterdayLeads', 'enrolled', 'target', 'seatPct',
            'overdueCount', 'overdueNew', 'hot', 'liveOutbound', 'liveInbound',
            'callStats' => ['connected', 'noAnswer', 'busy', 'failed', 'other', 'total', 'avgDuration'],
            'sources', 'months', 'monthly', 'counsellors', 'activity', 'overdue', 'activities',
        ])
            ->assertJsonPath('todayLeads', 1)
            ->assertJsonPath('enrolled', 1)
            ->assertJsonPath('target', 160)
            ->assertJsonPath('overdueCount', 1)
            ->assertJsonPath('overdueNew', 1)
            ->assertJsonPath('hot', 1)
            ->assertJsonPath('callStats.connected', 1)
            ->assertJsonPath('callStats.total', 1)
            ->assertJsonPath('counsellors.0.name', 'Meera Das')
            ->assertJsonPath('counsellors.0.admitted', 1)
            ->assertJsonPath('activity.0.name', 'Ritesh Kumar');
    }

    public function test_live_feed_honours_the_date_parameter(): void
    {
        $yesterday = Carbon::now('Asia/Kolkata')->subDay()->toDateString();

        $this->actingAs($this->admin())
            ->getJson('/live/feed?date='.$yesterday)
            ->assertOk()
            ->assertJsonPath('date', $yesterday)
            ->assertJsonPath('todayLeads', 0)
            ->assertJsonPath('callStats.total', 0);
    }
}
