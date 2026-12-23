import { courseFeeQuestion } from "./fees";
import { extractCity, toEnglishName } from "./english-name";
import { isHotelTopic, needsPlainExplain } from "./hotel-knowledge";
import { line, say, spokenCourses, OFFERED_COURSES, type Lang } from "./languages";

export const PLACEHOLDER_NAMES = ["Inbound caller", "New student", "Lab caller", "WhatsApp student", "Unknown", "Student", "Name pending"];

export type Slot =
  | "availability"
  | "intent"
  | "name"
  | "studyClass"
  | "course"
  | "interest"
  | "twelfth"
  | "stream"
  | "city"
  | "parentDiscussed"
  | "parentAgree"
  | "budget"
  | "intake"
  | "visit"
  | "visitWhen"
  | "laterCall"
  | "close";

export type StudyLevel = "9" | "10" | "11" | "12-appearing" | "12-pass";

export type FlowState = {
  availability: boolean | null;
  name: string | null;
  pendingName?: string;
  nameDeclined: boolean;
  courseInterest: string | null;
  courseSkipped: boolean;
  interested: boolean | null;
  appearing: boolean | null;
  stream: string | null;
  percentage: number | null;
  city: string | null;
  parentDiscussed: boolean | null;
  parentDecision: "yes" | "no" | null;
  budgetComfort: string | null;
  intakeYear: string | null;
  visitRequested: boolean | null;
  visitWhen: string | null;
  studyLevel: StudyLevel | null;
  laterCall: boolean | null;
  current: Slot;
  skipped: Slot[];
  awaitingSilenceChoice: boolean;
  awaitingHearMe: boolean;
  silenceRetries: number;
  topicTurns: number;
  lastTopic: string | null;
  abuseStrikes: number;
  offTopicTurns?: number;
  kitOffered?: boolean;
  kitAnswered?: boolean;
};

export type ApplyResult = {
  state: FlowState;
  slots: Record<string, unknown>;
  unclear: boolean;
  endCall: boolean;
  later: boolean;
  notInterested: boolean;
  interrupted: boolean;
  knowledge: boolean;
  heard: boolean;
  holdScript: boolean;
  feeHandoff: boolean;
};

const ORDER: Slot[] = [
  "availability",
  "name",
  "course",
  "interest",
  "twelfth",
  "city",
  "parentDiscussed",
  "parentAgree",
  "budget",
  "intake",
  "visit",
  "visitWhen",
  "laterCall",
  "close",
];

const AFTER_INTEREST: Slot[] = [
  "twelfth",
  "city",
  "parentDiscussed",
  "parentAgree",
  "budget",
  "intake",
  "visit",
  "visitWhen",
];

const EARLY_SKIP: Slot[] = [
  "intent",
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
];

function isEarlyClass(level: StudyLevel | null | undefined): level is "9" | "10" | "11" {
  return level === "9" || level === "10" || level === "11";
}

export function emptyFlow(): FlowState {
  return {
    availability: null,
    name: null,
    nameDeclined: false,
    courseInterest: null,
    courseSkipped: false,
    interested: null,
    appearing: null,
    stream: null,
    percentage: null,
    city: null,
    parentDiscussed: null,
    parentDecision: null,
    budgetComfort: null,
    intakeYear: null,
    visitRequested: null,
    visitWhen: null,
    studyLevel: null,
    laterCall: null,
    current: "availability",
    skipped: [],
    awaitingSilenceChoice: false,
    awaitingHearMe: false,
    silenceRetries: 0,
    topicTurns: 0,
    lastTopic: null,
    abuseStrikes: 0,
    offTopicTurns: 0,
    kitOffered: false,
    kitAnswered: false,
  };
}

export function flowFromLead(lead: {
  name?: string | null;
  city?: string | null;
  stream?: string | null;
  percentage?: number | null;
  appearing?: boolean | null;
  courseInterest?: string | null;
  studyLevel?: string | null;
  interested?: boolean | null;
  intakeYear?: string | null;
  parentDecision?: string | null;
  budgetComfort?: string | null;
} | null): FlowState {
  const state = emptyFlow();
  if (!lead) return state;
  const realName = lead.name && !lead.name.trim().startsWith("~") && !PLACEHOLDER_NAMES.some(n => n.toLowerCase() === lead.name?.trim().toLowerCase()) ? toEnglishName(lead.name) : null;
  state.name = realName;
  state.courseInterest = lead.courseInterest || null;
  if (lead.studyLevel === "9" || lead.studyLevel === "10" || lead.studyLevel === "11" || lead.studyLevel === "12-appearing" || lead.studyLevel === "12-pass") {
    state.studyLevel = lead.studyLevel;
  }
  if (lead.interested === true || lead.interested === false) state.interested = lead.interested;
  state.stream = lead.stream || null;
  state.percentage = lead.percentage ?? null;
  state.appearing = lead.appearing ?? null;
  state.city = lead.city || null;
  if (lead.parentDecision === "yes" || lead.parentDecision === "no") {
    state.parentDecision = lead.parentDecision;
  }
  state.budgetComfort = lead.budgetComfort || null;
  state.intakeYear = lead.intakeYear || null;
  state.current = "availability";
  return state;
}

export function slotFilled(state: FlowState, slot: Slot): boolean {
  if (state.skipped.includes(slot)) return true;
  switch (slot) {
    case "availability":
      return state.availability === true;
    case "intent":
      return true;
    case "name":
      return Boolean(state.name) || state.nameDeclined;
    case "studyClass":
      return Boolean(state.studyLevel) || state.appearing === true || state.appearing === false;
    case "course":
      return Boolean(state.courseInterest);
    case "interest":
      return state.interested === true || state.interested === false;
    case "twelfth":
      return state.appearing === true || state.appearing === false || Boolean(state.studyLevel);
    case "stream":
      return Boolean(state.stream);
    case "city":
      return Boolean(state.city);
    case "parentDiscussed":
      return state.parentDiscussed !== null;
    case "parentAgree":
      return state.parentDecision !== null || state.parentDiscussed === false;
    case "budget":
      return Boolean(state.budgetComfort);
    case "intake":
      return Boolean(state.intakeYear);
    case "visit":
      return state.visitRequested !== null;
    case "visitWhen":
      return state.visitRequested !== true || Boolean(state.visitWhen);
    case "laterCall":
      return !isEarlyClass(state.studyLevel) || state.laterCall !== null;
    case "close":
      return true;
  }
}

export function nextSlot(state: FlowState): Slot {
  for (const slot of ORDER) {
    if (slot === "close") return "close";
    if (slot === "parentAgree" && state.parentDiscussed !== true) continue;
    if (slot === "visitWhen" && state.visitRequested !== true) continue;
    if (state.interested === false && AFTER_INTEREST.includes(slot)) continue;
    if (!slotFilled(state, slot)) return slot;
  }
  return "close";
}

