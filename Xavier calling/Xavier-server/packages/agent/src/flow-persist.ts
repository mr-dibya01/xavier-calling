import { emptyFlow, type FlowState, type Slot } from "./conversation";

export const FLOW_SNAPSHOT_PREFIX = "__FLOW_STATE__:";

const SLOTS: Slot[] = [
  "availability",
  "name",
  "studyClass",
  "course",
  "interest",
  "twelfth",
  "stream",
  "city",
  "parentDiscussed",
  "parentAgree",
  "budget",
  "intake",
  "visit",
  "visitWhen",
  "intent",
  "laterCall",
  "close",
];

function isSlot(value: unknown): value is Slot {
  return typeof value === "string" && SLOTS.includes(value as Slot);
}

export function isFlowSnapshot(text: string | null | undefined) {
  return Boolean(text && text.startsWith(FLOW_SNAPSHOT_PREFIX));
}

export function serializeFlow(state: FlowState) {
  return FLOW_SNAPSHOT_PREFIX + JSON.stringify(state);
}

export function parseFlowSnapshot(raw: string | null | undefined): FlowState | null {
  if (!isFlowSnapshot(raw)) return null;
  try {
    const parsed = JSON.parse(String(raw).slice(FLOW_SNAPSHOT_PREFIX.length)) as Partial<FlowState>;
    return normalizeFlow(parsed);
  } catch {
    return null;
  }
}

export function normalizeFlow(raw: Partial<FlowState> | null | undefined): FlowState | null {
  if (!raw || typeof raw !== "object") return null;
  const state = emptyFlow();
  if (raw.availability === true || raw.availability === false || raw.availability === null) state.availability = raw.availability;
  if (typeof raw.name === "string" || raw.name === null) state.name = raw.name;
  if (typeof raw.pendingName === "string") state.pendingName = raw.pendingName;
  if (typeof raw.nameDeclined === "boolean") state.nameDeclined = raw.nameDeclined;
  if (typeof raw.courseInterest === "string" || raw.courseInterest === null) state.courseInterest = raw.courseInterest;
  if (typeof raw.courseSkipped === "boolean") state.courseSkipped = raw.courseSkipped;
  if (raw.interested === true || raw.interested === false || raw.interested === null) state.interested = raw.interested;
  if (raw.kitOffered === true || raw.kitOffered === false) state.kitOffered = raw.kitOffered;
  if (raw.kitAnswered === true || raw.kitAnswered === false) state.kitAnswered = raw.kitAnswered;
  if (raw.appearing === true || raw.appearing === false || raw.appearing === null) state.appearing = raw.appearing;
  if (typeof raw.stream === "string" || raw.stream === null) state.stream = raw.stream;
  if (typeof raw.percentage === "number" || raw.percentage === null) state.percentage = raw.percentage;
  if (typeof raw.city === "string" || raw.city === null) state.city = raw.city;
  if (raw.parentDiscussed === true || raw.parentDiscussed === false || raw.parentDiscussed === null) state.parentDiscussed = raw.parentDiscussed;
  if (raw.parentDecision === "yes" || raw.parentDecision === "no" || raw.parentDecision === null) state.parentDecision = raw.parentDecision;
  if (typeof raw.budgetComfort === "string" || raw.budgetComfort === null) state.budgetComfort = raw.budgetComfort;
  if (typeof raw.intakeYear === "string" || raw.intakeYear === null) state.intakeYear = raw.intakeYear;
  if (raw.visitRequested === true || raw.visitRequested === false || raw.visitRequested === null) state.visitRequested = raw.visitRequested;
  if (typeof raw.visitWhen === "string" || raw.visitWhen === null) state.visitWhen = raw.visitWhen;
  if (raw.studyLevel === "9" || raw.studyLevel === "10" || raw.studyLevel === "11" || raw.studyLevel === null) state.studyLevel = raw.studyLevel;
  if (raw.laterCall === true || raw.laterCall === false || raw.laterCall === null) state.laterCall = raw.laterCall;
  if (isSlot(raw.current)) state.current = raw.current;
  if (Array.isArray(raw.skipped)) state.skipped = raw.skipped.filter(isSlot);
  if (typeof raw.awaitingSilenceChoice === "boolean") state.awaitingSilenceChoice = raw.awaitingSilenceChoice;
  if (typeof raw.awaitingHearMe === "boolean") state.awaitingHearMe = raw.awaitingHearMe;
  if (typeof raw.silenceRetries === "number" && Number.isFinite(raw.silenceRetries)) state.silenceRetries = raw.silenceRetries;
  if (typeof raw.topicTurns === "number" && Number.isFinite(raw.topicTurns)) state.topicTurns = raw.topicTurns;
  if (typeof raw.lastTopic === "string" || raw.lastTopic === null) state.lastTopic = raw.lastTopic ?? null;
  if (typeof raw.abuseStrikes === "number" && Number.isFinite(raw.abuseStrikes)) state.abuseStrikes = raw.abuseStrikes;
  if (typeof raw.offTopicTurns === "number" && Number.isFinite(raw.offTopicTurns)) state.offTopicTurns = raw.offTopicTurns;
  return state;
}

export function visibleTranscriptTurns<T extends { text: string }>(turns: T[]) {
  return turns.filter((turn) => !isFlowSnapshot(turn.text));
}

