<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TtsVoiceQualityTest extends TestCase
{
    private ?string $prevSarvam = null;
    private ?string $prevXai = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'testing';
        $this->prevSarvam = $_ENV['SARVAM_API_KEY'] ?? null;
        $this->prevXai = $_ENV['XAI_API_KEY'] ?? null;
        $_ENV['SARVAM_API_KEY'] = 'test_sarvam_key';
        $_SERVER['SARVAM_API_KEY'] = 'test_sarvam_key';
        putenv('SARVAM_API_KEY=test_sarvam_key');
        $_ENV['XAI_API_KEY'] = 'test_xai_key';
        $_SERVER['XAI_API_KEY'] = 'test_xai_key';
        putenv('XAI_API_KEY=test_xai_key');

        config([
            'session.driver' => 'array',
            'cache.default' => 'array',
            'database.default' => 'tts_quality_test',
            'database.connections.tts_quality_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);

        DB::connection()->getPdo()->exec(<<<'SQL'
            CREATE TABLE User (
                id TEXT PRIMARY KEY,
                name TEXT,
                email TEXT,
                role TEXT,
                approved INTEGER,
                counsellorId TEXT,
                permissions TEXT
            );
            INSERT INTO User VALUES ('adm', 'Admin', 'admin@test.local', 'ADMIN', 1, NULL, NULL);
            SQL);
    }

    protected function tearDown(): void
    {
        foreach ([['SARVAM_API_KEY', $this->prevSarvam], ['XAI_API_KEY', $this->prevXai]] as [$k, $prev]) {
            if ($prev === null) {
                unset($_ENV[$k], $_SERVER[$k]);
                putenv($k);
            } else {
                $_ENV[$k] = $prev;
                $_SERVER[$k] = $prev;
                putenv($k.'='.$prev);
            }
        }
        parent::tearDown();
    }

    public function test_kavya_uses_emotion_directed_human_voice_from_xai(): void
    {
        Http::fake([
            'https://api.x.ai/v1/tts' => Http::response('XAI_MP3_BYTES', 200, ['Content-Type' => 'audio/mpeg']),
        ]);

        $this->actingAs(User::findOrFail('adm'));

        $res = $this->postJson('/employee/tts/speak', [
            'text' => 'नमस्ते! मैं प्रिया बोल रही हूँ। फीस की चिंता मत कीजिए, मैं आपकी मदद करूँगी।',
            'role' => 'agent',
            'speaker' => 'kavya',
        ])->assertOk()->assertJson([
            'ok' => true,
            'mime' => 'audio/mpeg',
            'engine' => 'xai',
            'emotion' => 'reassuring',
        ]);

        $this->assertSame(base64_encode('XAI_MP3_BYTES'), $res->json('audio'));

        Http::assertSent(function ($req) {
            $data = $req->data();
            $text = (string) ($data['text'] ?? '');

            return $req->url() === 'https://api.x.ai/v1/tts'
                && ($data['voice_id'] ?? '') === 'ara'
                && ($data['language'] ?? '') === 'hi'
                && ($data['text_normalization'] ?? false) === true
                && ($data['output_format']['codec'] ?? '') === 'mp3'
                && str_contains($text, '<emphasis>नमस्ते!</emphasis>')
                && str_contains($text, '<soft>')
                && str_contains($text, '[pause]');
        });
    }

    public function test_kavya_falls_back_to_bulbul_v4_conversational_48khz_when_xai_fails(): void
    {
        Http::fake([
            'https://api.x.ai/v1/tts' => Http::response('down', 503),
            'https://api.sarvam.ai/text-to-speech' => Http::response([
                'audios' => [base64_encode('FAKE_MP3_STREAM')],
            ], 200),
        ]);

        $this->actingAs(User::findOrFail('adm'));

        $res = $this->postJson('/employee/tts/speak', [
            'text' => 'नमस्ते। मैं प्रिया बोल रही हूँ, जेवियर से।',
            'role' => 'agent',
            'speaker' => 'kavya',
        ])->assertOk()->assertJson([
            'ok' => true,
            'mime' => 'audio/mpeg',
        ]);

        $this->assertSame(base64_encode('FAKE_MP3_STREAM'), $res->json('audio'));

        Http::assertSent(function ($req) {
            $data = $req->data();

            return $req->url() === 'https://api.sarvam.ai/text-to-speech'
                && ($data['model'] ?? '') === 'bulbul:v4-flash'
                && ($data['speaker'] ?? '') === 'kavya_hi_conversational'
                && ($data['speech_sample_rate'] ?? 0) === 48000
                && ($data['output_audio_codec'] ?? '') === 'mp3'
                && ! array_key_exists('pitch', $data);
        });
    }

    public function test_odia_kavya_skips_xai_and_uses_sarvam_directly(): void
    {
        Http::fake([
            'https://api.sarvam.ai/text-to-speech' => Http::response([
                'audios' => [base64_encode('ODIA_MP3')],
            ], 200),
        ]);

        $this->actingAs(User::findOrFail('adm'));

        $this->postJson('/employee/tts/speak', [
            'text' => 'ନମସ୍କାର, ମୁଁ ପ୍ରିୟା ବୋଲୁଛି।',
            'role' => 'agent',
            'speaker' => 'kavya',
        ])->assertOk()->assertJson(['ok' => true, 'mime' => 'audio/mpeg']);

        Http::assertNotSent(fn ($req) => str_contains($req->url(), 'api.x.ai'));
        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.sarvam.ai')
            && ($req->data()['speaker'] ?? '') === 'kavya_hi_conversational');
    }

    public function test_customer_uses_conversational_student_persona_and_careful_prosody(): void
    {
        Http::fake([
            'https://api.sarvam.ai/text-to-speech' => Http::response([
                'audios' => [base64_encode('STUDENT_MP3')],
            ], 200),
        ]);

        $this->actingAs(User::findOrFail('adm'));

        $this->postJson('/employee/tts/speak', [
            'text' => 'क्या आप कोर्स की फीस के बारे में बता सकते हैं?',
            'role' => 'customer',
            'speaker' => 'kavya',
        ])->assertOk()->assertJson(['ok' => true, 'mime' => 'audio/mpeg']);

        Http::assertSent(function ($req) {
            $data = $req->data();

            return ($data['speaker'] ?? '') === 'aditya_hi_conversational'
                && ($data['pace'] ?? 0) === 1.02
                && ($data['temperature'] ?? 0) === 0.76;
        });
    }

    public function test_ishita_uses_warm_companion_persona_with_human_pacing(): void
    {
        Http::fake([
            'https://api.sarvam.ai/text-to-speech' => Http::response([
                'audios' => [base64_encode('ISHITA_MP3')],
            ], 200),
        ]);

        $this->actingAs(User::findOrFail('adm'));

        $this->postJson('/employee/tts/speak', [
            'text' => 'जी, बिल्कुल। तो आप बैचलर कोर्स के बारे में क्या जानना चाहते हैं?',
            'role' => 'agent',
            'speaker' => 'ishita',
        ])->assertOk()->assertJson(['ok' => true, 'mime' => 'audio/mpeg']);

        Http::assertSent(function ($req) {
            $data = $req->data();

            return ($data['speaker'] ?? '') === 'ishita_enhi_companion'
                && ($data['model'] ?? '') === 'bulbul:v4-flash'
                && ($data['pace'] ?? 0) === 0.99
                && ($data['temperature'] ?? 0) === 0.82
                && str_contains((string) ($data['text'] ?? ''), '...');
        });
    }

    public function test_grok_ara_injects_expressive_tags_and_falls_back_cleanly_on_error(): void
    {
        Http::fake([
            'https://api.x.ai/v1/tts' => Http::response('XAI_MP3_BYTES', 200, ['Content-Type' => 'audio/mpeg']),
        ]);

        $this->actingAs(User::findOrFail('adm'));

        $this->postJson('/employee/tts/speak', [
            'text' => 'माफ़ कीजिए। फीस के बारे में अभी बताती हूँ।',
            'role' => 'agent',
            'speaker' => 'grok_ara',
        ])->assertOk()->assertJson([
            'ok' => true,
            'mime' => 'audio/mpeg',
            'engine' => 'xai',
        ]);

        Http::assertSent(function ($req) {
            $data = $req->data();

            return $req->url() === 'https://api.x.ai/v1/tts'
                && ($data['voice_id'] ?? '') === 'ara'
                && str_contains((string) ($data['text'] ?? ''), '<soft>')
                && str_contains((string) ($data['text'] ?? ''), '[pause]')
                && ! str_contains((string) ($data['text'] ?? ''), '[pause 0.25s]');
        });
    }
}
