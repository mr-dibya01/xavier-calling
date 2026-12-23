<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HomeDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'testing';
        config([
            'app.env' => 'testing',
            'session.driver' => 'array',
            'cache.default' => 'array',
            'database.default' => 'home_test',
            'database.connections.home_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        Http::preventStrayRequests();

        DB::connection()->getPdo()->exec(<<<'SQL'
            CREATE TABLE User (id TEXT PRIMARY KEY, name TEXT, email TEXT, role TEXT, approved INTEGER, counsellorId TEXT, permissions TEXT);
            CREATE TABLE Lead (id TEXT PRIMARY KEY, phone TEXT, name TEXT, email TEXT, city TEXT, source TEXT, status TEXT, score TEXT, language TEXT, stream TEXT, ownerId TEXT, courseInterest TEXT, createdAt TEXT, updatedAt TEXT);
            CREATE TABLE Counsellor (id TEXT PRIMARY KEY, name TEXT);
            CREATE TABLE FollowUp (id TEXT PRIMARY KEY, leadId TEXT, counsellorId TEXT, status TEXT, dueAt TEXT, reason TEXT, createdAt TEXT);
            CREATE TABLE WhatsAppMessage (id TEXT PRIMARY KEY, leadId TEXT, status TEXT, createdAt TEXT);
            CREATE TABLE Call (id TEXT PRIMARY KEY, leadId TEXT, counsellorId TEXT, startedAt TEXT, endedAt TEXT, durationSec INTEGER, direction TEXT, status TEXT);
            CREATE TABLE Setting (key TEXT PRIMARY KEY, value TEXT);
            SQL);

        $ist = Carbon::now('Asia/Kolkata');
        $today10 = $ist->copy()->setTime(10, 0, 0)->utc()->toDateTimeString();
        $twoDaysAgo = $ist->copy()->subDays(2)->setTime(10, 0, 0)->utc()->toDateTimeString();
        $dueAt = Carbon::now()->subHours(2)->utc()->toDateTimeString();

        DB::table('Counsellor')->insert(['id' => 'c1', 'name' => 'Meera Das']);
        DB::table('Lead')->insert([
            ['id' => 'l1', 'phone' => '9876543210', 'name' => 'Ritesh Kumar', 'email' => 'ritesh@test.local', 'city' => 'Bhubaneswar', 'source' => 'whatsapp', 'status' => 'NEW', 'score' => 'HOT', 'language' => 'HI', 'stream' => 'Hotel Management', 'ownerId' => 'c1', 'courseInterest' => 'BHM', 'createdAt' => $today10, 'updatedAt' => $today10],
            ['id' => 'l2', 'phone' => '9876543211', 'name' => 'Dibyaranjan Barik', 'email' => 'dibya@test.local', 'city' => 'Cuttack', 'source' => 'website', 'status' => 'ENROLLED', 'score' => 'WARM', 'language' => 'OR', 'stream' => 'Hotel Management', 'ownerId' => 'c1', 'courseInterest' => 'BSc HM', 'createdAt' => $twoDaysAgo, 'updatedAt' => $twoDaysAgo],
        ]);
        DB::table('Call')->insert([
            'id' => 'call1', 'leadId' => 'l1', 'counsellorId' => 'c1',
            'startedAt' => $ist->copy()->setTime(11, 0, 0)->utc()->toDateTimeString(),
            'endedAt' => $ist->copy()->setTime(11, 2, 5)->utc()->toDateTimeString(),
            'durationSec' => 125, 'direction' => 'OUTBOUND', 'status' => 'COMPLETED',
        ]);
        DB::table('FollowUp')->insert([
            'id' => 'f1', 'leadId' => 'l1', 'counsellorId' => 'c1', 'status' => 'PENDING',
            'dueAt' => $dueAt, 'reason' => 'Callback ke baad confirm karna hai', 'createdAt' => $dueAt,
        ]);
        DB::table('WhatsAppMessage')->insert([
            'id' => 'w1', 'leadId' => 'l1', 'status' => 'QUEUED', 'createdAt' => $today10,
        ]);
    }

    private function admin(): User
    {
        return new User(['id' => 'adm', 'name' => 'Admin', 'email' => 'admin@test.local', 'role' => 'ADMIN', 'approved' => true]);
    }

    public function test_home_page_renders_original_sections_and_clickable_charts(): void
    {
        $this->actingAs($this->admin())
            ->get('/')
            ->assertOk()
            ->assertSee('Seats remaining')
            ->assertSee('Ritesh Kumar')
            ->assertSee('Which source come from')
            ->assertDontSee('Where leads come from')
            ->assertSee('How a student reaches a seat')
            ->assertSee('They arrive')
            ->assertSee('home-btn gold', false)
            ->assertSee('class="path-card', false)
            ->assertSee('id="path-tour-btn"', false)
            ->assertDontSee('home-btn primary', false)
            ->assertDontSee('path-row', false)
            ->assertSee('id="dash-filter-toggle"', false)
            ->assertSee('id="path-spotlight"', false)
            ->assertSee('id="path-studio"', false)
            ->assertDontSee('/home.js', false)
            ->assertDontSee('href="tel:', false)
            ->assertSee('status=NEW', false)
            ->assertSee('value="whatsapp"', false)
            ->assertSee('score=HOT', false)
            ->assertSee('class="dash-bar is-zero"', false)
            ->assertSee('home-seat-grid', false)
            ->assertSee('0 / 60 seats', false)
            ->assertSee('0 / 30 seats', false)
            ->assertSee('1 / 210 filled', false);
    }

    public function test_home_status_filter_narrows_table(): void
    {
        $this->actingAs($this->admin())
            ->get('/?status=ENROLLED')
            ->assertOk()
            ->assertSee('Dibyaranjan Barik')
            ->assertSee('status-enrolled', false)
            ->assertDontSee('Ritesh Kumar');
    }
}
