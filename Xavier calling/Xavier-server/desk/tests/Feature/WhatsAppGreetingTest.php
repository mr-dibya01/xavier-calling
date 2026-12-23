<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Services\WhatsApp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\BackupGlobals;
use Tests\TestCase;

#[BackupGlobals(true)]
class WhatsAppGreetingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'testing';
        config([
            'database.default' => 'watest',
            'database.connections.watest' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);
        Http::preventStrayRequests();
        $_SERVER['WHATSAPP_WEBHOOK_VERIFY_TOKEN'] = $_ENV['WHATSAPP_WEBHOOK_VERIFY_TOKEN'] = 'fake-hook';
        $_SERVER['WAUPER_CHANNEL_TOKEN'] = $_ENV['WAUPER_CHANNEL_TOKEN'] = 'fake-token';
        $_SERVER['WAUPER_PHONE_ID'] = $_ENV['WAUPER_PHONE_ID'] = 'fake-id';
        foreach ([
            'Setting (key TEXT PRIMARY KEY, value TEXT)',
            'Lead (id TEXT PRIMARY KEY, phone TEXT, consent INTEGER, isTest INTEGER, status TEXT, name TEXT, updatedAt TEXT, score TEXT)',
            'Note (id TEXT PRIMARY KEY, leadId TEXT, authorId TEXT, body TEXT, createdAt TEXT)',
            'WhatsAppMessage (id TEXT PRIMARY KEY, leadId TEXT, toPhone TEXT, template TEXT, body TEXT, sendAt TEXT, createdAt TEXT, status TEXT, lastError TEXT)',
        ] as $table) {
            DB::statement('CREATE TABLE '.$table);
        }
        DB::table('Lead')->insert(['id' => 'test', 'phone' => '+919876543210', 'name' => 'WhatsApp student', 'status' => 'CONTACTED', 'consent' => 1]);
    }

    private function hello()
    {
        $message = ['from' => '919876543210', 'id' => 'wamid.fake', 'type' => 'text', 'text' => ['body' => 'Hi']];

        return $this->postJson('/hooks/whatsapp', [
            'entry' => [['changes' => [['value' => ['messages' => [$message]]]]]],
        ], ['X-Hook-Token' => 'fake-hook']);
    }

    public function test_course_fees_are_sent_without_ai_or_callback(): void
    {
        Http::fake(['*/messages' => Http::response(['ok' => true])]);
        foreach (['PG diploma fees' => '₹94,000', 'Diploma fee' => '₹84,000', 'MHM ka fee kitna hai' => '₹1,64,000', 'बी एच एम फीस' => '₹2,94,000', 'ଆଡମିଶନ ଫି କେତେ' => ''] as $text => $amount) {
            $this->postJson('/hooks/whatsapp', ['phone' => '919876543210', 'text' => $text, 'message_id' => md5($text)], ['X-Hook-Token' => 'fake-hook'])
                ->assertOk()->assertJsonPath('intent', 'fee_enquiry');
            $body = DB::table('WhatsAppMessage')->orderByDesc('rowid')->value('body');
            preg_match_all('/₹[\d,]+/u', $body, $matches);
            $this->assertSame(array_values(array_filter([$amount, '₹34,000'])), $matches[0]);
        }
        $this->assertCount(5, Http::recorded(fn ($r) => ($r['type'] ?? '') === 'text'));
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/internal/whatsapp-turn'));
    }

    public function test_local_admissions_pdfs_are_sent_as_documents(): void
    {
        Http::fake(['*/media' => Http::response(['id' => '123456']), '*/messages' => Http::response(['ok' => true])]);
        foreach (['brochure' => 'xchm-prospectus-2026-27.pdf', 'catalog' => 'xchm-course-catalog-2026-27.pdf'] as $key => $file) {
            DB::table('Setting')->insert(['key' => $key.'Url', 'value' => '/docs/'.$file]);
            $result = WhatsApp::sendKit(Lead::firstOrFail(), [$key]);
            $this->assertSame([$key], $result['sent']);
            Http::assertSent(fn ($r) => str_ends_with($r->url(), '/media') && str_contains($r->body(), '%PDF-') && str_contains($r->body(), $file));
            Http::assertSent(fn ($r) => str_ends_with($r->url(), '/messages') && $r['type'] === 'document' && $r['document']['filename'] === $file && $r['document']['id'] === '123456');
        }
    }

    public function test_failed_upload_never_sends_loopback_link(): void
    {
        Http::fake(['*/media' => Http::response([], 400)]);
        $row = WhatsApp::queue(Lead::firstOrFail(), 'catalog', body: 'http://127.0.0.1:8146/docs/xchm-course-catalog-2026-27.pdf');
        WhatsApp::sendRow($row);
        $this->assertSame('FAILED', $row->status);
        Http::assertSentCount(1);
    }

    public function test_empty_agent_greeting_falls_back_once(): void
    {
        Http::fake(['*/internal/whatsapp-turn' => Http::response(['reply' => '', 'intent' => 'greeting']), '*/messages' => Http::response(['ok' => true])]);
        $this->hello()->assertOk();
        $this->hello()->assertJsonPath('duplicate', true);
        $this->assertDatabaseCount('WhatsAppMessage', 1);
        $this->assertDatabaseHas('WhatsAppMessage', ['status' => 'SENT', 'template' => 'whatsapp-reply']);
        Http::assertSent(fn ($request) => filled($request['text']['body'] ?? null));
    }

    public function test_paused_agent_does_not_trigger_fallback(): void
    {
        Http::fake(['*/internal/whatsapp-turn' => Http::response(['paused' => true]), '*/messages' => Http::response(['ok' => true])]);
        $this->hello()->assertJsonPath('paused', true);
        $this->assertDatabaseCount('WhatsAppMessage', 0);
    }

    public function test_agent_offline_during_staff_takeover(): void
    {
        DB::table('Note')->insert(['leadId' => 'test', 'authorId' => 'staff', 'body' => '#pause-ai']);
        Http::fake(['*/internal/whatsapp-turn' => Http::response([], 503), '*/messages' => Http::response(['ok' => true])]);
        $this->hello()->assertJsonPath('paused', true);
        $this->assertDatabaseCount('WhatsAppMessage', 0);
    }

    public function test_regular_greeting_uses_agent_reply(): void
    {
        Http::fake(['*/internal/whatsapp-turn' => Http::response(['reply' => 'Hello! Welcome.', 'intent' => 'greeting']), '*/messages' => Http::response(['ok' => true])]);
        $this->hello()->assertOk();
        Http::assertSent(fn ($request) => str_starts_with($request['text']['body'] ?? '', 'Hello! Welcome.'));
    }
}
