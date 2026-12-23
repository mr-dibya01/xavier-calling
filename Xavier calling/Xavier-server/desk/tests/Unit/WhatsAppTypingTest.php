<?php

namespace Tests\Unit;

use App\Services\WhatsApp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppTypingTest extends TestCase
{
    public function test_it_marks_the_message_read_and_shows_typing(): void
    {
        Http::fake(['crmapi.wauper.com/*' => Http::response(['success' => true], 200)]);

        $this->assertTrue(WhatsApp::showTyping('wamid.TEST123'));

        Http::assertSent(function ($request) {
            $payload = $request->data();

            return str_ends_with($request->url(), '/messages')
                && $payload['messaging_product'] === 'whatsapp'
                && $payload['status'] === 'read'
                && $payload['message_id'] === 'wamid.TEST123'
                && $payload['typing_indicator'] === ['type' => 'text'];
        });
        Http::assertSentCount(1);
    }

    public function test_it_retries_a_newer_graph_version_when_the_channel_version_rejects_typing(): void
    {
        Http::fake([
            '*/v19.0/*' => Http::response(['error' => ['message' => 'Unsupported request']], 400),
            '*/v23.0/*' => Http::response(['success' => true], 200),
        ]);

        $this->assertTrue(WhatsApp::showTyping('wamid.TEST456'));

        $urls = Http::recorded()->map(fn ($pair) => $pair[0]->url())->all();
        $this->assertCount(2, $urls);
        $this->assertStringContainsString('/v23.0/', $urls[1]);
    }

    public function test_it_never_calls_the_api_without_a_message_id(): void
    {
        Http::fake();

        $this->assertFalse(WhatsApp::showTyping('   '));
        Http::assertNothingSent();
    }
}
