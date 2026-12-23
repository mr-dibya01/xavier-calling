/**
 * Emotion-aware speech direction for live calls and transcript replay.
 * Mirrors the PHP VoiceDirector so the phone voice and the replay voice
 * perform the same line the same way.
 *
 * Tags are understood by the xAI Grok TTS engine: [pause], [long-pause],
 * [breath], [chuckle], <soft>, <emphasis>.
 */

export type Emotion = "empathetic" | "reassuring" | "delighted" | "warm" | "curious" | "calm";

export type SpeechDirection = {
  plain: string;
  directed: string;
  expressiveLanguage: "hi" | "bn" | "auto" | null;
  emotion: Emotion;
  pace: number;
  pitch: number;
  temperature: number;
};

const RE_CARE = /फीस|फ़ीस|माफ़|माफ|क्षमा|परेशान|परेशानी|चिंता|चिन्ता|घबरा|डर|दिक्कत|मुश्किल|तकलीफ|महंग|बजट|लोन|किश्त|emi|रुपये|रुपए|पैसे|खर्च|समझ (?:नहीं )?(?:सकता|सकती|रही|रहा)|सहानुभूति|आराम से|ଟଙ୍କା|ଚିନ୍ତା|ମାଫ|ଅସୁବିଧା|ଟଣା|\b(?:fees?|fee structure|sorry|apolog\w*|cost|expensive|afford|budget|loan|worry|worried|problem|trouble|hard time|understand)\b/iu;
const RE_WARM = /नमस्ते|नमस्कार|प्रणाम|राम राम|जय जगन्नाथ|हैलो|हेलो|शुभ|धन्यवाद|आभार|बहुत अच्छा|बहुत बढ़िया|स्वागत|खुशी|ज़रूर|जरूर|बिल्कुल|सही कहा|ଆଚ୍ଛା|ନମସ୍କାର|ଧନ୍ୟବାଦ|ଭଲ|\b(?:hello|hi|namaste|thank(?:s| you)?|welcome|congrat\w*|great|wonderful|excellent|awesome|glad|happy|of course|absolutely|certainly|sure)\b/iu;
const RE_REASSURE = /चिंता (?:मत|न करें)|घबरा(?:इए|एं|या) (?:मत|न करें|न)|बिल्कुल (?:न )?चिंता|मैं (?:देख|संभाल|मदद)|हम (?:मदद|देख)|आपकी (?:पूरी )?मदद|सब (?:ठीक|अच्छा) (?:हो जाएगा|होगा)|कोई (?:बात|दिक्कत) नहीं|don'?t worry|do not worry|no worries|i(?:'ll| will) (?:help|take care|check|guide)|rest assured|we(?:'ll| will) help/iu;
const RE_EXCITED = /बधाई|खुशखबरी|शानदार|जबरदस्त|कमाल|अद्भुत|क्या बात|वाह|खुशी हुई|congratulat\w*|amazing|fantastic|awesome|excellent|wonderful|exciting|can'?t wait|so happy/iu;
const RE_LAUGH = /हा(?:हा)+|ही(?:ही)+|hehe+|haha+|[\u{1F600}-\u{1F606}\u{1F60A}\u{1F923}]/iu;
const RE_EMPHASIS = /₹\s?[\d,]+(?:\s?(?:रुपये|रुपए|हज़ार|हजार|लाख|करोड़))?|\d[\d,.]*\s?(?:रुपये|रुपए|हज़ार|हजार|लाख|प्रतिशत|%)|स्कॉलरशिप|छात्रवृत्ति|हॉस्टल|प्लेसमेंट|इंटर्नशिप|डिस्काउंट|scholarship|hostel|placement|internship|discount/iu;
const RE_TOPIC_SHIFT = /^(?:लेकिन|पर\s|अब\s|और हाँ|दूसरी बात|एक बात|साथ ही|also\b|but\b|now\b|one more thing|and\b)/iu;

export function cleanPlain(text: string) {
  return text
    .replace(/[*_`#]+/gu, "")
    .replace(/\s*[\u2014\u2013]\s*/gu, ", ")
    .replace(/[\u{1F000}-\u{1FAFF}\u{2600}-\u{27BF}\u{FE0F}\u{200D}]+/gu, "")
    .replace(/;/g, ",")
    .replace(/\s+/gu, " ")
    .replace(/\s+([,।.!?])/gu, "$1")
    .trim()
    .replace(/^,+|,+$/g, "");
}

function languageOf(text: string): { code: "hi" | "bn" | "en" | "od"; xai: "hi" | "bn" | "auto" | null } {
  // Explicit block ranges: the Oriya script property also matches the shared danda (।, U+0964).
  if (/[\u0B00-\u0B7F]/u.test(text)) return { code: "od", xai: null };
  if (/[\u0900-\u097F]/u.test(text)) return { code: "hi", xai: "hi" };
  if (/[\u0980-\u09FF]/u.test(text)) return { code: "bn", xai: "bn" };
  return { code: "en", xai: "auto" };
}

type Flags = {
  care: boolean;
  reassure: boolean;
  warm: boolean;
  excited: boolean;
  laugh: boolean;
  question: boolean;
};

function flagsFor(text: string): Flags {
  return {
    care: RE_CARE.test(text),
    reassure: RE_REASSURE.test(text),
    warm: RE_WARM.test(text),
    excited: RE_EXCITED.test(text),
    laugh: RE_LAUGH.test(text),
    question: /[?？](?=\s|$)/u.test(text),
  };
}

function breathIndex(sentences: string[]): number | null {
  if (sentences.length < 2) return null;
  for (let i = 1; i < sentences.length; i += 1) {
    if (sentences[i]!.length >= 85) return i;
  }
  return sentences.length >= 3 ? Math.floor((sentences.length + 1) / 2) : null;
}

function directSentence(sentence: string, index: number, flags: Flags) {
  let text = sentence.trim();
  if (flags.laugh && /^(?:हा(?:हा)+|ही(?:ही)+|hehe+|haha+)[!.,।]*$/iu.test(text)) return "[chuckle]";
  if (flags.laugh) text = text.replace(/\s*(?:हा(?:हा)+|ही(?:ही)+|hehe+|haha+)[!.,।]*/iu, " [chuckle]");

  const soft = RE_CARE.test(text) || RE_REASSURE.test(text);
  if (soft && text.length <= 170) return `<soft>${text}</soft>`;

  if (RE_EXCITED.test(text) && text.length <= 120) return `<emphasis>${text}</emphasis>`;
  if (index === 0 && flags.warm && text.length <= 32) return `<emphasis>${text}</emphasis>`;

  return text.replace(RE_EMPHASIS, "<emphasis>$&</emphasis>");
}

export function directSpeech(raw: string): SpeechDirection {
  const plain = cleanPlain(raw);
  const { xai } = languageOf(plain);
  const flags = flagsFor(plain);

  let pace = 0.98;
  let pitch = 0;
  let temperature = 0.74;
  let emotion: Emotion = "calm";
  if (flags.reassure) {
    [pace, pitch, temperature, emotion] = [0.94, -0.015, 0.62, "reassuring"];
  } else if (flags.care) {
    [pace, pitch, temperature, emotion] = [0.94, -0.015, 0.62, "empathetic"];
  } else if (flags.excited) {
    [pace, pitch, temperature, emotion] = [1, 0.05, 0.84, "delighted"];
  } else if (flags.warm) {
    [pace, pitch, temperature, emotion] = [0.99, 0.035, 0.82, "warm"];
  } else if (flags.question) {
    [pace, pitch, temperature, emotion] = [0.98, 0.03, 0.78, "curious"];
  }

  let directed = plain;
  if (plain && xai) {
    const sentences = plain.split(/(?<=[।.!?])\s+/u).map((s) => s.trim()).filter(Boolean);
    const breathAt = breathIndex(sentences);
    let out = "";
    sentences.forEach((sentence, i) => {
      const tagged = directSentence(sentence, i, flags);
      if (i === 0) {
        out = tagged;
        return;
      }
      const previous = sentences[i - 1]!;
      const afterQuestion = /[?？]$/u.test(previous);
      const shift = RE_TOPIC_SHIFT.test(sentence);
      let separator = afterQuestion || shift ? " [long-pause] " : " [pause] ";
      if (breathAt === i) separator = " [breath] ";
      out += separator + tagged;
    });
    directed = out || plain;
  }

  return {
    plain,
    directed,
    expressiveLanguage: xai,
    emotion,
    pace,
    pitch,
    temperature,
  };
}