export function questionFor(slot: Slot, language: Lang, night = false, state?: Pick<FlowState, "visitRequested" | "visitWhen" | "silenceRetries">): string {
  if (slot === "availability") return say.ask.availability[language];
  if (slot === "intent") return say.ask.intent[language];
  if (slot === "laterCall") return say.ask.laterCall[language];
  if (slot === "name") return line(language, "name");
  if (slot === "studyClass") return line(language, "studyClass");
  if (slot === "course") return line(language, "course");
  if (slot === "interest") return line(language, "interest");
  if (slot === "twelfth") return line(language, "percentage");
  if (slot === "stream") return line(language, "stream");
  if (slot === "city") return line(language, "city");
  if (slot === "parentDiscussed") return say.ask.parentDiscussed[language];
  if (slot === "parentAgree") {
    return state && state.silenceRetries >= 1 ? say.ask.parentAgreeRetry[language] : say.ask.parentAgree[language];
  }
  if (slot === "budget") return night ? line(language, "nightFees") : line(language, "budget");
  if (slot === "intake") return line(language, "intake");
  if (slot === "visit") return line(language, "visit");
  if (slot === "visitWhen") return line(language, "visitWhen");
  return closeLine(state, language);
}

export function closeLine(state: Pick<FlowState, "visitRequested" | "visitWhen"> | undefined, language: Lang) {
  const action = !state
    ? say.ask.nextAction[language]
    : state.visitRequested && state.visitWhen
      ? say.ask.nextActionVisit[language]
      : state.visitRequested
        ? say.ask.nextAction[language]
        : say.ask.nextActionNoVisit[language];
  return `${action} ${say.goodbye[language]}`;
}

export function nextSpokenReply(input: {
  language: Lang;
  night?: boolean;
  applied: ApplyResult;
  knowledgeAnswer?: string;
}): { say: string; ended: boolean } {
  const spoken = input.language;
  const current = input.applied.state.current;
  if (input.applied.feeHandoff) return { say: say.feeHandoff[spoken], ended: true };
  const line = questionFor(current, spoken, Boolean(input.night), input.applied.state);
  if (input.applied.knowledge) {
    const answer = input.knowledgeAnswer || say.unknown[spoken];
    if (current === "close") return { say: `${answer} ${say.goodbye[spoken]}`.trim(), ended: true };
    if (input.applied.holdScript) return { say: answer, ended: false };
    return { say: `${answer} ${line}`.trim(), ended: false };
  }
  if (input.applied.unclear) {
    return { say: line, ended: false };
  }
  if (input.applied.heard) {
    return { say: line, ended: false };
  }
  if (input.applied.endCall || current === "close") {
    return { say: current === "close" ? line : say.goodbye[spoken], ended: true };
  }
  if (current === "course" && (input.applied.state.silenceRetries || 0) === 0) {
    return { say: `${spokenCourses(spoken, OFFERED_COURSES)} ${line}`.trim(), ended: false };
  }
  const ack = spoken === "or" ? "ଠିକ୍ ଅଛି।" : spoken === "hi" ? "ठीक है।" : "Okay.";
  return { say: `${ack} ${line}`.trim(), ended: false };
}

export function conversationMessages(history: Array<{ role: string; content: string }>, userText: string) {
  const last = history[history.length - 1];
  if (last?.role === "user" && last.content === userText) return history;
  return [...history, { role: "user" as const, content: userText }];
}

export function isYes(text: string) {
  return /ହଁ|ହୁଁ|ଆଜ୍ଞା|ୟେସ୍|हां|हाँ|हूं|\bhaan+\b|\bhan\b|\bhun\b|\byes\b|\byeah\b|ठीक है|ଠିକ୍ ଅଛି/i.test(text) && !isNo(text);
}

export function isNo(text: string) {
  if (/ହଁ|हां|हाँ|\byes\b|\bhaan/i.test(text)) return false;
  const spoken = text.trim();
  if (spoken.includes("ନାଇଁ") || spoken.includes("ନାହିଁ")) return true;
  if (/(^|[^\p{L}\p{M}])ନା([^\p{L}\p{M}]|$)/u.test(spoken)) return true;
  return /\b(no|nope|nahi+|nahin)\b|नहीं|ନା ନା|not now|busy/i.test(spoken);
}

export function isConfused(text: string) {
  return /କଣ ହେଲା|କଣ କହୁଛ|କଣ ବୋଲୁଛ|what did you say|come again|pardon|\bkya\b.*\bkaha\b|क्या कहा|क्या बोल/i.test(text)
    || /^(what\??|pardon\??|sorry\??|କଣ\??|क्या\??)\s*$/i.test(text.trim());
}

export function explainsPreviousAnswer(text: string, lastTopic: string | null | undefined) {
  return needsPlainExplain(text) && (lastTopic === "general" || lastTopic === "follow-up");
}

export function isFollowUp(text: string) {
  const spoken = text.trim();
  if (!spoken || isCasualChat(spoken) || isYes(spoken) || isNo(spoken) || isGreetingOnly(spoken)) return false;
  return /^(why|why not|kyun|kaise kaam|how so|how does (that|it|this)|what if|what do you mean|tell me more|more|example|simpler|simply|aur batao|aur samjhao)\b/i.test(spoken)
    || /\b(explain (it|that|this|more)|more simply|in simple|give (me )?an example|i still don'?t|still don'?t understand|still not clear|hindi mein|in hindi|odia mein|in odia|in english|someone told me|that is wrong|you are wrong|galat)\b/i.test(spoken)
    || /^(क्यों|कैसे|और बताओ|उदाहरण|सरल|हिंदी में)/.test(spoken);
}

export function isOpenTalk(text: string) {
  const spoken = text.trim();
  if (!spoken || isYes(spoken) || isNo(spoken) || isGreetingOnly(spoken)) return false;
  if (isFollowUp(spoken)) return true;
  return /^(what|who|why|how|when|where|which|can|could|should|tell me|explain|define|meaning of|translate|is|are|do|does)\b/i.test(spoken);
}

export function shouldHoldEnquiry(text: string, topicTurns: number, slot: Slot) {
  if (isFeeTalk(text)) return true;
  if (topicTurns >= 2 || isFollowUp(text)) return true;
  if (needsPlainExplain(text) && !isOpenTalk(text) && !isHotelTopic(text)) return false;
  if (asksWhichProgram(text) || asksCourseList(text) || isCasualChat(text)) return false;
  if (isHotelTopic(text) || isOpenTalk(text) || asksIdentity(text) || asksWhereFrom(text)) return true;
  if (aboutCurrentSlot(text, slot)) return false;
  return false;
}

export function isVulgar(text: string) {
  return /\b(fuck|fucking|shit|bitch|bastard|porn|nude|horny|sexy|randi|chutiya|madarchod|behenchod|bhosd|gaand|gand|lund|lauda|chut|chod)\b|\u091A\u0941\u0924\u093F\u092F\u093E|\u092E\u093E\u0926\u0930\u091A\u094B\u0926|\u0930\u0902\u0921\u0940|\u092D\u094B\u0938\u0921\u093C/i.test(text);
}

function aboutCurrentSlot(text: string, slot: Slot) {
  if (slot === "stream" || slot === "twelfth") return /\b(pcm|pcb|pcmb|stream|science|commerce|arts|12th|class 12|appearing)\b/i.test(text);
  if (slot === "studyClass") return /\b(class|standard|9th|10th|11th|12th|appearing|passed)\b/i.test(text);
  if (slot === "course") return /\b(course|diploma|bachelor|bhm|kitchen|front office|housekeep)\b/i.test(text);
  if (slot === "interest") return /\b(interest|interested|yes|no|haan|nahi)\b/i.test(text);
  if (slot === "budget") return /\b(fee|fees|budget)\b/i.test(text);
  if (slot === "city") return /\b(city|town|shehar|shahar)\b/i.test(text);
  if (slot === "name") return /\b(my name|naam|नाम)\b/i.test(text);
  return false;
}

