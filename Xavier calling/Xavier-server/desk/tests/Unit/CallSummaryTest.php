<?php

namespace Tests\Unit;

use App\Models\Lead;
use App\Models\MovoiceCall;
use App\Services\CallSummary;
use PHPUnit\Framework\TestCase;

class CallSummaryTest extends TestCase
{
    public function test_summarizes_hindi_admission_transcript_into_short_note(): void
    {
        $transcript = [
            ['speaker' => 'agent', 'text' => 'नमस्ते। मैं रोमी मोहंती हूँ।'],
            ['speaker' => 'user', 'text' => 'मुझे एडमिशन करना है।'],
            ['speaker' => 'user', 'text' => 'बैचलर ऑफ होटल मैनेजमेंट।'],
            ['speaker' => 'user', 'text' => 'फीस कितना है?'],
        ];

        $note = CallSummary::fromTranscript($transcript, 'completed', 126);

        $this->assertSame('Wants admission in Bachelor of Hotel Management — asked about fees.', $note);
    }

    public function test_summarizes_short_silent_call(): void
    {
        $transcript = [
            ['speaker' => 'agent', 'text' => 'नमस्ते।'],
        ];

        $note = CallSummary::fromTranscript($transcript, 'completed', 5);

        $this->assertSame('Call connected (5s) — student did not speak / hung up early.', $note);
    }

    public function test_lead_summary_combines_course_and_latest_movoice_call(): void
    {
        $lead = new Lead([
            'courseInterest' => 'Diploma in Hotel Management',
            'interested' => true,
            'visitRequested' => true,
            'visitWhen' => 'counsellor will confirm',
            'parentDecision' => 'no',
        ]);

        $call = new MovoiceCall;
        $call->status = 'completed';
        $call->duration_seconds = 95;
        $call->summary = null;
        $call->transcript = [
            ['speaker' => 'user', 'text' => 'Mujhe admission lena hai, hostel aur fees batao'],
        ];

        $summary = CallSummary::forLead($lead, [$call]);

        $this->assertStringContainsString('Wants admission in Diploma in Hotel Management', $summary);
        $this->assertStringContainsString('Latest AI call: Wants admission — asked about fees, hostel', $summary);
        $this->assertStringContainsString('Wants campus visit (counsellor will confirm)', $summary);
        $this->assertStringContainsString('parents not convinced yet', $summary);
    }
}
