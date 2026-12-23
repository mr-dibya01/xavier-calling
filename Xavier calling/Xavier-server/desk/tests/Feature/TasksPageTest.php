<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TasksPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'testing';
        config([
            'app.env' => 'testing',
            'session.driver' => 'array',
            'cache.default' => 'array',
            'database.default' => 'task_test',
            'database.connections.task_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        Http::preventStrayRequests();

        DB::connection()->getPdo()->exec(<<<'SQL'
            CREATE TABLE User (id TEXT PRIMARY KEY, name TEXT, email TEXT, role TEXT, approved INTEGER, counsellorId TEXT, permissions TEXT);
            CREATE TABLE Lead (id TEXT PRIMARY KEY, phone TEXT, name TEXT, city TEXT, source TEXT, status TEXT, score TEXT, language TEXT, stream TEXT, ownerId TEXT, courseInterest TEXT, createdAt TEXT, updatedAt TEXT);
            CREATE TABLE Counsellor (id TEXT PRIMARY KEY, name TEXT, available INTEGER);
            CREATE TABLE FollowUp (id TEXT PRIMARY KEY, leadId TEXT, counsellorId TEXT, status TEXT, dueAt TEXT, completedAt TEXT, reason TEXT, createdAt TEXT);
            CREATE TABLE CampusVisit (id TEXT PRIMARY KEY, leadId TEXT, status TEXT, scheduledAt TEXT, createdAt TEXT);
            CREATE TABLE Call (id TEXT PRIMARY KEY, leadId TEXT, counsellorId TEXT, startedAt TEXT, endedAt TEXT, durationSec INTEGER, direction TEXT, status TEXT);
            CREATE TABLE WhatsAppMessage (id TEXT PRIMARY KEY, leadId TEXT, status TEXT, createdAt TEXT);
            CREATE TABLE Setting (key TEXT PRIMARY KEY, value TEXT);
            SQL);

        $ist = Carbon::now('Asia/Kolkata');
        $yesterday = $ist->copy()->subDay()->setTime(13, 49)->utc()->toDateTimeString();
        $doneToday = $ist->copy()->setTime(10, 0)->utc()->toDateTimeString();
        $now = $ist->utc()->toDateTimeString();

        DB::table('Counsellor')->insert(['id' => 'c1', 'name' => 'Meera Das', 'available' => 1]);
        DB::table('Lead')->insert([
            'id' => 'l1', 'phone' => '8895165165', 'name' => 'Ritesh', 'city' => null, 'source' => 'website',
            'status' => 'NEW', 'score' => 'HOT', 'language' => 'HI', 'stream' => null, 'ownerId' => 'c1',
            'courseInterest' => 'BHM', 'createdAt' => $now, 'updatedAt' => $now,
        ]);
        DB::table('FollowUp')->insert([
            ['id' => 'f1', 'leadId' => 'l1', 'counsellorId' => 'c1', 'status' => 'PENDING', 'dueAt' => $yesterday, 'completedAt' => null, 'reason' => 'Call could not be bridged. Counsellor callback.', 'createdAt' => $yesterday],
            ['id' => 'f2', 'leadId' => 'l1', 'counsellorId' => 'c1', 'status' => 'DONE', 'dueAt' => $doneToday, 'completedAt' => $doneToday, 'reason' => 'Initial enquiry call', 'createdAt' => $doneToday],
        ]);
    }

    public function test_tasks_page_renders_aligned_rows_with_tinted_two_letter_avatars(): void
    {
        $admin = new User(['id' => 'adm', 'name' => 'Admin', 'email' => 'admin@test.local', 'role' => 'ADMIN', 'approved' => true]);

        $this->actingAs($admin)
            ->get('/employee')
            ->assertOk()
            ->assertSee('task-row', false)
            ->assertSee('data-bucket="overdue"', false)
            ->assertSee('>RI</i>', false)
            ->assertSee('style="background:#', false)
            ->assertSee('Counsellor callback', false)
            ->assertSee('task-call', false)
            ->assertSee('task-meter is-empty', false)
            ->assertSee('task-empty-state', false);
    }
}
