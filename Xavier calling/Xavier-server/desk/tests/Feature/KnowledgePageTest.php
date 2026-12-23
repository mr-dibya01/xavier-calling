<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KnowledgePageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'testing';
        config([
            'app.env' => 'testing',
            'session.driver' => 'array',
            'cache.default' => 'array',
            'database.default' => 'know_test',
            'database.connections.know_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        Http::preventStrayRequests();

        DB::connection()->getPdo()->exec(<<<'SQL'
            CREATE TABLE User (id TEXT PRIMARY KEY, name TEXT, email TEXT, role TEXT, approved INTEGER, counsellorId TEXT, permissions TEXT);
            CREATE TABLE Lead (id TEXT PRIMARY KEY, phone TEXT, name TEXT, status TEXT, score TEXT, ownerId TEXT, createdAt TEXT, updatedAt TEXT);
            CREATE TABLE Course (id TEXT PRIMARY KEY, name TEXT, fees TEXT, eligibility TEXT, duration TEXT, seats TEXT, intake TEXT, description TEXT, createdAt TEXT, updatedAt TEXT);
            CREATE TABLE KnowledgeArticle (id TEXT PRIMARY KEY, title TEXT, category TEXT, body TEXT, createdAt TEXT, updatedAt TEXT);
            CREATE TABLE Counsellor (id TEXT PRIMARY KEY, name TEXT, available INTEGER);
            CREATE TABLE FollowUp (id TEXT PRIMARY KEY, leadId TEXT, counsellorId TEXT, status TEXT, dueAt TEXT, reason TEXT, createdAt TEXT);
            CREATE TABLE WhatsAppMessage (id TEXT PRIMARY KEY, leadId TEXT, status TEXT, createdAt TEXT);
            CREATE TABLE Setting (key TEXT PRIMARY KEY, value TEXT);
            SQL);

        $now = Carbon::now('Asia/Kolkata')->utc()->toDateTimeString();
        DB::table('Course')->insert([
            ['id' => 'c1', 'name' => 'Bachelor of Hotel Management', 'fees' => '₹2,94,000 course fee. At admission: ₹34,000.', 'eligibility' => '12th in any stream with at least 50%, passed or appearing.', 'duration' => '3 years', 'seats' => '120', 'intake' => '2026-27', 'description' => 'A three year full time programme covering front office, food production, food and beverage service, housekeeping and hotel administration with industrial training in reputed hotels.', 'createdAt' => $now, 'updatedAt' => $now],
            ['id' => 'c2', 'name' => 'Diploma in Hotel Management', 'fees' => '₹84,000 course fee. At admission: ₹34,000.', 'eligibility' => '12th in any stream with at least 45%, passed or appearing.', 'duration' => '1 year', 'seats' => '40', 'intake' => '2026-27', 'description' => 'One year diploma.', 'createdAt' => $now, 'updatedAt' => $now],
        ]);
        DB::table('KnowledgeArticle')->insert([
            ['id' => 'a1', 'title' => 'Hostel aur mess ki suvidha', 'category' => 'hostel', 'body' => str_repeat('Hostel aur mess ki suvidha campus ke andar hi uplabdh hai, jahan students ko surakshit aur shant vatavaran milta hai. ', 4), 'createdAt' => $now, 'updatedAt' => $now],
            ['id' => 'a2', 'title' => 'What is the course fee?', 'category' => 'fees', 'body' => 'Bachelor ki fees ₹2,94,000 hai, admission ke samay ₹34,000 dena hota hai.', 'createdAt' => $now, 'updatedAt' => $now],
        ]);
    }

    public function test_knowledge_page_renders_premium_hero_cards_and_dialogs(): void
    {
        $admin = new User(['id' => 'adm', 'name' => 'Admin', 'email' => 'admin@test.local', 'role' => 'ADMIN', 'approved' => true]);

        $this->actingAs($admin)
            ->get('/admin/knowledge')
            ->assertOk()
            ->assertSee('What Priya knows, word for word.')
            ->assertSee('know-hero-stats', false)
            ->assertSee('Bachelor of Hotel Management')
            ->assertSee('2,94,000 course fee')
            ->assertSee('know-add-card', false)
            ->assertSee('id="know-count"', false)
            ->assertSee('know-expand', false)
            ->assertSee('data-cat="fees"', false)
            ->assertSee('data-cat="hostel"', false)
            ->assertSee('id="course-c1"', false)
            ->assertSee('id="article-a1"', false)
            ->assertSee('id="new-course"', false)
            ->assertSee('id="new-article"', false);
    }
}
