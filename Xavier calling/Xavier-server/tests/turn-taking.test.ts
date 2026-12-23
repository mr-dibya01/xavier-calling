import assert from "node:assert/strict";
import test from "node:test";
import {
  BARGE_IN_FRAMES,
  BARGE_IN_GRACE_MS,
  BargeInDetector,
  ECHO_TAIL_MS,
  PLAYAHEAD_MS,
  PlaybackGate,
  SILENCE_CHECK_MS,
  SPEECH_RMS,
  chunkDurationMs,
  isCallerSpeech,
  looksLikeEcho,
  isHeardFragment,
  isKeypadOrNoise,
  isRecentEcho,
  FINAL_WAIT_MS,
  preferFullerTranscript,
  nextChunkDueAt,
  nextSilenceAction,
  pcmRms,
} from "../apps/voice/src/turn-taking";

function tone(samples: number, amplitude: number) {
  const pcm = Buffer.alloc(samples * 2);
  for (let index = 0; index < samples; index += 1) {
    pcm.writeInt16LE(amplitude, index * 2);
  }
  return pcm;
}

test("playback gate discards leftover chunks after an interruption", () => {
  const gate = new PlaybackGate();
  const first = gate.begin();
  const sent: number[] = [];
  for (const chunk of [1, 2, 3, 4, 5]) {
    if (chunk === 3) gate.interrupt();
    if (gate.isCurrent(first)) sent.push(chunk);
  }
  assert.deepEqual(sent, [1, 2]);
  const second = gate.begin();
  assert.equal(gate.isCurrent(first), false);
  assert.equal(gate.isCurrent(second), true);
});

test("caller speech energy is detected while silence is not", () => {
  assert.equal(isCallerSpeech(tone(160, 0)), false);
  assert.equal(pcmRms(tone(160, 0)) < 10, true);
  assert.equal(isCallerSpeech(tone(160, 400), SPEECH_RMS), false);
  assert.equal(isCallerSpeech(tone(160, 4000)), true);
  assert.ok(BARGE_IN_FRAMES >= 18);
  assert.ok(BARGE_IN_GRACE_MS >= 900);
  assert.ok(FINAL_WAIT_MS >= 1400);
});

test("small noise and short bursts do not barge-in", () => {
  const detector = new BargeInDetector();
  for (let index = 0; index < 20; index += 1) {
    assert.equal(detector.observe(800, 50 + index * 20), false);
  }
  assert.equal(detector.observe(4000, BARGE_IN_GRACE_MS + 20), false);
  assert.equal(detector.observe(4000, BARGE_IN_GRACE_MS + 40), false);
  assert.equal(detector.observe(200, BARGE_IN_GRACE_MS + 60), false);
});

test("TTS echo during grace is not barge-in, real speech after it is", () => {
  const detector = new BargeInDetector();
  for (let index = 0; index < 10; index += 1) {
    assert.equal(detector.observe(2800, 40 + index * 70), false);
  }
  const loudEcho = 4000;
  for (let index = 0; index < BARGE_IN_FRAMES + 2; index += 1) {
    assert.equal(detector.observe(loudEcho, BARGE_IN_GRACE_MS + 20 + index * 20), false);
  }
  const talker = new BargeInDetector();
  talker.observe(120, 100);
  talker.observe(140, BARGE_IN_GRACE_MS);
  for (let index = 0; index < BARGE_IN_FRAMES - 1; index += 1) {
    assert.equal(talker.observe(5000, BARGE_IN_GRACE_MS + 20 + index * 20), false);
  }
  assert.equal(talker.observe(5000, BARGE_IN_GRACE_MS + 20 + BARGE_IN_FRAMES * 20), true);
});

test("playback keeps a lead buffer so Exotel does not underrun", () => {
  const started = 10_000;
  assert.equal(nextChunkDueAt(started, 200), started);
  assert.equal(nextChunkDueAt(started, PLAYAHEAD_MS), started);
  assert.equal(nextChunkDueAt(started, PLAYAHEAD_MS + 200), started + 200);
  assert.ok(PLAYAHEAD_MS >= 300);
});

