import assert from "node:assert/strict";
import test from "node:test";

delete process.env.VOICE_OPEN_CHAT;
import {
  applyUtterance,
  asksWhichProgram,
  conversationMessages,
  earlyStudyLevel,
  emptyFlow,
  explainsPreviousAnswer,
  forSpeech,
  isFarewell,
  isGreetingOnly,
  isNo,
  isFeeTalk,
  isNotInterested,
  isYes,
  looksLikeQuestion,
  nextSlot,
  nextSpokenReply,
  questionFor,
  shouldHoldEnquiry,
  shouldDiscloseRecording,
  silencePrompt,
  wantsCounsellor,
} from "../packages/agent/src/conversation";
import { toEnglishName } from "../packages/agent/src/english-name";
import { hangupStreamEvent } from "../apps/voice/src/exotel";
import { interpretStt } from "../apps/voice/src/sarvam";
import { parseFlowSnapshot, serializeFlow, visibleTranscriptTurns } from "../packages/agent/src/flow-persist";
import { detectLanguage, openingLine, resolveCallLanguage, say, spokenCourses, spokenFees, startCallLanguage, sttLanguageCode } from "../packages/agent/src/languages";
import { voiceOpenChat } from "../packages/agent/src/runtime-secrets";
import {
  graphError,
  is24hWindowError,
  isRetryableWhatsAppError,
  whatsappPersistStatus,
  whatsappSendConfigured,
} from "../packages/agent/src/whatsapp";
import { answerHotel, enquiryFromConversation, explainSlot } from "../packages/agent/src/hotel-knowledge";
import { answerOpenly, llmConfigured } from "../packages/agent/src/brain";
import { collegeSheet, type Desk } from "../packages/agent/src/execute";

const courses = ["Bachelor of Hotel Management", "Diploma in Hotel Management"];

function turn(state = emptyFlow(), text: string, interrupted = false) {
  return applyUtterance(state, text, courses, interrupted);
}

test("startCallLanguage follows the desk default", () => {
  assert.equal(startCallLanguage(), "hi");
  assert.equal(startCallLanguage("or"), "or");
  assert.equal(startCallLanguage("hi"), "hi");
  assert.equal(startCallLanguage("en"), "en");
  assert.equal(startCallLanguage("Hindi"), "hi");
});

test("identity and campus copy use the desk city", () => {
  assert.match(say.identity.en("Xavier Hotel Management", "Cuttack"), /Cuttack/);
  assert.match(say.whereFrom.en("Xavier Hotel Management", "Cuttack"), /Cuttack/);
  assert.match(say.identity.en("Xavier Hotel Management"), /Bhubaneswar/);
  const campus = answerHotel("where is the campus?", "en", [], "Xavier Hotel Management", "Cuttack");
  assert.match(campus, /Cuttack/);
  assert.doesNotMatch(campus, /Bhubaneswar/);
});

test("voiceOpenChat reads env or the desk toggle", () => {
  assert.equal(voiceOpenChat({}, "false"), false);
  assert.equal(voiceOpenChat({}, "true"), true);
  assert.equal(voiceOpenChat({ VOICE_OPEN_CHAT: "true" }, "false"), true);
});

test("WhatsApp send needs a channel token and phone id, not the CRM API key", () => {
  assert.equal(whatsappSendConfigured({ WAUPER_API_KEY: "crm-identity" }), false);
  assert.equal(whatsappSendConfigured({ WAUPER_CHANNEL_TOKEN: "bc_test", WAUPER_PHONE_ID: "123" }), true);
  assert.equal(whatsappSendConfigured({ WHATSAPP_TOKEN: "bc_test", WHATSAPP_PHONE_ID: "123" }), true);
});

test("retryable WhatsApp 401 stays queued with the Graph body", () => {
  const error = graphError({ error: { code: 190, message: "Invalid OAuth access token" } }, 401);
  assert.match(error, /190/);
  assert.match(error, /Invalid OAuth access token/);
  assert.equal(isRetryableWhatsAppError(error, 401), true);
  assert.equal(whatsappPersistStatus({ ok: false, retryable: true, error }), "QUEUED");
  assert.equal(whatsappPersistStatus({ ok: false, skipped: true, error: "not set" }), "QUEUED");
  assert.equal(whatsappPersistStatus({ ok: true }), "SENT");
  const inactive = graphError({ success: false, error: "channel not active" }, 401);
  assert.equal(inactive, "channel not active");
  assert.equal(isRetryableWhatsAppError(inactive, 401), true);
});

test("24h window errors are not retryable until hello_world fallback is used", () => {
  assert.equal(is24hWindowError("131047: more than 24 hours have passed"), true);
  assert.equal(isRetryableWhatsAppError("131047: more than 24 hours have passed", 400), false);
  assert.equal(whatsappPersistStatus({ ok: false, retryable: false, error: "131047" }), "FAILED");
});

test("desk open-chat greeting hides admission questions", () => {
  const inbound = openingLine("en", "Xavier Hotel Management", { recorded: false, openChat: true });
  assert.doesNotMatch(inbound, /good time to talk/i);
  assert.match(inbound, /Romi Mohanty/i);
});

test("open chat greeting hides admission questions", () => {
  const prev = process.env.VOICE_OPEN_CHAT;
  process.env.VOICE_OPEN_CHAT = "true";
  try {
    const inbound = openingLine("en", "Xavier Hotel Management", { recorded: false });
    assert.doesNotMatch(inbound, /good time to talk/i);
    assert.doesNotMatch(inbound, /May I know your name/i);
    assert.match(inbound, /Romi Mohanty/i);
  } finally {
    if (prev == null) delete process.env.VOICE_OPEN_CHAT;
    else process.env.VOICE_OPEN_CHAT = prev;
  }
});

test("opening greeting asks availability and does not claim recording on inbound", () => {
  const inbound = openingLine("en", "Xavier Hotel Management", { recorded: false });
  assert.match(inbound, /good time to talk/i);
  assert.match(inbound, /Romi Mohanty from Xavier admissions/i);
  assert.doesNotMatch(inbound, /recorded/i);
  assert.doesNotMatch(inbound, /May I know your name/i);
  assert.doesNotMatch(inbound, /campus visit|programmes|enquiry/i);
  assert.doesNotMatch(inbound, /ask me anything/i);
  assert.doesNotMatch(inbound, /Bachelor|Diploma|2026|Hotel Management/i);
  const outbound = openingLine("en", "Xavier Hotel Management", { recorded: true });
  assert.match(outbound, /recorded/i);
  assert.equal(shouldDiscloseRecording("INBOUND"), false);
  assert.equal(shouldDiscloseRecording("BROWSER"), false);
  assert.equal(shouldDiscloseRecording("OUTBOUND"), true);
  const odia = openingLine("or", "Xavier Hotel Management", { recorded: false, openChat: false });
  assert.ok(odia.includes(say.ask.availability.or));
  assert.ok(!odia.includes(say.ask.openHelp.or));
  assert.ok(odia.includes("Xavier admissions"));
  assert.ok(!odia.includes("Xavier Hotel Management"));
});

test("haan on availability stores yes and asks the name", () => {
  const result = turn(emptyFlow(), "haan");
  assert.equal(result.state.availability, true);
  assert.equal(result.state.current, "name");
  assert.equal(result.state.parentDecision, null);
  const asked = questionFor(result.state.current, "en", false, result.state);
  assert.match(asked, /name/i);
  assert.doesNotMatch(asked, /Bachelor|Diploma|Bhubaneswar|2026/i);
  assert.equal((asked.match(/\?/g) || []).length, 1);
});

