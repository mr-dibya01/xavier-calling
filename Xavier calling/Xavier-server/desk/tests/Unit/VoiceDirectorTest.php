<?php

namespace Tests\Unit;

use App\Services\TranscriptDelivery;
use App\Services\VoiceDirector;
use PHPUnit\Framework\TestCase;

class VoiceDirectorTest extends TestCase
{
    public function test_greeting_is_emphasised_and_following_sentence_gets_a_pause(): void
    {
        $plan = VoiceDirector::plan('नमस्ते! मैं प्रिया बोल रही हूँ।');

        $this->assertSame('warm', $plan['emotion']);
        $this->assertSame('hi', $plan['expressiveLanguage']);
        $this->assertStringStartsWith('<emphasis>नमस्ते!</emphasis> [pause] ', $plan['expressive']);
        $this->assertStringNotContainsString('<', $plan['plain']);
    }

    public function test_fee_or_apology_lines_are_spoken_softly_and_reassuringly(): void
    {
        $plan = VoiceDirector::plan('माफ़ कीजिए। फीस की चिंता मत कीजिए, मैं आपकी मदद करूँगी।');

        $this->assertSame('reassuring', $plan['emotion']);
        $this->assertStringContainsString('<soft>माफ़ कीजिए।</soft>', $plan['expressive']);
        $this->assertStringContainsString('<soft>फीस की चिंता मत कीजिए, मैं आपकी मदद करूँगी।</soft>', $plan['expressive']);
    }

    public function test_long_answers_get_one_natural_breath_and_long_pause_after_questions(): void
    {
        $text = 'क्या आप होटल मैनेजमेंट के बारे में जानना चाहते हैं? जेवियर कॉलेज में BHM, BSc और MBA होटल मैनेजमेंट के कोर्स हैं। हॉस्टल की सुविधा भी है।';
        $plan = VoiceDirector::plan($text);

        $this->assertSame('curious', $plan['emotion']);
        $this->assertStringStartsWith('क्या आप होटल मैनेजमेंट के बारे में जानना चाहते हैं? [long-pause] ', $plan['expressive']);
        $this->assertStringContainsString('[breath]', $plan['expressive']);
        $this->assertStringEndsNotWith('[breath]', trim($plan['expressive']));
    }

    public function test_money_and_scholarship_facts_are_stressed_sparingly(): void
    {
        $plan = VoiceDirector::plan('₹1,20,000 तक की छूट और हॉस्टल की सुविधा मिलती है।');

        $this->assertSame('calm', $plan['emotion']);
        $this->assertSame(1, substr_count($plan['expressive'], '<emphasis>'));
        $this->assertStringContainsString('<emphasis>₹1,20,000</emphasis>', $plan['expressive']);
    }

    public function test_written_laughter_becomes_a_real_chuckle(): void
    {
        $plan = VoiceDirector::plan('हाहा! बिल्कुल सही कहा।');

        $this->assertStringStartsWith('[chuckle]', $plan['expressive']);
    }

    public function test_odia_stays_on_plain_text_for_the_local_engine(): void
    {
        $plan = VoiceDirector::plan('ନମସ୍କାର, ମୁଁ ପ୍ରିୟା ବୋଲୁଛି। ଆପଣଙ୍କ ଫିସ୍ ବିଷୟରେ କହିବି।');

        $this->assertSame('od', $plan['language']);
        $this->assertNull($plan['expressiveLanguage']);
        $this->assertSame($plan['plain'], $plan['expressive']);
        $this->assertStringNotContainsString('[', $plan['expressive']);
    }

    public function test_markdown_emojis_and_dashes_are_normalised_out_of_the_plain_text(): void
    {
        $plan = VoiceDirector::plan("**नमस्ते** 😊 — मैं प्रिया हूँ; आपकी मदद के लिए।");

        $this->assertSame('नमस्ते, मैं प्रिया हूँ, आपकी मदद के लिए।', $plan['plain']);
    }

    public function test_customer_plan_uses_brighter_prosody_for_questions(): void
    {
        $plan = VoiceDirector::plan('क्या आप कोर्स की फीस के बारे में बता सकते हैं?', true);

        $this->assertSame('curious', $plan['emotion']);
        $this->assertSame(1.02, $plan['pace']);
        $this->assertSame(0.76, $plan['temperature']);
    }

    public function test_transcript_delivery_keeps_its_existing_contract(): void
    {
        $plan = TranscriptDelivery::plan('नमस्ते! मैं प्रिया बोल रही हूँ।', false);

        $this->assertSame(['plain', 'expressive', 'pace', 'pitch', 'temperature', 'language'], array_keys($plan));
        $this->assertStringContainsString('<emphasis>नमस्ते!</emphasis>', $plan['expressive']);
    }
}