test("echo of the current TTS line is ignored as barge-in", () => {
  const spoken = "Is this a good time to talk about your admission enquiry?";
  assert.equal(looksLikeEcho("is this a good time to talk", spoken), true);
  assert.equal(looksLikeEcho("what is the hostel fee", spoken), false);
  assert.equal(isRecentEcho("is this a good time to talk", spoken, 1_000, 1_500), true);
  assert.equal(isRecentEcho("is this a good time to talk", spoken, 1_000, 1_000 + ECHO_TAIL_MS - 50), true);
  assert.equal(isRecentEcho("is this a good time to talk", spoken, 1_000, 1_000 + ECHO_TAIL_MS + 200), false);
  assert.ok(ECHO_TAIL_MS >= 4000);
});

test("a short fragment yields to the fuller transcript", () => {
  assert.equal(isHeardFragment("Would you"), true);
  assert.equal(isHeardFragment("Hmm"), true);
  assert.equal(isHeardFragment("I"), true);
  assert.equal(isHeardFragment("Mudiyare Kuhantu"), false);
  assert.equal(isHeardFragment("diploma"), false);
  assert.equal(preferFullerTranscript("Would you", "Mudiyare Kuhantu"), "Mudiyare Kuhantu");
  assert.equal(preferFullerTranscript("hotel", "hotel management"), "hotel management");
});

test("keypad digits and spoken PIN tones are noise, not a student turn", () => {
  assert.equal(isKeypadOrNoise("6"), true);
  assert.equal(isKeypadOrNoise("1234"), true);
  assert.equal(isKeypadOrNoise("1 2 3 4"), true);
  assert.equal(isKeypadOrNoise("one two three"), true);
  assert.equal(isKeypadOrNoise("six"), true);
  assert.equal(isKeypadOrNoise("haan"), false);
  assert.equal(isKeypadOrNoise("Divya"), false);
  assert.equal(isHeardFragment("1234"), true);
  assert.equal(preferFullerTranscript("1234", "haan"), "haan");
});

test("a short keypad burst after grace is not barge-in", () => {
  const detector = new BargeInDetector();
  detector.observe(120, 100);
  detector.observe(140, BARGE_IN_GRACE_MS);
  for (let index = 0; index < 8; index += 1) {
    assert.equal(detector.observe(5000, BARGE_IN_GRACE_MS + 20 + index * 20), false);
  }
});

test("caller audio must be accepted before greet finishes or the bot never hears the student", () => {
  const gate = new PlaybackGate();
  const sessionReady = gate.begin();
  const heard: string[] = [];
  for (const frame of ["hi", "haan", "fees"]) {
    if (gate.isCurrent(sessionReady)) heard.push(frame);
  }
  assert.deepEqual(heard, ["hi", "haan", "fees"]);
});

test("silence waits after the agent finishes then check-in once", () => {
  const agentEnd = 1_000;
  const none = nextSilenceAction({
    speaking: false,
    pendingTranscript: false,
    lastCallerAt: 900,
    lastAgentEndAt: agentEnd,
    checkInDone: false,
    offerDone: false,
    now: agentEnd + 3_000,
  });
  assert.equal(none, "none");
  const checkin = nextSilenceAction({
    speaking: false,
    pendingTranscript: false,
    lastCallerAt: 900,
    lastAgentEndAt: agentEnd,
    checkInDone: false,
    offerDone: false,
    now: agentEnd + SILENCE_CHECK_MS + 10,
  });
  assert.equal(checkin, "checkin");
  const stillQuiet = nextSilenceAction({
    speaking: false,
    pendingTranscript: false,
    lastCallerAt: 900,
    lastAgentEndAt: agentEnd,
    checkInDone: true,
    offerDone: false,
    now: agentEnd + SILENCE_CHECK_MS + 10,
  });
  assert.equal(stillQuiet, "none");
});

test("silence does not prompt while the AI is speaking or the student is mid-utterance", () => {
  const now = 20_000;
  assert.equal(nextSilenceAction({
    speaking: true,
    pendingTranscript: false,
    lastCallerAt: 1,
    lastAgentEndAt: 1,
    checkInDone: false,
    offerDone: false,
    now,
  }), "none");
  assert.equal(nextSilenceAction({
    speaking: false,
    pendingTranscript: true,
    lastCallerAt: 1,
    lastAgentEndAt: 1,
    checkInDone: false,
    offerDone: false,
    now,
  }), "none");
});

test("chunk pacing matches realtime duration so stale audio can be cut", () => {
  assert.equal(chunkDurationMs(1600, 8000), 100);
  assert.equal(chunkDurationMs(3200, 16000), 100);
});