test("after the name, the two courses are listed before asking interest", () => {
  const inbound = openingLine("en", "Xavier Hotel Management", { recorded: false });
  assert.doesNotMatch(inbound, /Bachelor|Diploma|2026|Bhubaneswar/i);
  const named = turn(turn(emptyFlow(), "haan").state, "Ravi Kumar");
  assert.equal(named.state.current, "course");
  const spoken = nextSpokenReply({ language: "en", applied: named });
  assert.match(spoken.say, /Bachelor of Hotel Management/);
  assert.match(spoken.say, /Diploma in Hotel Management/);
  assert.match(spoken.say, /3 years/);
  assert.match(spoken.say, /1 year/);
  assert.match(spoken.say, /which course/i);
  assert.doesNotMatch(spoken.say, /fee|rupee|₹|seat/i);
  assert.equal((spoken.say.match(/\?/g) || []).length, 1);
});

test("nahi on availability offers a later call instead of looping", () => {
  const result = turn(emptyFlow(), "nahi");
  assert.equal(result.later, true);
  assert.equal(result.state.availability, false);
});

test("Indic student names become English letters", () => {
  assert.equal(toEnglishName("\u0B30\u0B3F\u0B24\u0B47\u0B36"), "Ritesh");
  assert.equal(toEnglishName("\u0B26\u0B3F\u0B2C\u0B4D\u0B5F"), "Dibya");
  assert.match(toEnglishName("\u0B26\u0B3F\u0B2C\u0B4D\u0B5F\u0B30\u0B1E\u0B4D\u0B1C\u0B28 \u0B2C\u0B3E\u0B30\u0B3F\u0B15"), /Dibya/i);
  assert.equal(toEnglishName("Ravi"), "Ravi");
});

test("Odia and Hindi spoken names fill the name slot instead of I-could-not-hear", () => {
  const ready = turn(emptyFlow(), "haan").state;
  const odia = turn(ready, "\u0B26\u0B3F\u0B2C\u0B4D\u0B5F\u0B30\u0B1E\u0B4D\u0B1C\u0B28 \u0B2C\u0B3E\u0B30\u0B3F\u0B15");
  assert.equal(odia.unclear, false);
  assert.equal(odia.state.current, "course");
  assert.match(String(odia.slots.name), /Dibya/i);
  assert.doesNotMatch(String(odia.slots.name), /[\u0B00-\u0B7F]/);
  const ritesh = turn(ready, "\u0B30\u0B3F\u0B24\u0B47\u0B36");
  assert.equal(ritesh.unclear, false);
  assert.equal(String(ritesh.slots.name), "Ritesh");
  const hindi = turn(ready, "\u0930\u093E\u0939\u0941\u0932 \u0936\u0930\u094D\u092E\u093E");
  assert.equal(hindi.unclear, false);
  assert.match(String(hindi.slots.name), /Rahul/i);
  const reply = nextSpokenReply({ language: "or", applied: odia });
  assert.equal(reply.ended, false);
  assert.ok(!reply.say.includes("did not catch"));
});

test("declining a name skips ahead without forcing it", () => {
  const ready = turn(emptyFlow(), "yes").state;
  const declined = turn(ready, "I don't want to say my name");
  assert.equal(declined.state.nameDeclined, true);
  assert.equal(declined.state.current, "course");
  assert.equal(declined.slots.name, undefined);
  const spoken = nextSpokenReply({ language: "en", applied: declined });
  assert.match(spoken.say, /Bachelor of Hotel Management/);
  assert.match(spoken.say, /Diploma in Hotel Management/);
  assert.match(spoken.say, /which course/i);
  assert.equal((spoken.say.match(/\?/g) || []).length, 1);
});

test("haan does not mark parents as agreed until the agreement follow-up", () => {
  let state = emptyFlow();
  state.availability = true;
  state.name = "Ravi";
  state.courseInterest = "Bachelor of Hotel Management";
  state.appearing = false;
  state.stream = "PCM";
  state.city = "Cuttack";
  state.studyLevel = "12-pass";
  state.interested = true;
  state.current = "parentDiscussed";
  const discussed = turn(state, "haan");
  assert.equal(discussed.state.parentDiscussed, true);
  assert.equal(discussed.state.parentDecision, null);
  assert.equal(discussed.state.current, "parentAgree");
  assert.match(questionFor(discussed.state.current, "en"), /agreed/i);
  const agreed = turn(discussed.state, "haan");
  assert.equal(agreed.slots.parentDecision, "yes");
  assert.equal(agreed.state.current, "budget");
  const again = turn(agreed.state, "haan");
  assert.notEqual(again.state.current, "parentAgree");
  assert.notEqual(again.state.current, "parentDiscussed");
});

test("nahi after parent discussion stores no and does not ask agreement again", () => {
  const state = emptyFlow();
  state.availability = true;
  state.name = "Ravi";
  state.courseInterest = "Bachelor of Hotel Management";
  state.appearing = false;
  state.stream = "PCM";
  state.city = "Cuttack";
  state.studyLevel = "12-pass";
  state.interested = true;
  state.current = "parentDiscussed";
  const result = turn(state, "nahi");
  assert.equal(result.state.parentDiscussed, false);
  assert.equal(result.state.parentDecision, null);
  assert.equal(result.slots.parentDecision, undefined);
  assert.equal(result.state.current, "budget");
});

test("unclear answers repeat the same slot and do not advance", () => {
  const ready = turn(emptyFlow(), "yes").state;
  const unclear = turn(ready, "asdfgh");
  assert.equal(unclear.unclear, true);
  assert.equal(unclear.state.current, "name");
  assert.equal(unclear.slots.name, undefined);
});

test("silence retries once, then offers to continue or end", () => {
  const first = silencePrompt(1, "en", "May I know your name?");
  assert.equal(first.end, false);
  assert.match(first.say, /May I know your name/i);
  const hindi = silencePrompt(1, "hi", "आपका नाम क्या है?");
  assert.match(hindi.say, /आपका नाम क्या है/);
  const second = silencePrompt(2, "en", "May I know your name?");
  assert.equal(second.end, false);
  assert.equal(second.awaitingChoice, true);
  assert.match(second.say, /continue/i);
  const third = silencePrompt(3, "en", "May I know your name?");
  assert.equal(third.end, true);
});

test("an interruption applies the new answer and does not re-ask the old slot", () => {
  const named = turn(turn(emptyFlow(), "yes").state, "Ravi Kumar");
  assert.equal(named.state.current, "course");
  const interrupted = turn(named.state, "hotel management", true);
  assert.equal(interrupted.interrupted, true);
  assert.equal(interrupted.state.courseInterest, "Bachelor of Hotel Management");
  assert.equal(interrupted.state.current, "interest");
});

