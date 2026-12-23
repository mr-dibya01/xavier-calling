<?php

namespace Tests\Feature;

use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\MovoiceCall;
use App\Services\FollowUpDispatcher;
use App\Services\FollowUpSchedule as Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FollowUpScheduleTest extends TestCase
{
    private Lead $lead;
    private FollowUpDispatcher $worker;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sandbox',
            'database.connections.sandbox' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array',
            'services.movoice' => ['key' => 'fake', 'agent' => 'test', 'base' => 'https://mock.test'],
        ]);
        Http::preventStrayRequests();
        $_ENV['WAUPER_CHANNEL_TOKEN'] = 'test-token';
        $_ENV['WAUPER_PHONE_ID'] = 'mock';
        $_ENV['WHATSAPP_TEMPLATE_FOLLOW_UP_REMINDER'] = 'mock_reminder';
        $this->at('17 12:00');
        foreach ([
            'Setting (key TEXT PRIMARY KEY, value TEXT)',
            'Lead (id TEXT PRIMARY KEY, phone TEXT, consent INTEGER, isTest INTEGER, status TEXT, name TEXT, updatedAt TEXT)',
            'FollowUp (id TEXT PRIMARY KEY, leadId TEXT, counsellorId TEXT, dueAt TEXT, autoCall INTEGER, status TEXT, reason TEXT, createdAt TEXT, completedAt TEXT)',
            'DialJob (id TEXT PRIMARY KEY, followUpId TEXT, status TEXT, updatedAt TEXT)',
            '"Call" (leadId TEXT, status TEXT)',
            'WhatsAppMessage (id TEXT PRIMARY KEY, leadId TEXT, toPhone TEXT, template TEXT, body TEXT, sendAt TEXT, createdAt TEXT, status TEXT, lastError TEXT)',
        ] as $table) DB::statement('CREATE TABLE '.$table);
        foreach (['2026_12_16_000001_create_movoice_calls_table', '2026_12_17_000001_schedule_follow_up_channels'] as $migration) {
            (require database_path("migrations/$migration.php"))->up();
        }
        DB::table('Lead')->insert(['id'=>'student','phone'=>'+919876543210','consent'=>1,'isTest'=>0,'status'=>'INTERESTED','name'=>'Test']);
        $this->lead = Lead::firstOrFail();
        $this->worker = app(FollowUpDispatcher::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        unset($_ENV['WAUPER_CHANNEL_TOKEN'], $_ENV['WAUPER_PHONE_ID'], $_ENV['WHATSAPP_TEMPLATE_FOLLOW_UP_REMINDER']);
        parent::tearDown();
    }

    private function at(string $when): void
    {
        Carbon::setTestNow(Carbon::parse("2026-12-$when", 'Asia/Kolkata')->utc());
    }

    public function test_two_channels_once_at_the_right_time(): void
    {
        Http::fake(['*/messages' => Http::response(['ok'=>true]), 'mock.test/calls' => Http::response(['success'=>true, 'data'=>['id'=>'c1']])]);
        $row = Schedule::save($this->lead, '2026-12-20', 'Private notes', true);
        $this->assertSame('2026-12-20 03:30', $row->dueAt->format('Y-m-d H:i'));
        $this->at('20 08:44');
        $this->worker->tick();
        Http::assertNothingSent();
        $this->at('20 08:45');
        $this->worker->tick();
        $this->worker->tick();
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['template']['components'][0]['parameters'][0]['text'] === '20 Dec 2026, 9:00 AM IST' && ! str_contains($r->body(), 'Private notes'));
        $this->at('20 09:00');
        $this->worker->tick();
        $this->worker->tick();
        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => $r->hasHeader('Idempotency-Key', $row->dispatchKey) && $r['phoneNumber'] === $this->lead->phone);
        $this->assertSame('calling', $row->fresh()->voiceState);
        MovoiceCall::record(['id'=>'c1','status'=>'completed']);
        $this->worker->tick();
        $this->assertSame('DONE', $row->fresh()->status);
    }

    public function test_moved_completed_deleted_and_manual_are_not_sent(): void
    {
        $row = Schedule::save($this->lead,'2026-12-20','callback',true);
        $new = Schedule::save($this->lead,'2026-12-21T15:30','callback',true,$row);
        $this->assertNotSame($new->dispatchKey, $row->dispatchKey);
        $this->assertSame('10:00', $new->dueAt->format('H:i'));
        Schedule::save($this->lead,'2026-12-20','manual',false);
        Schedule::finish(Schedule::save($this->lead,'2026-12-20T12:00','closed',true));
        Schedule::finish(Schedule::save($this->lead,'2026-12-20T11:00','deleted',true),true);
        $this->at('20 12:30');
        $this->worker->tick();
        Http::assertNothingSent();
        $this->assertSame('scheduled',$new->fresh()->voiceState);
    }

    public function test_consent_rechecked_and_hours_normalized(): void
    {
        $row = Schedule::save($this->lead,'2026-12-19T21:00','callback',true);
        $this->assertSame('2026-12-20 03:30',$row->dueAt->format('Y-m-d H:i'));
        $this->lead->update(['consent'=>false]);
        $this->at('20 08:45');
        $this->worker->tick();
        $this->at('20 09:00');
        $this->worker->tick();
        $this->assertSame('blocked',$row->fresh()->voiceState);
        Http::assertNothingSent();
    }

    public function test_duplicate_rejected(): void
    {
        Schedule::save($this->lead,'2026-12-20','callback',true);
        $this->expectException(ValidationException::class);
        Schedule::save($this->lead,'2026-12-20T09:00','again',true);
    }

    public function test_failed_message_does_not_block_call(): void
    {
        Http::fake(['*/messages'=>Http::response(['error'=>['code'=>131047]],400), 'mock.test/calls'=>Http::response(['success'=>true,'data'=>['id'=>'c2']])]);
        $row = Schedule::save($this->lead,'2026-12-20','callback',true);
        $this->at('20 08:45');
        $this->worker->tick();
        $this->assertSame('failed',$row->fresh()->reminderState);
        $this->at('20 09:00');
        $this->worker->tick();
        $this->assertSame('calling',$row->fresh()->voiceState);
        Http::assertSentCount(2);
    }

    public function test_late_start_never_sends_stale_reminders_or_yesterdays_call(): void
    {
        $row = Schedule::save($this->lead, '2026-12-20', 'old', true);
        $this->at('21 09:00');
        $this->worker->tick();
        Http::assertNothingSent();
        $this->assertSame('missed', $row->fresh()->voiceState);
        $this->assertSame('expired', $row->fresh()->reminderState);
    }

    public function test_changed_number_and_disabling_automation_stop_both_channels(): void
    {
        $row = Schedule::save($this->lead, '2026-12-20', 'changed', true);
        $manual = Schedule::save($this->lead, '2026-12-20T10:00', 'staff', true);
        Schedule::save($this->lead, '2026-12-20T10:00', 'staff', false, $manual);
        $this->lead->update(['phone' => '+919999999999']);
        $this->at('20 10:00');
        $this->worker->tick();
        Http::assertNothingSent();
        $this->assertSame('blocked', $row->fresh()->voiceState);
        $this->assertNull($manual->fresh()->dispatchKey);
    }

    public function test_call_busy_does_not_mark_follow_up_done_or_redial(): void
    {
        Http::fake(['mock.test/calls' => Http::response(['success' => true, 'data' => ['id' => 'busy-call']])]);
        $row = Schedule::save($this->lead, '2026-12-20', 'busy', true);
        $this->at('20 09:00');
        $this->worker->tick();
        MovoiceCall::record(['id' => 'busy-call', 'status' => 'busy']);
        $this->worker->tick();
        $this->worker->tick();
        Http::assertSentCount(1);
        $this->assertSame('needs_review', $row->fresh()->voiceState);
        $this->assertSame('PENDING', $row->fresh()->status);
    }
}