export function looksLikeQuestion(text: string) {
  if (isOpenTalk(text) || needsPlainExplain(text) || isHotelTopic(text)) return true;
  if (asksIdentity(text) || asksWhereFrom(text) || isCasualChat(text)) return true;
  if (asksWhichProgram(text) || asksCourseList(text)) return true;
  if (isConfused(text)) return false;
  if (/explain|details|batao|bataiye|samjhao|samajh|\bkya\b|\bkaise\b|\bkyun\b|\bkyu\b|\bchahiye\b|\bmujhe\b/i.test(text) || text.includes("\u0B2C\u0B41\u0B1D\u0B3E") || text.includes("\u0B2C\u0B3F\u0B37\u0B5F")) return true;
  if (isYes(text) || isNo(text)) return false;
  return /\?|fees?|hostel|scholarship|eligib|document|deadline|tuition|kitna|kitne|\u0915\u093F\u0924\u0928\u093E|\u0B15\u0B47\u0B24\u0B47|\u092B\u0940\u0938|\u0B2B\u0B3F|\bwhat\b|\bwhen\b|\bwhere\b|\bhow\b|\u0915\u094D\u092F\u093E \u0939\u0948|\u0B15\u0B23 \u0B05\u0B1F\u0B47/i.test(text);
}

export function asksWhichProgram(text: string) {
  return /kaun sa (program|programme|course)|konsa (program|programme|course)|which (program|programme|course)|कौन सा (प्रोग्राम|कोर्स)|କେଉଁ ପ୍ରୋଗ୍ରାମ/i.test(text);
}

export function asksCourseList(text: string) {
  return /kaun kaun|kons[ie] kons[ie]|which courses|what courses|कौन कौन|କେଉଁ କେଉଁ କୋର୍ସ/i.test(text);
}

