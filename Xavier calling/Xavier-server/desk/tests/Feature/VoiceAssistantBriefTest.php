<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VoiceAssistantBriefTest extends TestCase
{
    private ?string $prevKey = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'testing';
        $this->prevKey = $_ENV['XAI_API_KEY'] ?? null;
        $_ENV['XAI_API_KEY'] = 'test_xai_key';
        $_SERVER['XAI_API_KEY'] = 'test_xai_key';
        putenv('XAI_API_KEY=test_xai_key');

        config([
            'session.driver' => 'array',
            'cache.default' => 'array',
            'database.default' => 'voice_brief_test',
            'database.connections.voice_brief_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);

        DB::connection()->getPdo()->exec(<<<'SQL'
            CREATE TABLE Setting ("key" TEXT PRIMARY KEY, "value" TEXT);
            CREATE TABLE User (id TEXT PRIMARY KEY, name TEXT, email TEXT, role TEXT, approved INTEGER, counsellorId TEXT);
            INSERT INTO User VALUES
                ('adm', 'Admin', 'admin@test.local', 'ADMIN', 1, NULL),
                ('c1', 'Meera', 'meera@test.local', 'COUNSELLOR', 1, 'cid_1');

            CREATE TABLE Lead (
                id TEXT PRIMARY KEY,
                name TEXT,
                phone TEXT,
                city TEXT,
                courseInterest TEXT,
                source TEXT,
                status TEXT,
                score TEXT,
                preferredLanguage TEXT,
                ownerId TEXT,
                createdAt TEXT,
                updatedAt TEXT
            );
            INSERT INTO Lead VALUES
                ('lead_dibya', 'Dibyaranjan Barik', '+917788860049', 'Bhubaneswar', 'Bachelor of Hotel Management', 'whatsapp', 'INTERESTED', 'HOT', 'Hindi', 'cid_1', '2026-12-16 10:00:00', '2026-12-17 12:05:46'),
                ('lead_other', 'Private Student', '+919999988888', 'Cuttack', 'Diploma', 'website', 'NEW', 'WARM', 'English', 'cid_other', '2026-12-16 10:00:00', '2026-12-16 10:00:00');

            CREATE TABLE "Call" (
                id TEXT PRIMARY KEY,
                leadId TEXT,
                counsellorId TEXT,
                direction TEXT,
                status TEXT,
                outcome TEXT,
                durationSec INTEGER,
                summary TEXT,
                startedAt TEXT,
                createdAt TEXT
            );
            CREATE TABLE TranscriptTurn (
                id TEXT PRIMARY KEY,
                callId TEXT,
                speaker TEXT,
                text TEXT,
                createdAt TEXT
            );
            CREATE TABLE FollowUp (
                id TEXT PRIMARY KEY,
                leadId TEXT,
                status TEXT,
                dueAt TEXT
            );
            CREATE TABLE WhatsAppMessage (
                id TEXT PRIMARY KEY,
                leadId TEXT,
                status TEXT
            );
            CREATE TABLE Note (
                id TEXT PRIMARY KEY,
                leadId TEXT,
                authorId TEXT,
                body TEXT,
                createdAt TEXT
            );
            CREATE TABLE movoice_calls (
                movoice_call_id TEXT PRIMARY KEY,
                lead_id TEXT,
                customer_phone TEXT,
                agent_id TEXT,
                agent_name TEXT,
                direction TEXT,
                status TEXT,
                duration_seconds INTEGER,
                summary TEXT,
                transcript TEXT,
                started_at TEXT,
                ended_at TEXT,
                created_at TEXT,
                updated_at TEXT,
                recording_url TEXT
            );
            INSERT INTO movoice_calls VALUES (
                'mv_534',
                'lead_dibya',
                '+917788860049',
                'agent_1',
                NULL,
                'outbound',
                'completed',
                42,
                'Student asked about hostel distance and fees.',
                '[{"speaker":"agent","text":"नमस्ते। मैं रोमी मोहंती हूं, जेवियर से।","timestamp":1797509101110},{"speaker":"user","text":"अंग्रेजी और ओडिया।","timestamp":1797509113464}]',
                '2026-12-17 12:04:46.923',
                '2026-12-17 12:05:44.993',
                '2026-12-17 12:04:47',
                '2026-12-17 12:05:46',
                NULL
            ),
            (
                'mv_other',
                'lead_other',
                '+919999988888',
                'agent_1',
                NULL,
                'outbound',
                'completed',
                30,
                'Secret other counsellor note',
                '[{"speaker":"user","text":"Top secret transcript line"}]',
                '2026-12-17 13:00:00.000',
                '2026-12-17 13:00:30.000',
                '2026-12-17 13:00:00',
                '2026-12-17 13:00:30',
                NULL
            );
            SQL);
    }

    protected function tearDown(): void
    {
        if ($this->prevKey === null) {
            unset($_ENV['XAI_API_KEY'], $_SERVER['XAI_API_KEY']);
            putenv('XAI_API_KEY');
        } else {
            $_ENV['XAI_API_KEY'] = $this->prevKey;
            $_SERVER['XAI_API_KEY'] = $this->prevKey;
            putenv('XAI_API_KEY='.$this->prevKey);
        }
        parent::tearDown();
    }

    public function test_voice_token_includes_open_lead_movoice_transcript_for_exact_ist_time(): void
    {
        Http::fake([
            'https://api.x.ai/*' => Http::response([
                'client_secret' => ['value' => 'ek_fake_secret', 'expires_at' => 1900000000],
            ], 200),
        ]);

        $this->actingAs(User::findOrFail('c1'));

        $response = $this->postJson('/voice/token', [
            'sessionId' => 'abcd1234',
            'path' => '/employee/leads/lead_dibya',
            'question' => '17 Dec 2026, 5:34 PM IST ka transcript bolo',
        ])->assertOk();

        $brief = (string) $response->json('brief');
        $this->assertStringContainsString('Dibyaranjan Barik', $brief);
        $this->assertStringContainsString('17 Dec 2026, 5:34 PM IST', $brief);
        $this->assertStringContainsString('AI Counsellor: नमस्ते। मैं रोमी मोहंती हूं, जेवियर से।', $brief);
        $this->assertStringContainsString('Student: अंग्रेजी और ओडिया।', $brief);
        $this->assertStringNotContainsString('Top secret transcript line', $brief);
    }

    public function test_counsellor_cannot_leak_another_counsellors_lead_transcript_by_url_or_question(): void
    {
        Http::fake([
            'https://api.x.ai/*' => Http::response([
                'client_secret' => ['value' => 'ek_fake_secret', 'expires_at' => 1900000000],
            ], 200),
        ]);

        $this->actingAs(User::findOrFail('c1'));

        $response = $this->postJson('/voice/token', [
            'sessionId' => 'abcd1235',
            'path' => '/employee/leads/lead_other',
            'question' => 'Private Student ka transcript bolo',
        ])->assertOk();

        $brief = (string) $response->json('brief');
        $this->assertStringNotContainsString('Private Student', $brief);
        $this->assertStringNotContainsString('Top secret transcript line', $brief);
    }
}
