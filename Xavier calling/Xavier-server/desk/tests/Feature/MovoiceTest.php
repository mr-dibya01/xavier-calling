<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\MovoiceCall;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class MovoiceTest extends TestCase
{
    private const BASE = 'https://provider.test/api/v1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'testing';
        config([
            'app.env' => 'testing',
            'session.driver' => 'array',
            'cache.default' => 'array',
            'database.default' => 'mvtest',
            'database.connections.mvtest' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'services.movoice' => ['base' => self::BASE, 'agent' => 'a1', 'key' => 'fake-key', 'secret' => 'test-secret'],
        ]);
        Http::preventStrayRequests();
        DB::statement('CREATE TABLE Lead (id TEXT PRIMARY KEY, phone TEXT, name TEXT, consent INTEGER, ownerId TEXT)');
        DB::table('Lead')->insert(['id' => 'l1', 'phone' => '9876543210', 'name' => 'Test', 'consent' => 1]);
        (require database_path('migrations/2026_12_16_000001_create_movoice_calls_table.php'))->up();
    }

    private function deliver(string $raw, int $age = 0, string $secret = 'test-secret')
    {
        $ts = (string) (now()->timestamp - $age);

        return $this->call('POST', '/movoice/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_MOVOICE_TIMESTAMP' => $ts,
            'HTTP_X_MOVOICE_EVENT' => 'call.completed',
            'HTTP_X_MOVOICE_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$raw, $secret),
        ], $raw);
    }

    public function test_leads_call_uses_movoice_and_only_create_errors_reopen_the_dialog(): void
    {
        DB::connection()->getPdo()->exec('
            CREATE TABLE Counsellor(id,name);
            CREATE TABLE Setting(key,value);
            CREATE TABLE User(id,name,email,approved,role);
            CREATE TABLE Course(name);
            CREATE TABLE WhatsAppMessage(leadId,status);
            CREATE TABLE FollowUp(leadId,status,dueAt);
            ALTER TABLE Lead ADD COLUMN createdAt TEXT;
            ALTER TABLE Lead ADD COLUMN updatedAt TEXT;
            ALTER TABLE Lead ADD COLUMN courseInterest TEXT;
            ALTER TABLE Lead ADD COLUMN city TEXT;
            ALTER TABLE Lead ADD COLUMN source TEXT;
            ALTER TABLE Lead ADD COLUMN status TEXT DEFAULT "NEW";
            ALTER TABLE Lead ADD COLUMN score TEXT DEFAULT "HOT";
        ');
        $this->actingAs(new User(['id' => 'admin', 'role' => 'ADMIN', 'name' => 'Test Admin', 'approved' => true]));
        $list = '/employee/leads';
        $this->get($list)->assertOk()->assertSee('action="/employee/leads/l1/movoice"', false)
            ->assertDontSee('action="/employee/leads/l1/dial"', false);
        Http::fake(['*' => Http::response(['error' => ['message' => 'Test call refused']], 422)]);
        $this->from($list)->post($list.'/l1/movoice')->assertRedirect($list)->assertSessionHasErrors('movoice');
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->get($list)->assertOk()->assertSee('Test call refused')->assertSee('const leadFormFailed = false;', false);
        $this->from($list)->post($list, ['_lead_form' => 'create'])->assertSessionHasErrors('name');
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->get($list)->assertOk()->assertSee('const leadFormFailed = true;', false);
        config(['services.movoice.key' => null]);
        $this->get($list)->assertOk()->assertSee('action="/employee/leads/l1/dial"', false);
        Http::assertSentCount(1);
    }

    public function test_signed_in_lead_page_shows_call_action_without_credentials_in_html(): void
    {
        DB::connection()->getPdo()->exec('
            CREATE TABLE Note(leadId,createdAt);
            CREATE TABLE Counsellor(id,name);
            CREATE TABLE Setting(key,value);
            CREATE TABLE User(id, name, email, approved, role);
            CREATE TABLE WhatsAppMessage(leadId,status,createdAt);
            CREATE TABLE FollowUp(leadId,status,dueAt);
            CREATE TABLE CampusVisit(leadId,scheduledAt);
            CREATE TABLE Call(leadId,startedAt);
            ALTER TABLE Lead ADD COLUMN status TEXT DEFAULT "NEW";
            ALTER TABLE Lead ADD COLUMN score TEXT DEFAULT "HOT";
        ');
        $this->actingAs(new User(['id' => 'admin', 'role' => 'ADMIN', 'name' => 'Demo']))
            ->get('/employee/leads/l1')->assertOk()->assertSee('Call with AI')
            ->assertSee('/employee/leads/l1/movoice')->assertSee('Movoice AI calls')
            ->assertDontSee('fake-key')->assertDontSee('test-secret');
    }

    public function test_raw_signature_and_duplicate_completion(): void
    {
        $raw = '{ "event": "call.completed", "id": "c1", "context_data":{"crmLeadId":"l1"},
            "agent":{"id":"a1"},"agent_name":"Romi","duration_seconds":75,"summary":"Visit <script>",
            "timestamp":"2026-12-16T10:13:20.000Z","transcript":[{"speaker":"agent","text":"Hi"},{"speaker":"user","text":"Hello"}]}';
        $this->deliver($raw, 0, 'wrong')->assertUnauthorized();
        $this->deliver($raw, 301)->assertUnauthorized();
        $this->deliver($raw, -301)->assertUnauthorized();
        $this->assertDatabaseCount('movoice_calls', 0);
        $this->deliver($raw)->assertOk();
        $this->deliver($raw)->assertOk();
        $this->deliver('{"event":"call.completed","id":"c1"}')->assertOk();
        MovoiceCall::record(['id' => 'c1', 'startedAt' => 1765880000000], initiated: true);
        $this->assertDatabaseCount('movoice_calls', 1);
        $this->assertDatabaseHas('movoice_calls', ['lead_id' => 'l1', 'status' => 'completed', 'duration_seconds' => 75]);
        $this->view('employee.movoice-calls', ['lead' => Lead::first(), 'movoiceCalls' => MovoiceCall::history('l1')])
            ->assertSee('Romi')->assertSee('1m 15s')->assertSee('Agent:')->assertSee('Customer:')->assertSee('Visit <script>');
        config(['services.movoice.secret' => '']);
        $this->deliver($raw, 0, '')->assertUnauthorized();
    }

    public function test_no_synthetic_player_when_only_transcript_exists(): void
    {
        MovoiceCall::record(['id'=>'c1','contextData'=>['crmLeadId'=>'l1'],'transcript'=>[['speaker'=>'agent','text'=>'Hello']]]);
        $this->view('employee.movoice-calls', ['lead'=>Lead::first(),'movoiceCalls'=>MovoiceCall::history('l1')])
            ->assertSee('Original recording unavailable.')->assertSee('Hello')
            ->assertDontSee('<audio', false)->assertDontSee('AI playback')->assertDontSee('tr-toggle');
        $this->actingAs(new User(['id'=>'admin','role'=>'ADMIN']));
        $this->get('/employee/leads/l1/movoice/c1/playback')->assertNotFound();
        $this->post('/employee/leads/l1/movoice/c1/read/0')->assertNotFound();
        $this->get('/employee/calls/c1/audio')->assertNotFound();
    }

    public function test_reader_preserves_long_lines_and_omits_hidden_state(): void
    {
        $text = str_repeat('नमस्ते ', 120).'end';
        $lines = \App\Services\CallVoice::readableLines([['text' => '__FLOW_STATE__:x'], ['text' => ' '], ['text' => $text]]);
        $this->assertSame($text, implode(' ', array_column($lines, 'text')));
        $this->assertLessThanOrEqual(450, max(array_map('mb_strlen', array_column($lines, 'text'))));
    }

    public function test_recording_published_after_transcript_is_attached_without_losing_text(): void
    {
        (require database_path('migrations/2026_12_17_180000_add_movoice_recording_url.php'))->up();
        MovoiceCall::record(['id'=>'late','transcript'=>[['speaker'=>'agent','text'=>'Hello']]]);
        Http::fake(['*'=>Http::response(['success'=>true,'data'=>[
            ['id'=>'late','agentId'=>'a1','recordingUrl'=>'https://provider.test/late.wav'],
        ]])]);
        $this->artisan('movoice:poll')->assertSuccessful();
        $call = MovoiceCall::findOrFail('late');
        $this->assertSame('https://provider.test/late.wav', $call->recording_url);
        $this->assertSame('Hello', $call->transcript[0]['text']);
    }

    public function test_reader_increases_warmth_and_slows_down_for_fees(): void
    {
        $welcome = \App\Services\TranscriptDelivery::plan('नमस्ते। मैं रोमी हूँ।', false);
        $fees = \App\Services\TranscriptDelivery::plan('इस कोर्स की फीस', false);
        $this->assertGreaterThan($fees['pitch'], $welcome['pitch']);
        $this->assertGreaterThan($fees['pace'], $welcome['pace']);
        $this->assertSame('नमस्ते! मैं रोमी हूँ।', $welcome['plain']);
        $this->assertSame('क्या इसमें यूनिफॉर्म मिलता है?', \App\Services\TranscriptDelivery::plan('क्या इसमें यूनिफॉर्म मिलता है।', true)['plain']);
    }

    public function test_only_original_recording_is_shown(): void
    {
        (require database_path('migrations/2026_12_17_180000_add_movoice_recording_url.php'))->up();
        $raw = '{"event":"call.completed","id":"rec1","context_data":{"crmLeadId":"l1"},"recording_url":"https://provider.test/recording.mp3","transcript":[{"speaker":"agent","text":"Hello"}]}';
        $this->deliver($raw)->assertOk();
        $this->view('employee.movoice-calls', ['lead' => Lead::first(), 'movoiceCalls' => MovoiceCall::history('l1')])
            ->assertSeeInOrder(['Original recording', 'https://provider.test/recording.mp3', 'Hello'])->assertDontSee('AI playback')->assertDontSee('tr-toggle');
    }

    public function test_dial_is_scoped_and_requires_consent(): void
    {
        Http::fake();
        $path = '/employee/leads/l1/movoice';
        $this->post($path)->assertRedirect('/login');
        $this->actingAs(new User(['id' => 'other', 'role' => 'COUNSELLOR', 'counsellorId' => 'other']))->post($path)->assertNotFound();
        DB::table('Lead')->update(['consent' => 0]);
        $this->actingAs(new User(['id' => 'admin', 'role' => 'ADMIN']))->post($path)->assertSessionHasErrors('movoice');
        Http::assertNothingSent();
    }

    public function test_dial_retries_with_same_key_and_poller_completes_initiated_call(): void
    {
        Sleep::fake();
        $call = ['id' => 'c1', 'agentId' => 'a1', 'status' => 'completed', 'contextData' => ['crmLeadId' => 'l1'], 'duration' => 90,
            'phoneNumber' => '+919876543210', 'startedAt' => 1765879873000, 'completedAt' => 1765880000000];
        Http::fakeSequence()
            ->push([], 429, ['Retry-After' => '3'])
            ->push([], 503)
            ->push(['success' => true, 'data' => ['id' => 'c1', 'status' => 'initiated']], 201)
            ->push(['success' => true, 'data' => [$call], 'meta' => ['pagination' => ['hasMore' => true, 'cursor' => 'next']]])
            ->push(['success' => true, 'data' => $call + ['summary' => 'Visit', 'transcript' => [['speaker' => 'agent', 'text' => 'Hello']]]])
            ->push(['success' => true, 'data' => [['id' => 'a1', 'name' => 'Romi']]])
            ->push(['success' => true, 'data' => []])
            ->push(['success' => true, 'data' => [$call]]);
        $this->actingAs(new User(['id' => 'admin', 'role' => 'ADMIN']))->post('/employee/leads/l1/movoice')
            ->assertRedirect('/employee/leads/l1#ai-calls');
        $this->assertDatabaseHas('movoice_calls', ['status' => 'initiated', 'lead_id' => 'l1']);
        $this->artisan('movoice:poll')->assertSuccessful();
        $this->artisan('movoice:poll')->assertSuccessful();
        $this->assertDatabaseCount('movoice_calls', 1);
        $stored = MovoiceCall::first();
        $this->assertSame('completed', $stored->status);
        $this->assertSame('Romi', $stored->agent_name);
        $this->assertSame('Hello', $stored->transcript[0]['text']);
        $this->assertSame(1765880000, $stored->ended_at->timestamp);
        $requests = Http::recorded()->pluck(0);
        $this->assertCount(8, $requests);
        foreach ($requests as $r) {
            $this->assertTrue($r->hasHeader('Authorization', 'Bearer fake-key'));
        }
        $this->assertSame(self::BASE.'/calls', $requests[0]->url());
        $this->assertSame('+919876543210', $requests[0]['phoneNumber']);
        $this->assertSame('l1', $requests[0]['contextData']['crmLeadId']);
        $this->assertSame('Test', $requests[0]['contextData']['name']);
        foreach (['₹1,64,000', '₹2,94,000', '₹94,000', '₹84,000', '₹34,000'] as $amount) {
            $this->assertStringContainsString($amount, $requests[0]['contextData']['feeInstructions']);
        }
        $this->assertNotEmpty($requests[0]->header('Idempotency-Key'));
        $this->assertSame($requests[0]->header('Idempotency-Key'), $requests[2]->header('Idempotency-Key'));
        $this->assertStringContainsString('/calls/c1?include_transcript=true', $requests[4]->url());
        $this->assertStringContainsString('agent_id=a1', $requests[3]->url());
        $this->assertStringContainsString('agent_id=a1', $requests[6]->url());
        $this->assertStringContainsString('cursor=next', $requests[6]->url());
        Sleep::fake(false);
    }

    public function test_provider_validation_message_is_shown_without_retry(): void
    {
        Http::fake(['*' => Http::response(['success' => false, 'error' => ['message' => 'Invalid agent']], 422)]);
        $this->actingAs(new User(['id' => 'admin', 'role' => 'ADMIN']))->post('/employee/leads/l1/movoice')
            ->assertSessionHasErrors(['movoice' => 'Invalid agent']);
        Http::assertSentCount(1);
    }
}