export function asksIdentity(text: string) {
  return /who are you|who is this|who('?s| is) (this|speaking|calling)|your name|tumhara naam|aapka naam|aap kaun|kaun bol|kon bol|\u0906\u092a \u0915\u094c\u0928|\u0915\u094c\u0928 \u092c\u094b\u0932|\u0924\u0941\u092e\u094d\u0939\u093e\u0930\u093e \u0928\u093e\u092e|\u0B24\u0B2E \u0B28\u0B3E\u0B01|\u0B24\u0B41\u0B2E \u0B28\u0B3E\u0B2E|\u0B06\u0B2A\u0B23 \u0B15\u0B3F\u0B0F/i.test(text);
}

export function asksWhereFrom(text: string) {
  return /where are you( calling)? from|where you calling from|kahan se (baat|bol|call)|kaha se (baat|bol|call)|aap kahan|aap kaha se|kidhar se|कहाँ से|कहां से बोल|କେଉଁଠୁ କଥା|କେଉଁ ଜାଗା/i.test(text);
}

export function isCasualChat(text: string) {
  return /how are you|how r you|kaise ho|kaisi ho|kesi ho|kaise hai|kaise hain|kya haal|कैसे हो|कैसी हो|क्या हाल|କେମିତି ଅଛ|what are you doing|kya kar rahe|kya kar rahi/i.test(text);
}

export function isFoodChat(text: string) {
  return /khana khay|khana kha|kha liya|kha liye|kha li|have you eaten|did you eat|\blunch\b|\bdinner\b|\bbreakfast\b|bhojan|खाना खा/i.test(text);
}

export function wantsCounsellor(text: string) {
  const asksPerson = /counsellor|counselor|transfer|human|connect me|काउंसलर/i.test(text);
  const asksExplain = /explain|details|batao/i.test(text) || text.includes("ବୁଝା") || text.includes("ବିଷୟ");
  if (asksExplain && !asksPerson) return false;
  return asksPerson || /बात कराओ/.test(text) || text.includes("କାଉନ୍ସେଲର");
}

export function isNameDeclined(text: string) {
  return /not (say|share|give)|skip( my)? name|don't want to say|won't say|नाम नहीं|ନାମ ଦେବି ନାହିଁ|नाम नहीं बता/i.test(text)
    || (/name/i.test(text) && isNo(text));
}

export function isNotInterested(text: string) {
  return /not interested|no thank|stop calling|nahi chahiye|\u0928\u0939\u0940\u0902 \u091A\u093E\u0939\u093F\u090F|\u0906\u0917\u094D\u0930\u0939 \u0928\u0939\u0940\u0902|\u0B26\u0B30\u0B15\u0B3E\u0B30 \u0B28\u0B3E\u0B39\u0B3F\u0B01|interest\s*(nahi+|\u0928\u0939\u0940\u0902)|\u0B06\u0B17\u0B4D\u0B30\u0B39 \u0B28\u0B3E\u0B39\u0B3F\u0B01|rehne do|\u0930\u0939\u0928\u0947 \u0926\u094B|\u091B\u094B\u0921\u093C \u0926\u094B|chhod do|\u0B30\u0B16\u0B3F\u0B26\u0B3F\u0B05|\u0B30\u0B16\u0B3F \u0B26\u0B3F\u0B05|call band|band karo|stop (the )?call|course\s+(nahi+|nehi)\s+(lena|leni|chahiye|karna|padhna)|admission\s+(nahi+|nehi)|\u0915\u094B\u0930\u094D\u0938 \u0928\u0939\u0940\u0902|\u0B15\u0B4B\u0B30\u0B4D\u0B38 \u0B28\u0B47\u0B2C\u0B3F \u0B28\u0B3E\u0B39\u0B3F\u0B01/i.test(text);
}

export function isFeeTalk(text: string) {
  if (courseFeeQuestion(text)) return true;
  return /\bfees?\b|tuition|paisa|paise|\brupees?\b|₹|\binr\b|payment|\u092B\u093C\u0940\u0938|\u092B\u0940\u0938|\u092A\u0948\u0938\u093E|\u0930\u0941\u092A\u092F\u0947|\u0B2B\u0B3F|\u0B2A\u0B07\u0B38\u0B3E|kitna (paisa|kharcha)|kharcha|\u0916\u0930\u094D\u091A|\u0B16\u0B30\u094D\u0B1A/i.test(text);
}

export function isGreetingOnly(text: string) {
  return /^(hello|hi|hey|hallo|hii+|namaste|namaskar|\u0928\u092e\u0938\u094d\u0924\u0947|\u0928\u092e\u0938\u094d\u0915\u093e\u0930|\u0B28\u0B2E\u0B38\u0B4D\u0B15\u0B3E\u0B30|\u0B28\u0B2E\u0B38\u0B4D\u0B24\u0B47|\u0B39\u0B4D\u0B5F\u0B3E\u0B32\u0B4B|\u0939\u0947\u0932\u094b|\u0939\u0948\u0932\u094b)\s*[.!]?\s*$/i.test(text.trim());
}

export function isFarewell(text: string) {
  const spoken = text.trim();
  if (!spoken || isGreetingOnly(spoken)) return false;
  return /thank\s*you|thanks|thankyou|goodbye|good bye|\bbye\b|see you|alvida|that's all|thats all|bas itna|dhanyabd|dhanya(vad|baad|wad|bad)|dhanyavad|\u0927\u0928\u094D\u092F\u0935\u093E\u0926|\u0936\u0941\u0915\u094D\u0930\u093F\u092F\u093E|\u0B27\u0B28\u0B4D\u0B5F\u0B2C\u0B3E\u0B26|\u0927\u0928\u094D\u092F/i.test(spoken)
    || (/\b(namaskar|namaste|\u0928\u092E\u0938\u094D\u0915\u093E\u0930|\u0928\u092E\u0938\u094D\u0924\u0947|\u0B28\u0B2E\u0B38\u0B4D\u0B15\u0B3E\u0B30)\b/i.test(spoken)
      && /thank|dhanya|\u0927\u0928\u094D\u092F|\u0B27\u0B28\u0B4D\u0B5F|bye|goodbye|bas\b/i.test(spoken));
}

export function earlyStudyLevel(text: string): "9" | "10" | "11" | null {
  const spoken = text.trim();
  if (!spoken) return null;
  if (/(?<!\d)12\s*(?:th)?\b|\bclass\s*12\b|\btwelfth\b|barahvi|\u092C\u093E\u0930\u0939\u0935\u0940\u0902|\u0B26\u0B4D\u0B71\u0B3E\u0B26\u0B36/i.test(spoken)) return null;
  if (/\b(?:dasvi|dasvin|daswin|10th|tenth)\b|\u0926\u0938\u0935\u0940\u0902|\u0926\u0938\u0935\u0940|\u0B26\u0B36\u0B2E/i.test(spoken)) return "10";
  if (/\b(?:nauvi|nauvin|9th|ninth)\b|\u0928\u094C\u0935\u0940\u0902|\u0928\u094C\u0935\u0940|\u0B28\u0B2C\u0B2E/i.test(spoken)) return "9";
  if (/\b(?:gyarahvi|gyarahvin|11th|eleventh)\b|\u0917\u094D\u092F\u093E\u0930\u0939\u0935\u0940\u0902|\u0917\u094D\u092F\u093E\u0930\u0939\u0935\u0940|\u0B0F\u0B15\u0B3E\u0B26\u0B36/i.test(spoken)) return "11";
  const labeled = spoken.match(/\b(?:class|standard|std|grade)\s*(9|10|11)\b|(?<!\d)(9|10|11)\s*(?:th\s+)?(?:class|standard|std|grade)\b/i);
  const level = labeled?.[1] || labeled?.[2];
  if (level === "9" || level === "10" || level === "11") return level;
  return null;
}

export function parseStudyClass(text: string): { studyLevel: StudyLevel; appearing: boolean | null } | null {
  const spoken = text.trim();
  if (!spoken) return null;
  const early = earlyStudyLevel(spoken);
  if (early) return { studyLevel: early, appearing: null };
  const twelfth = /(?<!\d)12\s*(?:th)?\b|\bclass\s*12\b|\btwelfth\b|barahvi|\u092C\u093E\u0930\u0939\u0935\u0940\u0902|\u0B26\u0B4D\u0B71\u0B3E\u0B26\u0B36/i.test(spoken);
  const passed = /passed|pass out|pass kar|ପାସ|हो गया|sesh|ସେଷ/i.test(spoken);
  const appearing = /appearing|still (giving|in)|ପରୀକ୍ଷା ଦେ|ଏବେ appearing|अभी दे/i.test(spoken);
  if (passed && (twelfth || !appearing)) return { studyLevel: "12-pass", appearing: false };
  if (appearing) return { studyLevel: "12-appearing", appearing: true };
  if (twelfth) return { studyLevel: "12-appearing", appearing: true };
  return null;
}

export function wantsLater(text: string) {
  return /call later|call me later|baad mein|बाद में|ପରେ କଲ୍|tomorrow|कल कॉल|not a good time|busy now/i.test(text);
}

export function shouldDiscloseRecording(direction: string | null | undefined) {
  return direction === "OUTBOUND";
}

export function forSpeech(text: string) {
  let out = text;
  out = out.replace(/\+91[\s-]*\d{10}/g, "the college number");
  out = out.replace(/\b0\d{10}\b/g, "the college number");
  out = out.replace(/(?<!\d)(\d[\s-]*){10,13}(?!\d)/g, "the college number");
  out = out.replace(/2026\s*[-–]\s*27/g, "2026 to 27");
  out = out.replace(/#/g, " hash ");
  out = out.replace(/\+/g, " ");
  out = out.replace(/(\d)\s*[-/]\s*(\d)/g, "$1 to $2");
  out = out.replace(/\bXavier\b/gi, /[\u0900-\u097F]/.test(out) ? "जेवियर" : "Javier");
  if (/[\u0B00-\u0B7F]/.test(out)) {
    out = out.replace(/\badmissions\b/gi, "ଆଡମିଶନ");
    out = out.replace(/\bcounsellor\b/gi, "କାଉନସେଲର");
    out = out.replace(/\bcampus visit\b/gi, "କ୍ୟାମ୍ପସ ଭିଜିଟ");
    out = out.replace(/\bfees?\b/gi, "ଫି");
    out = out.replace(/\bappearing\b/gi, "ପରୀକ୍ଷା ଦେଉଛନ୍ତି");
    out = out.replace(/\bpass(?:ed)?\b/gi, "ପାସ");
    out = out.replace(/\bnight line\b/gi, "ରାତି ଲାଇନ୍");
    out = out.replace(/\bpayment link\b/gi, "ପେମେଣ୍ଟ ଲିଙ୍କ");
    out = out.replace(/\binterested\b/gi, "ଆଗ୍ରହୀ");
    out = out.replace(/\beligible\b/gi, "ଯୋଗ୍ୟ");
    out = out.replace(/\bscholarship\b/gi, "ଛାତ୍ରବୃତ୍ତି");
    out = out.replace(/\bsalary\b/gi, "ଦରମା");
    out = out.replace(/\bplacement\b/gi, "ପ୍ଲେସମେଣ୍ଟ");
  }
  return out.replace(/\s+/g, " ").trim();
}

export function silencePrompt(retries: number, language: Lang, currentLine: string): { say: string; end: boolean; awaitingChoice: boolean } {
  if (retries <= 1) {
    const retry = currentLine.trim() || say.silence.checkIn[language];
    return { say: retry, end: false, awaitingChoice: false };
  }
  if (retries === 2) {
    return { say: say.silence.offer[language], end: false, awaitingChoice: true };
  }
  return { say: `${say.goodbye[language]} ${currentLine}`.trim(), end: true, awaitingChoice: false };
}

export function askedFilledSlot(reply: string, state: FlowState): boolean {
  if (state.availability && reply.includes(say.ask.availability.en)) return true;
  if ((state.name || state.nameDeclined) && Object.values(say.ask.name).some((line) => reply.includes(line))) return true;
  if (state.parentDecision && Object.values(say.ask.parentAgree).some((line) => reply.includes(line))) return true;
  if (state.parentDiscussed !== null && Object.values(say.ask.parentDiscussed).some((line) => reply.includes(line))) return true;
  if (state.parentDecision && Object.values(say.ask.parent).some((line) => reply.includes(line))) return true;
  return false;
}

function extractName(text: string) {
  const match = text.match(
    /(?:my name is|i am|i'm|this is|mera naam|mera nam|mera name|naam hai|\u0928\u093e\u092e \u0939\u0948|\u092e\u0947\u0930\u093e \u0928\u093e\u092e|\u0B2E\u0B4B \u0B28\u0B3E\u0B01|\u0B2E\u0B4B \u0B28\u0B3E\u0B2E|\u0B2E\u0B41\u0B01 \u0B28\u0B3E\u0B01|\u0B2E\u0B41\u0B01 \u0B28\u0B3E\u0B2E|\u0B28\u0B3E\u0B01|\u0B28\u0B3E\u0B2E|\u0928\u093e\u092e|naam)\s+([\p{L}\p{M}]+(?:\s+[\p{L}\p{M}]+){0,3})/iu,
  );
  if (!match?.[1]) return null;
  return match[1]
    .replace(/\b(and|aur|or|ki|from|what|your|tum|tam|aap|naam|\u0928\u093e\u092e|\u0B28\u0B3E\u0B01|\u0B28\u0B3E\u0B2E)\b.*/iu, "")
    .replace(/\s+(?:hai|hoon|hu|है|हूँ|ଅଟେ)$/iu, "")
    .replace(/[,.\u0964?].*$/u, "")
    .trim() || null;
}

function cleanName(text: string) {
  return text.trim().replace(/^[.।,!?]+|[.।,!?]+$/gu, "").trim();
}

function looksLikeName(text: string) {
  const trimmed = cleanName(text);
  if (!trimmed || isConfused(trimmed) || isNameDeclined(trimmed)) return false;
  if (isYes(trimmed) || isNo(trimmed)) return false;
  const words = trimmed.split(/\s+/).filter(Boolean);
  if (words.length < 1 || words.length > 4) return false;
  if (trimmed.length < 2 || trimmed.length > 60) return false;
  if (!words.every((word) => /^[\p{L}\p{M}'’.+-]+$/u.test(word))) return false;
  if (/asdf|qwer|zxcv|qazwsx|hjkl|poiuy/i.test(trimmed)) return false;
  if (/[bcdfghjklmnpqrstvwxyz]{4,}/i.test(trimmed)) return false;
  if (/^[a-zA-Z'’.+\s-]+$/.test(trimmed) && !/[aeiouAEIOU]/.test(trimmed)) return false;
  return !/fee|course|hostel|call|interested|percent|btech|hello|english|hindi|odia|from|this|that|calling|about|who|what|where|how|\bare\b|\byou\b|your|kya|kaun|naam|\bhaan+\b|\bhan\b|\bhun\b|\byes\b|\byeah\b|\bokay\b|\bok\b/i.test(trimmed);
}

function extractVisitWhen(text: string) {
  const spoken = text.trim();
  if (!spoken || isConfused(spoken)) return null;
  if (/later|any (day|time)|you decide|aap (socho|decide|bata)|counsellor|ଆପଣ କୁହନ୍ତୁ|आप बताइए/iu.test(spoken)) {
    return "counsellor will confirm";
  }
  if (/\b(mon|tues|wednes|thurs|fri|satur|sun)day\b|\b(kal|aaj|morning|evening|afternoon|am|pm)\b|\d{1,2}|तारीख|सुबह|शाम|ସକାଳ|ସନ୍ଧ୍ୟା/i.test(spoken)) {
    return spoken.slice(0, 80);
  }
  if (isYes(spoken) || isNo(spoken)) return null;
  if (spoken.length >= 4) return spoken.slice(0, 80);
  return null;
}

function numberedCourse(text: string, courseNames: string[]) {
  if (!courseNames.length) return null;
  if (/\b(1st|first|pehla|pehli|number\s*(1|one)|1\s*(number|no\.?)|one number)\b|\u092a\u0939\u0932\u093e|\u0B2A\u0B4D\u0B30\u0B25\u0B2E/i.test(text)) {
    return courseNames[0];
  }
  if (/\b(2nd|second|dui|dusra|number\s*(2|two)|2\s*(number|no\.?)|two number)\b|\u0926\u0942\u0938\u0930\u093e|\u0B26\u0B41\u0B07/i.test(text)) {
    return courseNames[1] || courseNames[0];
  }
  if (/\b(3rd|third|teesra|teesri|number\s*(3|three)|3\s*(number|no\.?))\b/i.test(text)) {
    return courseNames[2] || null;
  }
  if (/\b(4th|fourth|chautha|chauthi|number\s*(4|four)|4\s*(number|no\.?))\b/i.test(text)) {
    return courseNames[3] || null;
  }
  return null;
}

function mentionsCourseChoice(text: string, courseNames: string[]) {
  if (!extractCourse(text, courseNames)) return false;
  if (needsPlainExplain(text)) return false;
  if (QUESTION_WORD.test(text)) {
    return /\b(want|interested|join|chahiye|lena|choose|prefer|pehla|dusra|first|second|1st|2nd)\b/i.test(text);
  }
  return true;
}

const QUESTION_WORD = /\b(what|why|how|when|where|which|kya|kaise|kitna|kitne|explain|difference|matlab|samajh|batao)\b|\u0915\u094D\u092F\u093E|\u0915\u0948\u0938\u0947|\u0915\u093F\u0924\u0928|\u0B15\u0B23|\u0B15\u0B47\u0B24\u0B47/i;

function extractCourse(text: string, courseNames: string[]) {
  const named = courseNames.find((item) => text.toLowerCase().includes(item.toLowerCase()));
  if (named) return named;
  if (/p\.?\s*g\.?|post[\s-]*graduate/i.test(text)) {
    return courseNames.find((item) => /pg\s+(?:diploma|in\s+hotel)|post[\s-]*graduate/i.test(item)) || null;
  }
  if (/\bm\.?\s*h\.?\s*m\b|\bmasters?\b/i.test(text)) {
    return courseNames.find((item) => /master/i.test(item)) || null;
  }
  if (/diploma|\u0B21\u0B3F\u0B2A\u0B4D\u0B32\u0B4B\u0B2E\u0B3E|\u0921\u093F\u092A\u094D\u0932\u094B\u092E\u093E/i.test(text)) {
    return courseNames.find((item) => /diploma/i.test(item)) || null;
  }
  if (/\bbhm\b|hotel management|kitchen|operations|chef|cook|front office|housekeep|\u0939\u094B\u091F\u0932|\u0B39\u0B4B\u0B1F\u0B47\u0B32/i.test(text)) {
    return courseNames.find((item) => /bachelor of hotel management/i.test(item)) || courseNames.find((item) => /hotel/i.test(item)) || "Bachelor of Hotel Management";
  }
  return numberedCourse(text, courseNames);
}

function extractSpokenName(text: string) {
  const fromPhrase = extractName(text);
  if (fromPhrase) {
    const cleaned = cleanName(fromPhrase);
    if (cleaned && looksLikeName(cleaned)) return toEnglishName(cleaned);
  }
  if (asksIdentity(text) || asksWhereFrom(text) || isCasualChat(text) || looksLikeQuestion(text)) return "";
  if (looksLikeName(text)) return toEnglishName(cleanName(text));
  return "";
}

function collectVolunteered(text: string, courseNames: string[]) {
  const patch: Partial<FlowState> = {};
  const slots: Record<string, unknown> = {};
  const name = extractName(text)?.trim();
  if (name && looksLikeName(name)) {
    const stored = toEnglishName(cleanName(name));
    patch.name = stored;
    slots.name = stored;
  }
  const course = extractCourse(text, courseNames);
  if (course) {
    patch.courseInterest = course;
    slots.courseInterest = course;
  }
  const city = extractCity(text);
  if (city) {
    patch.city = city;
    slots.city = city;
  }
  const asking = isOpenTalk(text) || needsPlainExplain(text);
  const stream = text.match(/\b(PCM|PCB|PCMB|commerce|arts|science)\b/i)?.[1];
  if (stream && (!asking || /\b(my stream|stream is|i (took|studied))\b/i.test(text))) {
    patch.stream = stream.toUpperCase() === stream ? stream.toUpperCase() : stream;
    slots.stream = patch.stream;
  }
  const percentage = text.match(/(\d{2}(?:\.\d+)?)\s*(%|percent|प्रतिशत|ପ୍ରତିଶତ)/i)?.[1];
  if (percentage && !asking) {
    patch.percentage = Number(percentage);
    slots.percentage = patch.percentage;
    patch.appearing = false;
    slots.appearing = false;
  }
  if (/appearing/i.test(text)) {
    patch.appearing = true;
    slots.appearing = true;
    patch.studyLevel = "12-appearing";
    slots.studyLevel = "12-appearing";
  } else if ((/passed|pass out/i.test(text) || Boolean(percentage)) && !asking) {
    patch.appearing = false;
    slots.appearing = false;
    patch.studyLevel = "12-pass";
    slots.studyLevel = "12-pass";
  }
  if (/2026\s*[-–]\s*27|2026|this session|this year/i.test(text)) {
    patch.intakeYear = "2026-27";
    slots.intakeYear = "2026-27";
  }
  return { patch, slots };
}

function skipSlot(state: FlowState, slot: Slot): FlowState {
  if (state.skipped.includes(slot)) return state;
  return { ...state, skipped: [...state.skipped, slot] };
}

function applyEarly(state: FlowState, base: ApplyResult, level: "9" | "10" | "11"): ApplyResult {
  let skipped = state.skipped;
  for (const slot of EARLY_SKIP) {
    if (!skipped.includes(slot)) skipped = [...skipped, slot];
  }
  const named = Boolean(state.name) || state.nameDeclined;
  return {
    ...base,
    knowledge: true,
    holdScript: false,
    slots: { studyLevel: level, ...(state.name ? { name: state.name } : {}) },
    state: {
      ...state,
      availability: state.availability === false ? false : true,
      studyLevel: level,
      skipped,
      current: named ? "laterCall" : "name",
      silenceRetries: 0,
      topicTurns: 0,
    },
  };
}

function advance(state: FlowState): FlowState {
  const next = { ...state, awaitingSilenceChoice: false, silenceRetries: 0, topicTurns: 0 };
  next.current = nextSlot(next);
  return next;
}

function topicLabel(text: string) {
  if (isHotelTopic(text)) return "college";
  if (isFollowUp(text) || needsPlainExplain(text)) return "follow-up";
  return "general";
}

function wantsCourseChange(text: string) {
  return /\b(actually|instead|change|switch|correction|galat|badal|other course|dusra course)\b/i.test(text);
}

function asTalk(base: ApplyResult, state: FlowState, spoken: string, stayed: FlowState, slots: Record<string, unknown> = {}): ApplyResult {
  const topicTurns = (state.topicTurns || 0) + 1;
  return {
    ...base,
    knowledge: true,
    holdScript: shouldHoldEnquiry(spoken, topicTurns, stayed.current),
    state: { ...stayed, topicTurns, lastTopic: topicLabel(spoken) },
    slots,
  };
}

function skipCurrent(state: FlowState): FlowState {
  const skipped = state.skipped.includes(state.current) ? state.skipped : [...state.skipped, state.current];
  return advance({ ...state, skipped });
}

function retryOrSkip(state: FlowState, base: ApplyResult, limit = 2): ApplyResult {
  const retries = state.silenceRetries + 1;
  if (retries > limit) {
    return { ...base, state: skipCurrent(state) };
  }
  return { ...base, unclear: true, state: { ...state, silenceRetries: retries } };
}

export function applyUtterance(state: FlowState, text: string, courseNames: string[] = [], interrupted = false): ApplyResult {
  const spoken = text.trim();
  const base: ApplyResult = {
    state,
    slots: {},
    unclear: false,
    endCall: false,
    later: false,
    notInterested: false,
    interrupted,
    knowledge: false,
    heard: false,
    holdScript: false,
    feeHandoff: false,
  };
  if (!spoken) {
    return { ...base, unclear: true };
  }
  if (isVulgar(spoken)) {
    const abuseStrikes = (state.abuseStrikes || 0) + 1;
    if (abuseStrikes >= 2) {
      return {
        ...base,
        endCall: true,
        knowledge: true,
        holdScript: true,
        state: { ...state, abuseStrikes, current: "close" },
      };
    }
    return { ...base, knowledge: true, holdScript: true, state: { ...state, abuseStrikes } };
  }
  if (isNotInterested(spoken)) {
    return { ...base, notInterested: true, endCall: true };
  }
  if (isFeeTalk(spoken)) {
    const kept = volunteeredState(state, spoken, courseNames, mentionsCourseChoice(spoken, courseNames));
    const next = kept.state.budgetComfort
      ? kept.state
      : { ...kept.state, budgetComfort: "counsellor" };
    return {
      ...asTalk(base, state, spoken, next, { ...kept.slots, budgetComfort: next.budgetComfort }),
      holdScript: true,
    };
  }
  if (isGreetingOnly(spoken) && state.current === "close") {
    return { ...base, endCall: true, state: { ...state, current: "close" } };
  }
  if (isFarewell(spoken)) {
    // Welcome / namaskar echo right after Priya greets is not a hangup.
    if (state.current === "availability") {
      return { ...base, state: advance({ ...state, availability: true }) };
    }
    return { ...base, endCall: true, state: { ...state, current: "close" } };
  }

  if (state.awaitingHearMe) {
    const cleared = { ...state, awaitingHearMe: false, silenceRetries: 0 };
    if (isYes(spoken) || /^(hello|hi|haan+|हां|ହଁ)\s*$/i.test(spoken)) {
      return { ...base, state: cleared, heard: true };
    }
    state = cleared;
  }

  if (state.awaitingSilenceChoice) {
    if (isNo(spoken)) return { ...base, endCall: true, state: { ...state, awaitingSilenceChoice: false } };
    if (isYes(spoken)) {
      const resumed = { ...state, awaitingSilenceChoice: false, silenceRetries: 0 };
      return { ...base, state: resumed };
    }
    return { ...base, unclear: true };
  }

  let working = state;
  if (working.current !== "close" && slotFilled(working, working.current)) {
    working = { ...working, current: nextSlot(working) };
  }
  const current = working.current === "close" ? nextSlot(working) : working.current;
  state = working;

  if (state.courseInterest && !isOpenTalk(spoken) && !needsPlainExplain(spoken)) {
    const changed = extractCourse(spoken, courseNames);
    if (changed && changed !== state.courseInterest && wantsCourseChange(spoken)) {
      state = { ...state, courseInterest: changed, lastTopic: "college" };
      return { ...base, heard: true, state, slots: { courseInterest: changed } };
    }
  }

  const level = earlyStudyLevel(spoken);
  if (level && state.laterCall === null) {
    const heardName = extractSpokenName(spoken);
    const withName = heardName ? { ...state, name: heardName } : state;
    return applyEarly(withName, base, level);
  }

  if (isGreetingOnly(spoken) && current !== "close") {
    if (current === "availability") {
      return { ...base, state: advance({ ...state, availability: true }) };
    }
    return { ...base, heard: true };
  }

  if (current === "availability") {
    if (looksLikeQuestion(spoken)) {
      const kept = volunteeredState(state, spoken, courseNames, mentionsCourseChoice(spoken, courseNames));
      return asTalk(base, state, spoken, kept.state, kept.slots);
    }
    if (wantsLater(spoken) || (isNo(spoken) && !extractName(spoken))) {
      return { ...base, later: true, state: { ...state, availability: false } };
    }
    const volunteered = collectVolunteered(spoken, courseNames);
    if (isYes(spoken) || volunteered.slots.name || volunteered.slots.courseInterest) {
      const next = advance({ ...state, availability: true, ...volunteered.patch });
      return { ...base, state: next, slots: volunteered.slots };
    }
    return { ...base, unclear: true };
  }

  if (current === "intent") {
    const name = extractSpokenName(spoken);
    const course = mentionsCourseChoice(spoken, courseNames) ? extractCourse(spoken, courseNames) : null;
    const asked = asksIdentity(spoken) || asksWhereFrom(spoken) || isCasualChat(spoken) || looksLikeQuestion(spoken) || needsPlainExplain(spoken);
    if (isNameDeclined(spoken)) {
      return { ...base, state: advance(skipSlot({ ...state, nameDeclined: true }, "intent")) };
    }
    if (name || course) {
      const kept = volunteeredState(state, spoken, courseNames, Boolean(course));
      const merged = skipSlot({
        ...kept.state,
        ...(name ? { name } : {}),
        ...(course ? { courseInterest: course } : {}),
      }, "intent");
      return {
        ...base,
        knowledge: Boolean(asked && !(name && looksLikeName(spoken))),
        state: advance(merged),
        slots: { ...kept.slots, ...(name ? { name } : {}), ...(course ? { courseInterest: course } : {}) },
      };
    }
    if (asked) {
      const kept = volunteeredState(state, spoken, courseNames, false);
      return asTalk(base, state, spoken, kept.state, kept.slots);
    }
    return retryOrSkip(state, base, 1);
  }

  if (current === "name") {
    const name = extractSpokenName(spoken);
    const askedBack = asksIdentity(spoken) || asksWhereFrom(spoken) || isCasualChat(spoken) || looksLikeQuestion(spoken);
    if (name) {
      const kept = volunteeredState(state, spoken, courseNames, mentionsCourseChoice(spoken, courseNames));
      const next = advance({ ...kept.state, name });
      return { ...base, state: next, slots: { ...kept.slots, name }, knowledge: askedBack && !looksLikeName(spoken) };
    }
    if (askedBack) {
      const kept = volunteeredState(state, spoken, courseNames, mentionsCourseChoice(spoken, courseNames));
      return asTalk(base, state, spoken, kept.state, kept.slots);
    }
    if (isNameDeclined(spoken)) {
      const next = advance({ ...state, nameDeclined: true });
      return { ...base, state: next };
    }
    return retryOrSkip(state, base, 8);
  }

  if (current === "studyClass" || current === "twelfth") {
    if ((looksLikeQuestion(spoken) || needsPlainExplain(spoken)) && !parseStudyClass(spoken)) {
      const kept = volunteeredState(state, spoken, courseNames, false);
      return asTalk(base, state, spoken, kept.state, kept.slots);
    }
    const parsed = parseStudyClass(spoken);
    if (!parsed) return retryOrSkip(state, base, 8);
    if (isEarlyClass(parsed.studyLevel)) {
      return applyEarly(state, base, parsed.studyLevel);
    }
    const next = advance({
      ...state,
      studyLevel: parsed.studyLevel,
      appearing: parsed.appearing,
      silenceRetries: 0,
    });
    return { ...base, state: next, slots: { studyLevel: parsed.studyLevel, appearing: parsed.appearing } };
  }

  if (isConfused(spoken) && !asksWhichProgram(spoken) && !asksCourseList(spoken) && !asksIdentity(spoken)) {
    return retryOrSkip(state, base);
  }

  if (current === "course") {
    if ((looksLikeQuestion(spoken) || needsPlainExplain(spoken)) && !mentionsCourseChoice(spoken, courseNames)) {
      const kept = volunteeredState(state, spoken, courseNames, false);
      return asTalk(base, state, spoken, kept.state, kept.slots);
    }
    const course = extractCourse(spoken, courseNames);
    if (course) {
      const next = advance({ ...state, courseInterest: course });
      const alsoAsked = looksLikeQuestion(spoken) || needsPlainExplain(spoken);
      return { ...base, state: next, slots: { courseInterest: course }, knowledge: alsoAsked };
    }
    if (state.courseInterest) {
      return { ...base, state: advance(state) };
    }
    if (looksLikeQuestion(spoken)) {
      return asTalk(base, state, spoken, state);
    }
    return retryOrSkip(state, base, 8);
  }

  if (current === "interest") {
    if ((looksLikeQuestion(spoken) || needsPlainExplain(spoken)) && !isYes(spoken) && !isNo(spoken)) {
      const kept = volunteeredState(state, spoken, courseNames, false);
      return asTalk(base, state, spoken, kept.state, kept.slots);
    }
    if (isYes(spoken)) {
      const next = advance({ ...state, interested: true });
      return { ...base, state: next, slots: { interested: true } };
    }
    if (isNo(spoken) || isNotInterested(spoken)) {
      return { ...base, notInterested: true, endCall: true, state: { ...state, interested: false }, slots: { interested: false } };
    }
    return retryOrSkip(state, base, 8);
  }

  if (current === "laterCall") {
    if ((looksLikeQuestion(spoken) || needsPlainExplain(spoken) || isHotelTopic(spoken)) && !isYes(spoken) && !isNo(spoken)) {
      const kept = volunteeredState(state, spoken, courseNames, false);
      const talked = asTalk(base, state, spoken, { ...kept.state, current: "laterCall" }, kept.slots);
      return { ...talked, holdScript: true, state: { ...talked.state, current: "laterCall" } };
    }
    if (isYes(spoken)) {
      const saved = { ...state, laterCall: true, intakeYear: state.intakeYear || "later", silenceRetries: 0 };
      if (saved.name || saved.nameDeclined) {
        return { ...base, endCall: true, state: { ...saved, current: "close" }, slots: { intakeYear: saved.intakeYear, studyLevel: saved.studyLevel } };
      }
      return { ...base, state: { ...saved, current: "name" }, slots: { intakeYear: saved.intakeYear, studyLevel: saved.studyLevel } };
    }
    if (isNo(spoken)) {
      return { ...base, endCall: true, state: { ...state, laterCall: false } };
    }
    return retryOrSkip(state, base, 1);
  }

  if (looksLikeQuestion(spoken)) {
    const kept = volunteeredState(state, spoken, courseNames, false);
    return asTalk(base, state, spoken, kept.state, kept.slots);
  }

function volunteeredState(state: FlowState, spoken: string, courseNames: string[], allowCourse: boolean) {
  const volunteered = collectVolunteered(spoken, courseNames);
  if (!allowCourse) {
    delete volunteered.patch.courseInterest;
    delete volunteered.slots.courseInterest;
  }
  return { state: { ...state, ...volunteered.patch }, slots: volunteered.slots };
}

  if (current === "stream") {
    const stream = spoken.match(/\b(PCM|PCB|PCMB|commerce|arts|science)\b/i)?.[1];
    const percentage = spoken.match(/(\d{2}(?:\.\d+)?)\s*(%|percent|प्रतिशत|ପ୍ରତିଶତ)?/i)?.[1];
    if (!stream && !percentage) return retryOrSkip(state, base);
    const slots: Record<string, unknown> = {};
    const nextState = { ...state };
    if (stream) {
      nextState.stream = stream.toUpperCase() === stream ? stream.toUpperCase() : stream;
      slots.stream = nextState.stream;
    }
    if (percentage) {
      nextState.percentage = Number(percentage);
      slots.percentage = nextState.percentage;
    }
    if (!nextState.stream && nextState.percentage != null) {
      return retryOrSkip(state, base);
    }
    return { ...base, state: advance(nextState), slots };
  }

  if (current === "city") {
    const city = extractCity(spoken, true);
    if (!city || isYes(city) || isNo(city)) return retryOrSkip(state, base);
    const next = advance({ ...state, city });
    return { ...base, state: next, slots: { city } };
  }

  if (current === "parentDiscussed") {
    if (isYes(spoken)) {
      const next = { ...state, parentDiscussed: true, current: "parentAgree" as Slot, silenceRetries: 0 };
      return { ...base, state: next, slots: {} };
    }
    if (isNo(spoken)) {
      const next = advance({ ...state, parentDiscussed: false });
      return { ...base, state: next, slots: {} };
    }
    return retryOrSkip(state, base);
  }

  if (current === "parentAgree") {
    if (isYes(spoken)) {
      const next = advance({ ...state, parentDecision: "yes" });
      return { ...base, state: next, slots: { parentDecision: "yes" } };
    }
    if (isNo(spoken)) {
      const next = advance({ ...state, parentDecision: "no" });
      return { ...base, state: next, slots: { parentDecision: "no" } };
    }
    return retryOrSkip(state, base);
  }

  if (current === "budget") {
    const uncomfortable = /too expensive|cannot afford|can't afford|budget (nahi|not)|mahnga|\u092E\u0939\u0902\u0917\u093E|\u0B2E\u0B39\u0B19\u0B4D\u0B17\u0B3E/i.test(spoken);
    if (uncomfortable || isNo(spoken)) {
      const next = advance({ ...state, budgetComfort: "uncomfortable" });
      return { ...base, state: next, slots: { budgetComfort: "uncomfortable" } };
    }
    if (isYes(spoken) || /comfortable|theek|\u0920\u0940\u0915|\u0B20\u0B3F\u0B15\u0B4D/i.test(spoken)) {
      const next = advance({ ...state, budgetComfort: "comfortable" });
      return { ...base, state: next, slots: { budgetComfort: "comfortable" } };
    }
    return retryOrSkip(state, base);
  }

  if (current === "intake") {
    if (isNo(spoken) || /next year|coming year|later year|अगले साल|ਅਗਲੇ|ଆସନ୍ତା ବର୍ଷ/i.test(spoken)) {
      const next = advance({ ...state, intakeYear: "later" });
      return { ...base, state: next, slots: { intakeYear: "later" } };
    }
    if (isYes(spoken) || /2026|this session|this year|upcoming|\u0B0F\u0B39\u0B3F \u0B2C\u0B30\u0B4D\u0B37|\u0907\u0938 \u0938\u093E\u0932/i.test(spoken)) {
      const next = advance({ ...state, intakeYear: "2026-27" });
      return { ...base, state: next, slots: { intakeYear: "2026-27" } };
    }
    return retryOrSkip(state, base);
  }

  if (current === "visit") {
    if (isYes(spoken)) {
      const next = advance({ ...state, visitRequested: true });
      return { ...base, state: next };
    }
    if (isNo(spoken)) {
      const next = advance({ ...state, visitRequested: false });
      return { ...base, state: next, endCall: true };
    }
    return retryOrSkip(state, base);
  }

  if (current === "visitWhen") {
    const when = extractVisitWhen(spoken);
    if (when) {
      const next = advance({ ...state, visitWhen: when });
      return { ...base, state: next, slots: { bestTime: when }, endCall: true };
    }
    if (isYes(spoken) || state.silenceRetries >= 1) {
      const when = "counsellor will confirm";
      const next = advance({ ...state, visitWhen: when });
      return { ...base, state: next, slots: { bestTime: when }, endCall: true };
    }
    return { ...base, unclear: true, state: { ...state, silenceRetries: 1 } };
  }

  return { ...base, state: { ...state, current: "close" }, endCall: true };
}

export function compactLead(state: FlowState) {
  return {
    availability: state.availability,
    name: state.nameDeclined ? "declined" : state.name,
    studyLevel: state.studyLevel,
    interested: state.interested,
    courseInterest: state.courseInterest,
    appearing: state.appearing,
    stream: state.stream,
    city: state.city,
    parentDiscussed: state.parentDiscussed,
    parentDecision: state.parentDecision,
    budgetComfort: state.budgetComfort,
    intakeYear: state.intakeYear,
    visitRequested: state.visitRequested,
    visitWhen: state.visitWhen,
    currentQuestion: state.current,
  };
}



// Open calls do not run the structured questionnaire. Confirm what speech
// recognition heard before writing a name to the shared student file.
export function openNameStep(flow: FlowState, text: string, lang: Lang): { ask?: boolean; say?: string; save?: string } {
  if (flow.name || flow.nameDeclined) return {};
  const pending = flow.pendingName;
  flow.pendingName = undefined;
  const heard = text.trim().replace(/[.!।]+$/u, "");
  if (isNameDeclined(heard) || /^(skip|pass|later|no thanks|nahi batana)$/i.test(heard)) {
    flow.nameDeclined = true;
    return {};
  }
  if (pending && /^(yes|yes correct|correct|that's right|haan+|han|हाँ|हां|जी हाँ|सही है|ହଁ|ଠିକ୍ ଅଛି)$/iu.test(heard)) {
    return { save: pending, say: { en: "Thank you. How can I help?", hi: "धन्यवाद। कैसे मदद कर सकती हूँ?", or: "ଧନ୍ୟବାଦ। କିପରି ସାହାଯ୍ୟ କରିପାରିବି?" }[lang] };
  }
  if (pending && isNo(heard)) {
    flow.current = "name";
    return { say: say.ask.name[lang] };
  }
  const asked = flow.current === "name";
  if (asked) flow.current = "intent";
  const explicit = /^(my (full )?name is|mera (pura )?na+m|मेरा (पूरा )?नाम|ମୋ ନାଁ|ମୋ ନାମ)\s+/iu;
  const candidate = explicit.test(heard) ? heard.replace(explicit, "").replace(/\s+(hai|है|hoon)$/iu, "")
    : asked && !looksLikeQuestion(heard) && !isGreetingOnly(heard) ? heard : "";
  if (candidate && looksLikeName(candidate) && !/\b(details|admission|please|skip|later|thanks|sir|madam|diploma|student|unknown)\b/i.test(candidate)) {
    const name = toEnglishName(candidate);
    if (name) {
      flow.pendingName = name;
      return { say: { en: "Did I hear your name correctly, " + name + "?", hi: "क्या आपका नाम " + name + " है?", or: "ଆପଣଙ୍କ ନାମ " + name + " ତ?" }[lang] };
    }
  }
  if (asked || pending || flow.skipped.includes("name") || isNo(heard)) {
    if (!flow.skipped.includes("name")) flow.skipped.push("name");
    return {};
  }
  flow.current = "name";
  return { ask: true };
}
