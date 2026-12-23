import assert from "node:assert/strict";
import test from "node:test";
import { cleanPlain, directSpeech } from "../apps/voice/src/speech-direction";

test("hindi with a danda is still detected as Hindi, not Odia", () => {
  const plan = directSpeech("नमस्ते! मैं प्रिया बोल रही हूँ।");
  assert.equal(plan.expressiveLanguage, "hi");
  assert.equal(plan.emotion, "warm");
  assert.ok(plan.directed.startsWith("<emphasis>नमस्ते!</emphasis> [pause] "));
});

test("fee and apology lines are directed softly and reassuringly", () => {
  const plan = directSpeech("माफ़ कीजिए। फीस की चिंता मत कीजिए, मैं आपकी मदद करूँगी।");
  assert.equal(plan.emotion, "reassuring");
  assert.ok(plan.directed.includes("<soft>माफ़ कीजिए।</soft>"));
  assert.ok(plan.directed.includes("<soft>फीस की चिंता मत कीजिए, मैं आपकी मदद करूँगी।</soft>"));
  assert.equal(plan.directed.includes("[pause]"), true);
});

test("long multi-sentence answers breathe once and pause after questions", () => {
  const text =
    "क्या आप होटल मैनेजमेंट के बारे में जानना चाहते हैं? जेवियर कॉलेज में BHM, BSc और MBA होटल मैनेजमेंट के कोर्स हैं। हॉस्टल की सुविधा भी है।";
  const plan = directSpeech(text);
  assert.equal(plan.emotion, "curious");
  assert.ok(plan.directed.startsWith("क्या आप होटल मैनेजमेंट के बारे में जानना चाहते हैं? [long-pause] "));
  assert.ok(plan.directed.includes("[breath]"));
});

test("written laughter becomes a chuckle and facts are stressed once", () => {
  assert.ok(directSpeech("हाहा! बिल्कुल सही कहा।").directed.startsWith("[chuckle]"));
  const money = directSpeech("₹1,20,000 तक की छूट और हॉस्टल की सुविधा मिलती है।");
  assert.equal(money.directed.match(/<emphasis>/g)?.length, 1);
  assert.ok(money.directed.includes("<emphasis>₹1,20,000</emphasis>"));
});

test("odia stays plain because the expressive engine cannot voice it", () => {
  const plan = directSpeech("ନମସ୍କାର, ମୁଁ ପ୍ରିୟା ବୋଲୁଛି। ଆପଣଙ୍କ ଫିସ୍ ବିଷୟରେ କହିବି।");
  assert.equal(plan.expressiveLanguage, null);
  assert.equal(plan.directed, plan.plain);
  assert.equal(/[\[<]/.test(plan.directed), false);
});

test("markdown, emojis and dashes are normalised out of the spoken text", () => {
  assert.equal(cleanPlain("**नमस्ते** 😊 — मैं प्रिया हूँ; आपकी मदद के लिए।"), "नमस्ते, मैं प्रिया हूँ, आपकी मदद के लिए।");
});