test("phone speech drops plus, hash and does not read the full number", () => {
  const spoken = forSpeech("Call +91-7788860049 or 09513886363# for Xavier 2026-27.");
  assert.doesNotMatch(spoken, /\+/);
  assert.doesNotMatch(spoken, /#/);
  assert.doesNotMatch(spoken, /7788860049/);
  assert.match(spoken, /college number/);
  assert.match(spoken, /2026 to 27/);
  assert.match(spoken, /Javier/);
  assert.doesNotMatch(spoken, /Xavier/);
});

test("conversation history does not duplicate the latest user turn", () => {
  const history = [
    { role: "assistant", content: "Is this a good time?" },
    { role: "user", content: "haan" },
  ];
  const messages = conversationMessages(history, "haan");
  assert.equal(messages.length, 2);
  assert.equal(messages.filter((item) => item.role === "user").length, 1);
});

test("slot order follows the admission script", () => {
  const state = emptyFlow();
  assert.equal(nextSlot(state), "availability");
  state.availability = true;
  assert.equal(nextSlot(state), "name");
  state.nameDeclined = true;
  assert.equal(nextSlot(state), "course");
  state.courseInterest = "Bachelor of Hotel Management";
  assert.equal(nextSlot(state), "interest");
  state.interested = true;
  assert.equal(nextSlot(state), "twelfth");
  state.studyLevel = "12-pass";
  state.appearing = false;
  assert.equal(nextSlot(state), "city");
});

test("a knowledge question during the script does not consume the current slot", () => {
  const named = turn(turn(emptyFlow(), "yes").state, "Ravi Kumar");
  assert.equal(named.state.current, "course");
  const asked = turn(named.state, "where is the campus?", true);
  assert.equal(asked.knowledge, true);
  assert.equal(asked.state.current, "course");
  assert.equal(asked.state.courseInterest, null);
  const resumed = turn(asked.state, "hotel management");
  assert.equal(resumed.state.courseInterest, "Bachelor of Hotel Management");
  assert.equal(resumed.state.current, "interest");
});

test("dhanyavad or namaskar after the script ends the call, a greeting namaskar does not", () => {
  assert.equal(isGreetingOnly("namaskar"), true);
  assert.equal(isFarewell("namaskar"), false);
  assert.equal(isFarewell("dhanyabd namaskar"), true);
  assert.equal(isFarewell("dhanyavad"), true);
  const opening = turn(emptyFlow(), "namaskar");
  assert.equal(opening.endCall, false);
  const thanks = turn(emptyFlow(), "dhanyabd namaskar");
  assert.equal(thanks.endCall, false);
  assert.equal(thanks.state.availability, true);
  const echoedWelcome = turn(emptyFlow(), "Hi, I'm Priya from Xavier admissions. Is this a good time to talk?");
  assert.equal(echoedWelcome.endCall, false);
  const visit = emptyFlow();
  visit.availability = true;
  visit.nameDeclined = true;
  visit.studyLevel = "12-pass";
  visit.courseInterest = "Bachelor of Hotel Management";
  visit.interested = true;
  visit.appearing = false;
  visit.stream = "PCM";
  visit.city = "Cuttack";
  visit.parentDiscussed = true;
  visit.parentDecision = "yes";
  visit.budgetComfort = "comfortable";
  visit.intakeYear = "2026-27";
  visit.current = "visit";
  const done = turn(visit, "haan");
  assert.equal(done.state.current, "visitWhen");
  assert.equal(done.endCall, false);
  const timed = turn(done.state, "Saturday morning");
  assert.equal(timed.state.visitWhen, "Saturday morning");
  assert.equal(timed.endCall, true);
  assert.equal(timed.state.current, "close");
  const alreadyClosed = turn({ ...timed.state, current: "close" }, "namaskar");
  assert.equal(alreadyClosed.endCall, true);
  assert.deepEqual(hangupStreamEvent("sid-1"), { event: "stop", stream_sid: "sid-1" });
});

test("haan after a hear-me check-in does not fill the name slot", () => {
  const ready = turn(emptyFlow(), "yes").state;
  ready.awaitingHearMe = true;
  const heard = turn(ready, "haan");
  assert.equal(heard.heard, true);
  assert.equal(heard.state.current, "name");
  assert.equal(heard.state.name, null);
});

function courseState() {
  const state = turn(emptyFlow(), "yes").state;
  return turn(state, "Ravi Kumar").state;
}

test("a no on course interest closes the call as not interested", () => {
  const asked = turn(courseState(), "hotel management");
  assert.equal(asked.state.current, "interest");
  const refused = turn(asked.state, "nahi");
  assert.equal(refused.notInterested, true);
  assert.equal(refused.endCall, true);
  assert.equal(refused.state.interested, false);
  assert.match(say.notInterested.or, /ଟିକେ କଥା ହେଇ ଭଲ ଲାଗିଲା/);
  assert.match(say.notInterested.or, /ଦିନ ଶୁଭମୟ ହେଉ, ଧନ୍ୟବାଦ/);
});

test("a valid course answer advances and is not asked again", () => {
  const named = courseState();
  assert.equal(named.current, "course");
  const first = turn(named, "hotel management");
  assert.equal(first.state.courseInterest, "Bachelor of Hotel Management");
  assert.equal(first.state.current, "interest");
  assert.equal(first.unclear, false);
  const spoken = nextSpokenReply({ language: "en", applied: first });
  assert.match(spoken.say, /interested in this course/i);
  assert.doesNotMatch(spoken.say, /which course/i);
  const again = turn(first.state, "hotel management");
  assert.notEqual(again.state.current, "course");
  assert.equal(again.state.courseInterest, "Bachelor of Hotel Management");
});

test("hun is yes, but an unclear course answer stays on the course question", () => {
  assert.equal(isYes("hun"), true);
  assert.equal(isYes("ହୁଁ"), true);
  const first = turn(courseState(), "hun");
  assert.equal(first.unclear, true);
  assert.equal(first.state.current, "course");
  assert.equal(first.endCall, false);
  const second = turn(first.state, "hun");
  assert.equal(second.unclear, true);
  assert.equal(second.state.current, "course");
  const spoken = nextSpokenReply({ language: "en", applied: second });
  assert.match(spoken.say, /which course/i);
  assert.doesNotMatch(spoken.say, /3 years|Xavier has 2/i);
});

test("a fresh call walks the required admission order", () => {
  let state = emptyFlow();
  state = turn(state, "haan").state;
  assert.equal(state.current, "name");
  state = turn(state, "I don't want to say my name").state;
  assert.equal(state.current, "course");
  state = turn(state, "hotel management").state;
  assert.equal(state.current, "interest");
  state = turn(state, "haan").state;
  assert.equal(state.current, "twelfth");
  state = turn(state, "passed").state;
  assert.equal(state.current, "city");
  state = turn(state, "Cuttack").state;
  assert.equal(state.current, "parentDiscussed");
  state = turn(state, "nahi").state;
  assert.equal(state.current, "budget");
  assert.equal(state.parentDiscussed, false);
  assert.equal(state.parentDecision, null);
  state = turn(state, "haan").state;
  assert.equal(state.current, "intake");
  state = turn(state, "this year").state;
  assert.equal(state.current, "visit");
  const visitYes = turn(state, "haan");
  assert.equal(visitYes.state.current, "visitWhen");
  const spoken = nextSpokenReply({ language: "en", applied: visitYes });
  assert.match(spoken.say, /date and time/i);
  const closed = turn(visitYes.state, "Monday 11 morning");
  assert.equal(closed.state.current, "close");
  assert.equal(closed.endCall, true);
  assert.match(closed.slots.bestTime, /Monday 11 morning/i);
  const closeSay = nextSpokenReply({ language: "en", applied: closed });
  assert.match(closeSay.say, /counsellor|contact you|Goodbye/i);
  assert.equal(closeSay.ended, true);
});

test("a question during the script uses knowledge and resumes the same slot", () => {
  const named = courseState();
  assert.equal(looksLikeQuestion("where is the campus?"), true);
  assert.equal(looksLikeQuestion("ସାର୍ ବିଷୟରେ ଟିକେ ବୁଝାନ୍ତୁ"), true);
  const asked = turn(named, "where is the campus?");
  assert.equal(asked.knowledge, true);
  assert.equal(asked.state.current, "course");
  assert.equal(asked.state.courseInterest, null);
  const spoken = nextSpokenReply({
    language: "en",
    applied: asked,
    knowledgeAnswer: "From the college knowledge base: hostel is on campus.",
  });
  assert.match(spoken.say, /knowledge base/i);
  assert.equal(asked.holdScript, true);
  assert.doesNotMatch(spoken.say, /which course/i);
  assert.equal(spoken.ended, false);
  const resumed = turn(asked.state, "hotel management");
  assert.equal(resumed.state.courseInterest, "Bachelor of Hotel Management");
});

test("unclear answers and interruptions do not transfer", () => {
  const unclear = turn(courseState(), "Viplava");
  assert.equal(unclear.unclear, true);
  assert.equal(unclear.state.current, "course");
  const spoken = nextSpokenReply({ language: "en", applied: unclear });
  assert.match(spoken.say, /which course/i);
  assert.doesNotMatch(spoken.say, /did not catch|not clear|clear nahi/i);
  assert.equal(wantsCounsellor("Viplava"), false);
  assert.equal(wantsCounsellor("ସାର୍ ବିଷୟରେ ଟିକେ ବୁଝାନ୍ତୁ"), false);
  assert.equal(wantsCounsellor("Please connect me to a counsellor."), true);
  assert.equal(wantsCounsellor("counsellor se baat karao"), true);
  const interrupted = turn(courseState(), "diploma in hotel management", true);
  assert.equal(interrupted.interrupted, true);
  assert.match(interrupted.state.courseInterest || "", /diploma/i);
  assert.notEqual(interrupted.state.current, "course");
});

test("silence repeats the current slot once and does not jump ahead", () => {
  const first = silencePrompt(1, "en", questionFor("course", "en"));
  assert.equal(first.end, false);
  assert.match(first.say, /which course/i);
  assert.doesNotMatch(first.say, /city|parents|visit/i);
  const unclear = turn(courseState(), "");
  assert.equal(unclear.unclear, true);
  assert.equal(unclear.state.current, "course");
  const spoken = nextSpokenReply({ language: "en", applied: unclear });
  assert.match(spoken.say, /which course/i);
  assert.doesNotMatch(spoken.say, /counsellor|connecting/i);
});

function streamState() {
  const state = emptyFlow();
  state.availability = true;
  state.name = "Ravi Kumar";
  state.courseInterest = "Diploma in Hotel Management";
  state.interested = true;
  state.studyLevel = "12-pass";
  state.appearing = false;
  state.current = "stream";
  return state;
}

function parentAgreeState() {
  const state = emptyFlow();
  state.availability = true;
  state.name = "Ravi";
  state.courseInterest = "Diploma in Hotel Management";
  state.appearing = false;
  state.stream = "PCM";
  state.city = "Bhubaneswar";
  state.studyLevel = "12-pass";
  state.interested = true;
  state.parentDiscussed = true;
  state.current = "parentAgree";
  return state;
}

const xavierCourses = [
  {
    name: "Bachelor of Hotel Management",
    duration: "3 years",
    description: "Hotel operations, kitchen, and front office on the Bhubaneswar campus. Hotel and cruise careers.",
    fees: "Counsellor shares the current fee sheet on the campus visit. This desk does not collect a fee.",
  },
  {
    name: "Diploma in Hotel Management",
    duration: "1 year",
    description: "Shorter hotel-management diploma. Combined seats with the degree programme are 160.",
    fees: "Counsellor shares the current fee sheet on the campus visit. This desk does not collect a fee.",
  },
];

test("Odia na and nain count as no on parent agreement", () => {
  assert.equal(isNo("\u0B28\u0B3E"), true);
  assert.equal(isNo("\u0B28\u0B3E\u0B07\u0B01"), true);
  const na = turn(parentAgreeState(), "\u0B28\u0B3E");
  assert.equal(na.unclear, false);
  assert.equal(na.slots.parentDecision, "no");
  assert.equal(na.state.current, "budget");
  const nain = turn(parentAgreeState(), "\u0B28\u0B3E\u0B07\u0B01");
  assert.equal(nain.slots.parentDecision, "no");
});

test("clear rejection phrases end the call instead of repeating admission questions", () => {
  const phrases = [
    "interest nahi hai",
    "rehne do",
    "\u0B30\u0B16\u0B3F\u0B26\u0B3F\u0B05",
    "\u0B2E\u0B24\u0B47 \u0B15\u0B47\u0B09\u0B01\u0B20\u0B3F \u0B2C\u0B3F \u0B06\u0B17\u0B4D\u0B30\u0B39 \u0B28\u0B3E\u0B39\u0B3F\u0B01",
    "call band karo",
  ];
  for (const phrase of phrases) {
    assert.equal(isNotInterested(phrase), true, phrase);
    const result = turn(courseState(), phrase);
    assert.equal(result.notInterested, true, phrase);
    assert.equal(result.endCall, true, phrase);
  }
});

test("which program explains the selected course and resumes the pending question", () => {
  assert.equal(asksWhichProgram("\u0B15\u0B47\u0B09\u0B01 \u0B2A\u0B4D\u0B30\u0B4B\u0B17\u0B4D\u0B30\u0B3E\u0B2E"), true);
  const asked = turn(parentAgreeState(), "Kaun sa program?");
  assert.equal(asked.knowledge, true);
  assert.equal(asked.unclear, false);
  assert.equal(asked.state.current, "parentAgree");
  assert.equal(asked.state.parentDecision, null);
  const answer = spokenCourses("or", xavierCourses, "Diploma in Hotel Management");
  assert.match(answer, /Diploma in Hotel Management/);
  assert.match(answer, /Aame|katha heu|1 year/i);
  assert.doesNotMatch(answer, /knowledge base/i);
  const spoken = nextSpokenReply({ language: "or", applied: asked, knowledgeAnswer: answer });
  assert.match(spoken.say, /Diploma in Hotel Management/);
  assert.doesNotMatch(spoken.say, /knowledge base|did not catch|\u0B36\u0B41\u0B23\u0B3F \u0B2A\u0B3E\u0B30\u0B3F\u0B32\u0B3F/i);
  assert.match(spoken.say, /join|\u0B30\u0B3E\u0B1C\u0B3F|parents|agreed/i);
});

test("course list answers stay short Odia and do not say I could not hear", () => {
  assert.equal(looksLikeQuestion("\u0B39\u0B41\u0B01, \u0B15\u0B47\u0B09\u0B01 \u0B15\u0B47\u0B09\u0B01 \u0B15\u0B4B\u0B30\u0B4D\u0B38 \u0B05\u0B1B\u0B3F \u0B15\u0B3F?"), true);
  const asked = turn(courseState(), "hun, kaun kaun se courses hain?");
  assert.equal(asked.knowledge, true);
  assert.equal(asked.unclear, false);
  assert.equal(asked.state.current, "course");
  const answer = spokenCourses("or", xavierCourses);
  assert.match(answer, /Bachelor of Hotel Management/);
  assert.match(answer, /Diploma in Hotel Management/);
  assert.match(answer, /Xavier/i);
  assert.match(answer, /2/);
  const spoken = nextSpokenReply({ language: "or", applied: asked, knowledgeAnswer: answer });
  assert.doesNotMatch(spoken.say, /did not catch/i);
  assert.match(spoken.say, /course|katha|Diploma|Bachelor/i);
});

test("ACM is not saved as stream and PCM correction becomes the saved answer", () => {
  const first = turn(streamState(), "ACM");
  assert.equal(first.unclear, true);
  assert.equal(first.state.stream, null);
  assert.equal(first.state.current, "stream");
  const corrected = turn(first.state, "PCM");
  assert.equal(corrected.unclear, false);
  assert.equal(corrected.state.stream, "PCM");
  assert.equal(corrected.state.current, "city");
  const again = turn(corrected.state, "PCB");
  assert.equal(again.state.stream, "PCM");
  assert.notEqual(again.state.current, "stream");
});

test("parent agreement clarifies twice then skips without copying discussed into decision", () => {
  let state = parentAgreeState();
  const first = turn(state, "9");
  assert.equal(first.unclear, true);
  assert.equal(first.state.current, "parentAgree");
  assert.equal(first.state.parentDecision, null);
  const second = turn(first.state, "sei naam");
  assert.equal(second.unclear, true);
  assert.equal(second.state.current, "parentAgree");
  const third = turn(second.state, "umm");
  assert.equal(third.unclear, false);
  assert.equal(third.state.parentDecision, null);
  assert.equal(third.state.parentDiscussed, true);
  assert.notEqual(third.state.current, "parentAgree");
  assert.equal(third.state.current, "budget");
});

test("a fees question stays on the call and keeps the current slot", () => {
  const named = courseState();
  const asked = turn(named, "what are the fees?");
  assert.equal(isFeeTalk("what are the fees?"), true);
  assert.equal(asked.knowledge, true);
  assert.equal(asked.endCall, false);
  assert.equal(asked.feeHandoff, false);
  assert.equal(asked.notInterested, false);
  assert.equal(asked.state.budgetComfort, "counsellor");
  assert.equal(asked.state.current, "course");
  assert.equal(isFeeTalk("kitna paisa lagega"), true);
  assert.equal(isFeeTalk("fees kitna hai"), true);
  assert.equal(asked.state.courseInterest, null);
  const fee = spokenFees("or", xavierCourses);
  assert.match(fee, /ଚଉତିରିଶ ହଜାର/);
  assert.doesNotMatch(fee, /WhatsApp|\d{4,}|Bachelor of Hotel Management:/);
  const spoken = nextSpokenReply({ language: "or", applied: asked, knowledgeAnswer: fee });
  assert.equal(spoken.ended, false);
  assert.match(spoken.say, /ଏକ ଲକ୍ଷ ଚଉଷଠି ହଜାର/);
  assert.doesNotMatch(spoken.say, /which course|agrhee|WhatsApp/i);
  assert.equal(isNotInterested("nahi"), false);
  assert.equal(isNotInterested("course nahi lena"), true);
  assert.equal(isNotInterested("admission nahi"), true);
  const both = turn(named, "fees bahut hai, course nahi lena");
  assert.equal(both.notInterested, true);
  assert.equal(both.feeHandoff, false);
  assert.match(say.notInterested.or, /ଭଲ ଲାଗିଲା/);
  assert.doesNotMatch(say.notInterested.or, /ଆଗ୍ରହ ନାହିଁ/);
  assert.match(say.feeHandoff.en, /counsellor will contact you/i);
  assert.match(say.feeHandoff.hi, /counsellor|संपर्क/);
  assert.doesNotMatch(say.feeHandoff.en, /WhatsApp|rupee|₹|\d{4,}/i);
});

test("flow snapshots restore skipped slots and reject junk without changing the engine", () => {
  const state = emptyFlow();
  state.availability = true;
  state.current = "city";
  state.skipped = ["name", "studyClass", "course", "interest"];
  const snapshot = serializeFlow(state);
  assert.match(snapshot, /^__FLOW_STATE__:/);
  const restored = parseFlowSnapshot(snapshot);
  assert.equal(restored?.current, "city");
  assert.deepEqual(restored?.skipped, ["name", "studyClass", "course", "interest"]);
  assert.equal(restored?.availability, true);
  assert.equal(parseFlowSnapshot("not-json"), null);
  assert.equal(parseFlowSnapshot('__FLOW_STATE__:{"current":"hacked"}')?.current, "availability");
  const hidden = visibleTranscriptTurns([
    { text: snapshot },
    { text: "Hello from the agent" },
  ]);
  assert.equal(hidden.length, 1);
  assert.equal(hidden[0].text, "Hello from the agent");
});

test("identity questions get an answer instead of I-could-not-hear", () => {
  const ready = turn(emptyFlow(), "yes").state;
  const who = turn(ready, "who are you?");
  assert.equal(who.knowledge, true);
  assert.equal(who.unclear, false);
  assert.equal(who.state.current, "name");
  const named = turn(ready, "mera naam Ritesh, tumhara naam kya hai?");
  assert.equal(named.unclear, false);
  assert.match(String(named.slots.name), /Ritesh/i);
  assert.equal(named.knowledge, true);
  const odia = turn(ready, "\u0B2E\u0B4B \u0B28\u0B3E\u0B01 \u0B30\u0B3F\u0B24\u0B47\u0B36, \u0B24\u0B2E \u0B28\u0B3E\u0B01 \u0B15\u0B23?");
  assert.equal(odia.unclear, false);
  assert.equal(String(odia.slots.name), "Ritesh");
  const spoken = nextSpokenReply({
    language: "en",
    applied: who,
    knowledgeAnswer: "Hi, I'm Priya from Xavier Hotel Management admissions in Bhubaneswar.",
  });
  assert.match(spoken.say, /Priya|Xavier/i);
  assert.doesNotMatch(spoken.say, /did not catch|Sorry, once more/i);
});

test("course answers like hotel management course or kitchen are not treated as unknown", () => {
  const hotel = turn(courseState(), "hotel management course");
  assert.equal(hotel.knowledge, false);
  assert.equal(hotel.unclear, false);
  assert.equal(hotel.state.courseInterest, "Bachelor of Hotel Management");
  const kitchen = turn(courseState(), "kitchen and operations");
  assert.equal(kitchen.state.courseInterest, "Bachelor of Hotel Management");
  const second = turn(courseState(), "dui number course");
  assert.match(second.state.courseInterest || "", /diploma/i);
});

test("haan on name retries the name question instead of looping I-could-not-hear", () => {
  const ready = emptyFlow();
  ready.availability = true;
  ready.skipped = ["intent"];
  ready.current = "name";
  const first = turn(ready, "haan");
  assert.equal(first.unclear, true);
  assert.equal(first.state.current, "name");
  const spoken = nextSpokenReply({ language: "hi", applied: first });
  assert.doesNotMatch(spoken.say, /सुन नहीं|did not catch/i);
  const second = turn(first.state, "haan");
  assert.equal(second.unclear, true);
  assert.equal(second.state.current, "name");
});

test("a hotel question is answered and the enquiry slot stays open", () => {
  const asked = turn(courseState(), "what is hotel management?");
  assert.equal(asked.knowledge, true);
  assert.equal(asked.unclear, false);
  assert.equal(asked.state.current, "course");
  assert.equal(asked.state.courseInterest, null);
  const answer = answerHotel("what is hotel management?", "en", [
    { name: "Bachelor of Hotel Management", duration: "3 years", seats: "120" },
    { name: "Diploma in Hotel Management", duration: "1 year", seats: "40" },
  ], "Xavier Hotel Management");
  assert.match(answer, /kitchen/i);
  assert.match(answer, /front office/i);
  const spoken = nextSpokenReply({ language: "en", applied: asked, knowledgeAnswer: answer });
  assert.match(spoken.say, /kitchen/i);
  assert.equal(asked.holdScript, true);
  assert.doesNotMatch(spoken.say, /which course/i);
  assert.doesNotMatch(spoken.say, /did not catch|Sorry, once more/i);
});

test("did not understand explains the current question instead of skipping it", () => {
  const ready = turn(emptyFlow(), "yes").state;
  const name = turn(ready, "samajh nahi aaya");
  assert.equal(name.knowledge, true);
  assert.equal(name.state.nameDeclined, false);
  assert.equal(name.state.current, "name");
  const course = turn(courseState(), "mujhe samajh me nahi aaya");
  assert.equal(course.knowledge, true);
  assert.equal(course.state.current, "course");
  assert.equal(course.state.courseInterest, null);
  const explain = explainSlot("course", "en", [
    { name: "Bachelor of Hotel Management", duration: "3 years" },
    { name: "Diploma in Hotel Management", duration: "1 year" },
  ]);
  assert.match(explain, /Bachelor of Hotel Management/);
  assert.match(explain, /Diploma/);
  const spoken = nextSpokenReply({ language: "en", applied: course, knowledgeAnswer: explain });
  assert.match(spoken.say, /two courses/i);
  assert.match(spoken.say, /which course/i);
});

test("a fee question keeps a named course and does not hang up", () => {
  const fees = turn(emptyFlow(), "fees kitna hai");
  assert.equal(fees.knowledge, true);
  assert.equal(fees.endCall, false);
  assert.equal(fees.later, false);
  assert.equal(fees.notInterested, false);
  const placement = answerHotel("placement kaisa hai", "hi", []);
  assert.match(placement, /salary|cruise|hotel/i);
  const picked = turn(courseState(), "I want diploma, what are the fees?");
  assert.equal(picked.knowledge, true);
  assert.equal(picked.endCall, false);
  assert.equal(picked.state.courseInterest, "Diploma in Hotel Management");
});

test("enquiry note captures filled slots", () => {
  let state = turn(emptyFlow(), "yes").state;
  state = turn(state, "Ravi Kumar").state;
  state = turn(state, "hotel management course").state;
  state = turn(state, "haan").state;
  state = turn(state, "passed").state;
  state = turn(state, "Cuttack").state;
  const note = enquiryFromConversation(state);
  assert.match(note.note, /Ravi Kumar/);
  assert.match(note.note, /Bachelor of Hotel Management/);
  assert.match(note.note, /Interest: yes/);
  assert.match(note.note, /Class 12: passed/);
  assert.match(note.note, /Cuttack/);
  assert.equal(note.patch.name, "Ravi Kumar");
  assert.equal(note.patch.city, "Cuttack");
  assert.equal(note.patch.courseInterest, "Bachelor of Hotel Management");
  assert.equal(note.patch.studyLevel, "12-pass");
  assert.equal(note.patch.interested, true);
});

test("an unrelated question is answered without being saved as a city", () => {
  let state = turn(emptyFlow(), "yes").state;
  state = turn(state, "Ravi Kumar").state;
  state = turn(state, "hotel management course").state;
  state = turn(state, "haan").state;
  state = turn(state, "passed").state;
  assert.equal(state.current, "city");
  const asked = turn(state, "What is artificial intelligence?");
  assert.equal(asked.knowledge, true);
  assert.equal(asked.holdScript, true);
  assert.equal(asked.state.city, null);
  assert.equal(asked.state.current, "city");
  const spoken = nextSpokenReply({
    language: "en",
    applied: asked,
    knowledgeAnswer: "Artificial intelligence is software that learns patterns and helps people with tasks, like a very fast assistant.",
  });
  assert.match(spoken.say, /learns patterns/i);
  assert.doesNotMatch(spoken.say, /which city/i);
  const follow = turn(asked.state, "Can AI replace software developers?");
  assert.equal(follow.knowledge, true);
  assert.equal(follow.holdScript, true);
  assert.equal(follow.state.city, null);
  const why = turn(follow.state, "why?");
  assert.equal(why.knowledge, true);
  assert.equal(why.holdScript, true);
  assert.equal(why.unclear, false);
});

test("a stream explanation is not stored as the stream, then a real answer is", () => {
  const asked = turn(streamState(), "What is the difference between PCM and PCB?");
  assert.equal(asked.knowledge, true);
  assert.equal(asked.holdScript, true);
  assert.equal(asked.state.stream, null);
  assert.equal(asked.state.current, "stream");
  const spoken = nextSpokenReply({
    language: "en",
    applied: asked,
    knowledgeAnswer: "PCM is physics, chemistry and maths. PCB is physics, chemistry and biology.",
  });
  assert.match(spoken.say, /physics/i);
  assert.doesNotMatch(spoken.say, /12th stream/i);
  const saved = turn(asked.state, "PCM");
  assert.equal(saved.state.stream, "PCM");
  assert.equal(shouldHoldEnquiry("why?", 2, "stream"), true);
});

test("a follow-up does not drag the caller back to the form", () => {
  const first = turn(courseState(), "what is hotel management?");
  assert.equal(first.holdScript, true);
  const again = turn(first.state, "explain it more simply");
  assert.equal(again.knowledge, true);
  assert.equal(again.holdScript, true);
  assert.equal(again.state.courseInterest, null);
  const spoken = nextSpokenReply({
    language: "en",
    applied: again,
    knowledgeAnswer: "A hotel is a house for guests. The kitchen cooks, and the front desk welcomes them.",
  });
  assert.match(spoken.say, /front desk/i);
  assert.doesNotMatch(spoken.say, /which course/i);
});

test("fees during the opening question do not demand a name or hang up", () => {
  const ready = turn(emptyFlow(), "yes").state;
  const asked = turn(ready, "what are the fees?");
  assert.equal(asked.knowledge, true);
  assert.equal(asked.endCall, false);
  assert.equal(asked.state.name, null);
  assert.equal(asked.state.current, "name");
  const fee = answerHotel("what are the fees?", "en", []);
  assert.match(fee, /two lakh ninety-four thousand/);
  assert.match(fee, /thirty-four thousand/);
  assert.doesNotMatch(fee, /sent your details|WhatsApp/i);
});

test("one sentence can fill name, city and course without sharing memory across callers", () => {
  const ready = turn(emptyFlow(), "yes").state;
  const other = emptyFlow();
  const packed = turn(ready, "my name is Ravi from Cuttack and I want diploma");
  assert.match(String(packed.slots.name), /Ravi/);
  assert.equal(packed.state.city, "Cuttack");
  assert.equal(packed.state.courseInterest, "Diploma in Hotel Management");
  assert.equal(other.name, null);
  assert.equal(other.city, null);
  const bye = turn(packed.state, "thank you, bye");
  assert.equal(bye.endCall, true);
});

test("a course correction replaces the saved course and an empty transcript is not a fake answer", () => {
  let state = turn(emptyFlow(), "yes").state;
  state = turn(state, "Ravi Kumar").state;
  state = turn(state, "passed").state;
  state = turn(state, "hotel management course").state;
  assert.equal(state.courseInterest, "Bachelor of Hotel Management");
  const corrected = turn(state, "actually I want diploma instead");
  assert.equal(corrected.state.courseInterest, "Diploma in Hotel Management");
  assert.equal(corrected.slots.courseInterest, "Diploma in Hotel Management");
  assert.equal(corrected.unclear, false);
  const blank = turn(corrected.state, "   ");
  assert.equal(blank.unclear, true);
  assert.equal(blank.knowledge, false);
  const spoken = nextSpokenReply({ language: "en", applied: blank });
  assert.doesNotMatch(spoken.say, /could not hear|did not catch/i);
});

test("Hinglish is heard as Hindi and speech recognition is not locked to English", () => {
  assert.equal(detectLanguage("bhai fees kitna hai"), "hi");
  assert.equal(detectLanguage("Hindi mein samjhao"), "hi");
  assert.equal(sttLanguageCode(""), "auto");
  assert.equal(sttLanguageCode("unknown"), "auto");
  assert.equal(sttLanguageCode("od-IN"), "or-IN");
  assert.equal(sttLanguageCode("hi-IN"), "hi-IN");
  assert.equal(sttLanguageCode("auto", "or"), "auto");
  assert.equal(sttLanguageCode(undefined, "or"), "auto");
  assert.equal(sttLanguageCode("auto", "hi"), "auto");
});

test("speech end commits the partial transcript", () => {
  const memory = { lastPartial: "", emitted: "" };
  const partial = interpretStt({ event: "transcript.partial", transcript: "How much is the fee?" }, memory);
  assert.equal(partial?.final, false);
  const end = interpretStt({ event: "vad.speech_end" }, memory);
  assert.equal(end?.final, true);
  assert.equal(end?.text, "How much is the fee?");
  assert.equal(interpretStt({ event: "vad.speech_end" }, memory), null);
});

test("not understanding a general answer stays on that answer", () => {
  assert.equal(explainsPreviousAnswer("mujhe samajh nahi aaya", "general"), true);
  assert.equal(explainsPreviousAnswer("mujhe samajh nahi aaya", "follow-up"), true);
  assert.equal(explainsPreviousAnswer("I did not understand", null), false);
  const asked = turn(emptyFlow(), "What is artificial intelligence?");
  const again = turn(asked.state, "mujhe samajh nahi aaya");
  assert.equal(again.knowledge, true);
  assert.equal(again.holdScript, true);
  const fresh = turn(emptyFlow(), "yes");
  const slot = turn(fresh.state, "mujhe samajh nahi aaya");
  assert.equal(slot.holdScript, false);
});

test("class 10 stops the 12th script and offers one later call", () => {
  assert.equal(earlyStudyLevel("I have passed class 12"), null);
  assert.equal(earlyStudyLevel("main 12th appearing hoon"), null);
  assert.equal(earlyStudyLevel("main 10 class me hu"), "10");
  assert.equal(earlyStudyLevel("I am in 11th"), "11");
  assert.equal(earlyStudyLevel("10th pass"), "10");
  const ready = courseState();
  const picked = turn(ready, "hotel management");
  assert.equal(picked.state.current, "interest");
  const early = turn(picked.state, "main 10 class me hu");
  assert.equal(early.state.studyLevel, "10");
  assert.equal(early.state.current, "laterCall");
  assert.equal(early.knowledge, true);
  const spoken = nextSpokenReply({
    language: "en",
    applied: early,
    knowledgeAnswer: say.earlyClass.en("10"),
  });
  assert.match(spoken.say, /Class 10 is too early/i);
  assert.match(spoken.say, /class 12/i);
  assert.match(spoken.say, /save a call/i);
  assert.doesNotMatch(spoken.say, /or are you still appearing/i);
  const repeat = turn(early.state, "10th class");
  assert.equal(repeat.state.current, "laterCall");
  assert.doesNotMatch(questionFor(repeat.state.current, "en"), /or are you still appearing/i);
  const fees = turn(early.state, "what are the fees?");
  assert.equal(fees.knowledge, true);
  assert.equal(fees.endCall, false);
  assert.equal(fees.notInterested, false);
  assert.equal(fees.state.current, "laterCall");
  const saved = turn(early.state, "haan");
  assert.equal(saved.state.intakeYear, "later");
  assert.equal(saved.endCall, true);
  assert.equal(saved.state.current, "close");
  const unnamed = turn(emptyFlow(), "main 10 class me hu");
  assert.equal(unnamed.state.current, "name");
  const named = turn(unnamed.state, "Ravi Kumar");
  assert.equal(named.state.name, "Ravi Kumar");
  assert.equal(named.state.current, "laterCall");
  const later = turn(named.state, "haan");
  assert.equal(later.state.intakeYear, "later");
  assert.equal(later.state.current, "close");
  const note = enquiryFromConversation(early.state);
  assert.match(note.note, /class 10, not eligible yet/i);
  const no = turn(early.state, "nahi");
  assert.equal(no.endCall, true);
  assert.notEqual(no.state.current, "twelfth");
});

test("declining a name still leaves room for a later question", () => {
  const ready = turn(emptyFlow(), "yes").state;
  const skipped = turn(ready, "I will not say my name");
  assert.equal(skipped.state.nameDeclined, true);
  assert.equal(skipped.state.current, "course");
  const science = turn(skipped.state, "What is artificial intelligence?");
  assert.equal(science.knowledge, true);
  assert.equal(science.holdScript, true);
  assert.equal(science.state.courseInterest, null);
});

test("detectLanguage follows English, Hindi, and Odia", () => {
  assert.equal(detectLanguage("What course are you offering?"), "en");
  assert.equal(detectLanguage("aap kaun ho"), "hi");
  assert.equal(detectLanguage("bhai class 10 mein hoon"), "hi");
  assert.equal(detectLanguage("mujhe bataiye placement kya hota hai"), "hi");
  assert.equal(detectLanguage("fees kitna hai"), "hi");
  assert.equal(detectLanguage("\u0B2E\u0B4B \u0B28\u0B3E\u0B01 \u0B30\u0B3F\u0B24\u0B47\u0B36"), "or");
  assert.equal(detectLanguage("Ravi Kumar"), null);
  assert.equal(resolveCallLanguage("hi", "bachelor course fees"), "hi");
  assert.equal(resolveCallLanguage("or", "bhai mujhe hindi mein batao"), "hi");
  assert.equal(resolveCallLanguage("or", "Yes, okay"), "or");
  assert.equal(resolveCallLanguage("or", "Hello"), "or");
  assert.equal(resolveCallLanguage("auto", "What course are you offering?"), "auto");
  assert.equal(resolveCallLanguage("or", "hindi main bolo"), "hi");
  assert.equal(resolveCallLanguage("or", "english mein bolo"), "en");
  assert.equal(resolveCallLanguage("or", "speak english"), "en");
  assert.equal(resolveCallLanguage("or", "odia re bolo"), "or");
  assert.equal(resolveCallLanguage("or", "hindi mein samjhao"), "hi");
  assert.equal(resolveCallLanguage("or", "What is the fee?"), "or");
  assert.equal(resolveCallLanguage("or", "bhai fees kitna hai"), "or");
  assert.equal(resolveCallLanguage("or", "haan"), "or");
  assert.equal(resolveCallLanguage("en", "\u0b13\u0b21\u0b3c\u0b3f\u0b06\u0b30\u0b47 \u0b15\u0b41\u0b39\u0b28\u0b4d\u0b24\u0b41"), "or");
  assert.match(openingLine("auto", "Xavier Hotel Management"), /नमस्ते/);
  const odiaOpen = openingLine("or", "Xavier Hotel Management");
  assert.match(odiaOpen, /\u0b28\u0b2e\u0b38\u0b4d\u0b15\u0b3e\u0b30/);
  assert.doesNotMatch(odiaOpen, /Hello|नमस्ते/);
  const named = turn(turn(emptyFlow(), "yes").state, "My name is Ravi Kumar");
  assert.equal(named.state.current, "course");
  const stayOdia = nextSpokenReply({ language: "or", applied: named });
  assert.match(stayOdia.say, /\u0B15\u0B4B\u0B30\u0B4D\u0B38/);
});

test("an unclear answer asks to repeat instead of looping the same line", () => {
  const unclear = turn(courseState(), "Viplava");
  assert.equal(unclear.unclear, true);
  const spoken = nextSpokenReply({ language: "hi", applied: unclear });
  assert.match(spoken.say, /\u0915\u094B\u0930\u094D\u0938|\u0930\u0941\u091A\u093F/);
  assert.doesNotMatch(spoken.say, /\u092B\u093F\u0930 \u0938\u0947|\u0915\u094D\u0932\u093F\u092F\u0930|did not catch/i);
  const again = turn(unclear.state, "asdfgh");
  assert.equal(again.unclear, true);
  assert.equal(again.state.current, "course");
});

function sampleDesk(): Desk {
  return {
    collegeName: "Xavier Hotel Management",
    collegeCity: "Bhubaneswar",
    academicYear: "2026-27",
    defaultLanguage: "or",
    voiceOpenChat: "",
    feeSummary: "Counsellor shares the approved fee sheet on a campus visit.",
    hostelSummary: "Hostel is confirmed on the campus visit.",
    callingStart: 9,
    callingEnd: 20,
    exoPhone: "",
    callVoice: "priya",
    agentField: "education",
    courses: [{
      id: "c1",
      name: "Bachelor of Hotel Management",
      eligibility: "12th with 50%",
      fees: "Counsellor shares the current fee sheet.",
      duration: "3 years",
      seats: "120",
      intake: "2026-27",
      description: "Kitchen, front office, and housekeeping.",
    }],
    articles: [{ id: "a1", title: "Fees", category: "fees", body: "This desk does not collect a fee and does not send a payment link." }],
    counsellors: [],
  };
}

test("college sheet packs courses and the desk fee note for Gemini", () => {
  const sheet = collegeSheet(sampleDesk());
  assert.match(sheet, /Xavier Hotel Management/);
  assert.match(sheet, /Bachelor of Hotel Management/);
  assert.match(sheet, /Fee note:/);
  assert.match(sheet, /approved fee sheet/);
  assert.doesNotMatch(sheet, /Razorpay|pay now/i);
});

test("Verified fee answers bypass Gemini even when configured", async () => {
  const originalFetch = globalThis.fetch;
  const originalBase = process.env.LLM_BASE_URL;
  const originalKey = process.env.GEMINI_API_KEY;
  const originalLlm = process.env.LLM_API_KEY;
  let sent = "";
  let calls = 0;
  process.env.LLM_BASE_URL = "https://generativelanguage.googleapis.com/v1beta/openai";
  process.env.GEMINI_API_KEY = originalKey || "test-gemini-key";
  globalThis.fetch = (async (_url: unknown, init?: { body?: string }) => {
    sent = String(init?.body || "");
    calls += 1;
    const content = calls === 1
      ? "ଫି ସିଟ୍ କାଉନସେଲର ନିଶ୍ଚିତ କରିବେ।"
      : "Tuition is 85000 rupees a year.";
    return {
      ok: true,
      json: async () => ({ choices: [{ message: { content } }] }),
    } as Response;
  }) as typeof fetch;
  try {
    assert.equal(llmConfigured(), true);
    const spoken = await answerOpenly({
      text: "fees kitna hai",
      history: [],
      language: "or",
      collegeName: "Xavier Hotel Management",
      city: "Bhubaneswar",
      pending: "Which course are you interested in?",
      bridge: false,
      follow: false,
      sheet: collegeSheet(sampleDesk()),
    });
    assert.match(spoken, /ଚଉତିରିଶ ହଜାର/);
    assert.equal(calls, 0);
    const invented = await answerOpenly({
      text: "what are the fees?",
      history: [],
      language: "en",
      collegeName: "Xavier Hotel Management",
      city: "Bhubaneswar",
      pending: "",
      bridge: false,
      follow: false,
      sheet: collegeSheet(sampleDesk()),
    });
    assert.match(invented, /two lakh ninety-four thousand/);
    assert.doesNotMatch(invented, /85000/);
    assert.equal(calls, 0);
  } finally {
    globalThis.fetch = originalFetch;
    if (originalBase === undefined) delete process.env.LLM_BASE_URL;
    else process.env.LLM_BASE_URL = originalBase;
    if (originalKey === undefined) delete process.env.GEMINI_API_KEY;
    else process.env.GEMINI_API_KEY = originalKey;
    if (originalLlm === undefined) delete process.env.LLM_API_KEY;
    else process.env.LLM_API_KEY = originalLlm;
  }
});

test("Verified fees also work offline", async () => {
  const originalBase = process.env.LLM_BASE_URL;
  const originalKey = process.env.GEMINI_API_KEY;
  const originalLlm = process.env.LLM_API_KEY;
  const originalSarvam = process.env.SARVAM_API_KEY;
  process.env.LLM_BASE_URL = "https://generativelanguage.googleapis.com/v1beta/openai";
  delete process.env.GEMINI_API_KEY;
  delete process.env.LLM_API_KEY;
  delete process.env.SARVAM_API_KEY;
  try {
    assert.equal(llmConfigured(), false);
    const spoken = await answerOpenly({
      text: "fees kitna hai",
      history: [],
      language: "en",
      collegeName: "Xavier Hotel Management",
      pending: "",
      bridge: false,
      follow: false,
    });
    assert.match(spoken, /thirty-four thousand/);
    assert.equal(spoken, answerHotel("what are the fees?", "en", []));
  } finally {
    if (originalBase === undefined) delete process.env.LLM_BASE_URL;
    else process.env.LLM_BASE_URL = originalBase;
    if (originalKey) process.env.GEMINI_API_KEY = originalKey;
    if (originalLlm) process.env.LLM_API_KEY = originalLlm;
    if (originalSarvam) process.env.SARVAM_API_KEY = originalSarvam;
  }
});

test("open voice only saves a confirmed caller name", async () => {
  const { flowFromLead, openNameStep } = await import("../packages/agent/src/conversation");
  const flow = flowFromLead({ name: "WhatsApp student" });
  assert.equal(openNameStep(flow, "hello", "en").ask, true);
  assert.match(openNameStep(flow, "Mera naam Ananya Das hai", "hi").say || "", /Ananya Das/);
  assert.equal(openNameStep(flow, "yes", "en").save, "Ananya Das");
  const known = flowFromLead({ name: "Ananya Das" });
  assert.deepEqual(openNameStep(known, "hello", "en"), {});
  const unknown = emptyFlow();
  openNameStep(unknown, "hello", "en");
  assert.deepEqual(openNameStep(unknown, "skip", "en"), {});
  assert.equal(unknown.nameDeclined, true);
});

test("Odia and Hindi city utterances normalize to clean English city names", async () => {
  const { extractCity } = await import("../packages/agent/src/english-name");
  assert.equal(extractCity("ମୁଁ ଭୁବନେଶ୍ୱରରୁ କହୁଛି।"), "Bhubaneswar");
  assert.equal(extractCity("ମୁଁ କଟକରୁ କହୁଛି"), "Cuttack");
  assert.equal(extractCity("मैं भुवनेश्वर से बोल रहा हूँ"), "Bhubaneswar");
  assert.equal(extractCity("from Puri"), "Puri");

  const cityState = { ...emptyFlow(), current: "city" as const };
  const cityTurn = applyUtterance(cityState, "ମୁଁ ଭୁବନେଶ୍ୱରରୁ କହୁଛି।", ["Bachelor of Hotel Management"], "or");
  assert.equal(cityTurn.state.city, "Bhubaneswar");
  assert.equal(cityTurn.slots.city, "Bhubaneswar");

  const visitState = { ...emptyFlow(), current: "visitWhen" as const, visitRequested: true };
  const visitTurn = applyUtterance(visitState, "ଆପଣ କୁହନ୍ତୁ।", ["Bachelor of Hotel Management"], "or");
  assert.equal(visitTurn.state.visitWhen, "counsellor will confirm");
  assert.equal(visitTurn.slots.bestTime, "counsellor will confirm");
});

test("course-specific fees are spoken without confusing Diploma and PG Diploma", () => {
  assert.match(answerHotel("PG Diploma fees?", "en", []), /ninety-four thousand rupees.*thirty-four thousand/);
  assert.match(answerHotel("Diploma fees?", "en", []), /eighty-four thousand rupees/);
  assert.match(answerHotel("एम एच एम फीस", "hi", []), /एक लाख चौंसठ हज़ार.*चौंतीस हज़ार/);
  assert.match(answerHotel("BHM ଫି କେତେ", "or", []), /ଦୁଇ ଲକ୍ଷ ଚଉରାନବେ ହଜାର/);
});
