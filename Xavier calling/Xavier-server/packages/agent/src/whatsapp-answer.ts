import { feeAnswer, courseFeeQuestion, mentionedCourses, feeSummary } from "./fees";
import { extractCity, normalizeCityName, toEnglishName } from "./english-name";
import { loadDesk, type Desk } from "./execute";
import type { KitItem } from "./kit";
import { spokenLanguage, type Lang } from "./languages";

export type WhatsAppLangMode = "en" | "hi" | "hinglish" | "or" | "roman_or";

export type WhatsAppIntent =
  | "greeting"
  | "casual"
  | "course_enquiry"
  | "fee_enquiry"
  | "admission_interest"
  | "eligibility_enquiry"
  | "campus_visit"
  | "brochure_request"
  | "catalog_request"
  | "events_request"
  | "human_counsellor"
  | "not_interested"
  | "closing";

export type WhatsAppHistoryTurn = {
  role: "user" | "assistant";
  content: string;
  at?: string;
};

export type WhatsAppSessionState = {
  history: WhatsAppHistoryTurn[];
  greeted: boolean;
  langMode?: WhatsAppLangMode;
  kitOffered: boolean;
  kitAnswered: boolean;
  kitSent: KitItem[];
  kitDeclined: boolean;
  humanHandover: boolean;
  handoverAt?: string | null;
  awaitingCallbackConsent?: boolean;
  pendingCallbackTopic?: string | null;
  lastInboundAt?: string | null;
  processedIds?: string[];
  questionsAsked?: string[];
  counsellingTurns?: number;
};

export type WhatsAppLeadSnapshot = {
  id?: string | null;
  name?: string | null;
  phone?: string | null;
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
  bestTime?: string | null;
  language?: string | null;
  status?: string | null;
  score?: string | null;
  isTest?: boolean | null;
};

export type WhatsAppExtractedProfile = {
  name?: string | null;
  city?: string | null;
  courseInterest?: string | null;
  studyLevel?: "9" | "10" | "11" | "12-appearing" | "12-pass" | null;
  stream?: string | null;
  percentage?: number | null;
  appearing?: boolean | null;
  interested?: boolean | null;
  intakeYear?: string | null;
  visitWhen?: string | null;
};

export type WhatsAppTurnInput = {
  text: string;
  button?: string | null;
  profileName?: string | null;
  lead?: WhatsAppLeadSnapshot | null;
  state?: Partial<WhatsAppSessionState> | null;
};

export type WhatsAppTurnOutput = {
  reply: string;
  intent: WhatsAppIntent;
  langMode: WhatsAppLangMode;
  optOut: boolean;
  paused: boolean;
  protectedLead: boolean;
  markNotInterested: boolean;
  kitToSend: KitItem[];
  missingKitItems: KitItem[];
  kitOfferedNow: boolean;
  kitDeclinedNow: boolean;
  requestVisit: { requested: boolean; when: string | null };
  requestCallback: { requested: boolean; when: string | null; reason: string | null };
  handover: { requested: boolean; reason: string | null };
  leadPatch: Record<string, string | number | boolean>;
  nextState: WhatsAppSessionState;
  summaryNote: string;
};

export type GuardWhatsAppOptions = {
  allowVerifiedFees?: boolean;
  verifiedNumbers?: number[];
  paymentContext?: boolean;
};

const PLACEHOLDER_EXACT = new Set([
  "",
  "whatsapp student",
  "new student",
  "inbound caller",
  "lab caller",
  "student",
  "unknown",
  "caller",
  "user",
  "guest",
  "mr",
  "mrs",
  "ms",
  "miss",
  "sir",
  "madam",
  "mam",
  "maam",
  "bhai",
  "bro",
  "admin",
]);

const PROTECTED_DEMO_PHONES = new Set(["+919800000005", "+919000011111", "+919348148310"]);
const PROTECTED_DEMO_IDS = new Set(["lead_priyanka", "c586cc22945ff4b8762256c96", "cmvc3gcw60004fvyol1g1bryz"]);

const RUPEE_PATTERN = /₹\s*[\d,]+|\brs\.?\s*[\d,]+|\binr\s*[\d,]+|\b[\d,]+\s*(?:rupees?|lakhs?|\/-)/gi;
const UNAUTHORIZED_PAYMENT =
  /\b(?:razorpay|paytm\.me|phonepe|gpay|upi:\/\/|pay\s+now|click\s+(?:here\s+)?to\s+pay|scan\s+qr\s+to\s+pay|send\s+money\s+to)\b/i;

function containsPositivePaymentLink(text: string): boolean {
  if (UNAUTHORIZED_PAYMENT.test(text)) return true;
  if (!/\bpayment\s*links?\b/i.test(text)) return false;
  // Allow explicit safety disclaimers ("no payment link", "never send payment links", "koi payment link nahi")
  if (/\b(no|not|never|without|don'?t|do\s+not|koi|nahi|nehi|nuhe|ନାହିଁ|नहीं)\b[^.!?]{0,45}\bpayment\s*links?\b/i.test(text)) {
    return false;
  }
  if (/\bpayment\s*links?\b[^.!?]{0,35}\b(nahi|nehi|not|never|नहीं|ନାହିଁ)\b/i.test(text)) {
    return false;
  }
  return true;
}

export function isProtectedDemoLead(lead?: Pick<WhatsAppLeadSnapshot, "id" | "name" | "phone"> | null): boolean {
  if (!lead) return false;
  if (lead.id && PROTECTED_DEMO_IDS.has(lead.id.trim())) return true;
  const digits = String(lead.phone || "").replace(/\D+/g, "");
  const normalized = digits.length === 10 ? `+91${digits}` : digits ? `+${digits}` : "";
  if (normalized && PROTECTED_DEMO_PHONES.has(normalized)) return true;
  const name = String(lead.name || "").trim().toLowerCase();
  return /\b(priyanka|ritesh)\b/.test(name);
}

export function isPlaceholderStudentName(name?: string | null): boolean {
  const raw = String(name || "").trim();
  if (!raw) return true;
  if (raw.startsWith("~")) return true;
  const cleaned = raw.replace(/^[^\p{L}\p{M}]+|[^\p{L}\p{M}]+$/gu, "").trim().toLowerCase();
  if (!cleaned || cleaned.length < 2) return true;
  if (PLACEHOLDER_EXACT.has(cleaned)) return true;
  if (/^\d+$/.test(cleaned)) return true;
  return false;
}

export function cleanWhatsAppProfileName(raw?: string | null): string | null {
  const input = String(raw || "").trim();
  if (!input) return null;
  const stripped = input
    .replace(/^[~._\-*#@!+\s]+/u, "")
    .replace(/[^\p{L}\p{M}\s'.-]+/gu, " ")
    .replace(/\s+/g, " ")
    .trim();
  if (!stripped || isPlaceholderStudentName(stripped)) return null;
  const english = toEnglishName(stripped).trim();
  if (!english || isPlaceholderStudentName(english) || english.length < 2 || english.length > 48) return null;
  if (!/[aeiouAEIOU]/.test(english)) return null;
  return english;
}

export function isWhatsAppOptOut(text: string): boolean {
  const value = text.trim().toLowerCase().replace(/[.!]+$/g, "").trim();
  return ["stop", "unsubscribe", "stop all", "opt out", "opt-out", "optout"].includes(value);
}

export function extractNumbersFromText(text: string): number[] {
  const matches = text.match(/\d[\d,]*/g) || [];
  return matches
    .map((item) => Number(item.replace(/,/g, "")))
    .filter((num) => Number.isFinite(num) && num >= 1000);
}

/**
 * Sanitizes outbound WhatsApp replies:
 * - Blocks unauthorized online payment links (Razorpay/UPI/pay-now).
 * - Blocks unverified rupee figures unless explicitly verified from Desk feeSummary.
 * - Does NOT append "This is not a payment." to ordinary messages.
 */
export function guardWhatsAppText(text: string, options?: GuardWhatsAppOptions): string {
  let clean = text
    .replace(/```[\s\S]*?```/g, " ")
    .replace(/\s+/g, " ")
    .trim();
  if (!clean) return "";

  if (containsPositivePaymentLink(clean)) {
    return "We never collect fees through online payment links on WhatsApp. Admission fees are accepted only in person at the campus accounts counter, and our counsellor can share the official fee sheet.";
  }

  // Strip legacy boilerplate suffix from ordinary messages
  if (!options?.paymentContext) {
    clean = clean.replace(/\s*This is not a payment(?:\s+link)?\.?\s*$/i, "").trim();
  }

  const hasRupee = RUPEE_PATTERN.test(clean);
  RUPEE_PATTERN.lastIndex = 0;
  if (hasRupee) {
    if (!options?.allowVerifiedFees) {
      return "Our admission counsellor shares the official fee breakdown during counselling or your free campus visit. Admission fees are paid only at the campus counter, not via online payment links.";
    }
    const verified = new Set(options.verifiedNumbers || []);
    const mentioned = extractNumbersFromText(clean);
    const unverified = mentioned.some((num) => num >= 5000 && num !== 2026 && num !== 2027 && !verified.has(num));
    if (unverified) {
      return "Our admission counsellor will share the exact official fee sheet for your programme. Fees are accepted only at the campus accounts counter, never through online payment links.";
    }
  }

  return clean;
}

export function emptyWhatsAppState(partial?: Partial<WhatsAppSessionState> | null): WhatsAppSessionState {
  return {
    history: Array.isArray(partial?.history) ? partial!.history.slice(-16) : [],
    greeted: Boolean(partial?.greeted),
    langMode: partial?.langMode,
    kitOffered: Boolean(partial?.kitOffered),
    kitAnswered: Boolean(partial?.kitAnswered),
    kitSent: Array.isArray(partial?.kitSent) ? [...new Set(partial!.kitSent)] : [],
    kitDeclined: Boolean(partial?.kitDeclined),
    humanHandover: Boolean(partial?.humanHandover),
    handoverAt: partial?.handoverAt ?? null,
    awaitingCallbackConsent: Boolean(partial?.awaitingCallbackConsent),
    pendingCallbackTopic: partial?.pendingCallbackTopic ?? null,
    lastInboundAt: partial?.lastInboundAt ?? null,
    processedIds: Array.isArray(partial?.processedIds) ? partial!.processedIds.slice(-50) : [],
    questionsAsked: Array.isArray(partial?.questionsAsked) ? partial!.questionsAsked.slice(-12) : [],
    counsellingTurns: typeof partial?.counsellingTurns === "number" ? partial.counsellingTurns : 0,
  };
}

export function langModeToDbEnum(mode: WhatsAppLangMode): "EN" | "HI" | "OR" {
  if (mode === "or" || mode === "roman_or") return "OR";
  if (mode === "hi" || mode === "hinglish") return "HI";
  return "EN";
}

export function detectWhatsAppLanguage(
  text: string,
  priorMode?: WhatsAppLangMode | null,
  leadLanguage?: string | null,
): WhatsAppLangMode {
  const spoken = text.trim();
  const fallbackFromLead = (): WhatsAppLangMode => {
    if (priorMode) return priorMode;
    const upper = String(leadLanguage || "").toUpperCase();
    if (upper === "OR") return "roman_or";
    if (upper === "EN") return "en";
    return "hinglish";
  };
  if (!spoken) return fallbackFromLead();

  // Explicit language switch requests
  if (/ଓଡ଼ିଆରେ|\bodia\s*(re|mein|main|bolo|bol|language)\b|\bin\s+odia\b/i.test(spoken)) {
    return /[\u0B00-\u0B7F]/.test(spoken) ? "or" : "roman_or";
  }
  if (/हिंदी में|हिन्दी में|\bhindi\s*(mein|main|bolo|bol|samjhao)\b|\bin\s+hindi\b/i.test(spoken)) {
    return /[\u0900-\u097F]/.test(spoken) ? "hi" : "hinglish";
  }
  if (/\b(in\s+english|english\s*(mein|main|re|please|pls|bolo))\b/i.test(spoken)) {
    return "en";
  }

  // Native Indic scripts
  if (/[\u0B00-\u0B7F]/.test(spoken)) return "or";
  if (/[\u0900-\u097F]/.test(spoken)) return "hi";

  const lower = spoken.toLowerCase();

  // Roman Odia markers (distinctive Odia words & suffixes)
  const romanOdiaHits = (
    lower.match(
      /\b(mu|mote|mate|mora|aapana|apana|apanka|tume|tama|kemiti|achhi|achi|kouthi|keunthi|kete|tanka|padhiba|padhibaku|chahunchi|chahunchhi|bhabuchi|darkar|naahin|pathai|pathibi|pathantu|katha|heuchhi|bhala|kuha|kuhantu|pain|janibaku|bujhai|bujhi|paruni|habani|haba|re\s+achhi)\b/g,
    ) || []
  ).length;
  if (romanOdiaHits >= 1 && !/\b(mujhe|mera|kya|kaise|kitna|chahiye|batao)\b/.test(lower)) {
    return "roman_or";
  }

  // Hinglish markers (including common WhatsApp typos & abbreviations)
  const hinglishHits = (
    lower.match(
      /\b(kya|kaise|kesa|kaisi|kesi|haan+|han|nahi+|nehi|nai|bhai|bhaiya|yaar|yr|mujhe|mere|mera|meri|apka|aapka|aap|tum|tumhara|batao|btao|bataiye|btaiye|kitna|kitne|kitni|kahan|kaha|kidhar|chahiye|chaiye|lena|leni|karna|krna|karunga|karungi|padhna|hai|hain|hu|hoon|acha|accha|theek|thik|kab|konsa|kaunsa|milega|milta|lagega|lagta|bhej|bhejo|bhejiye|dedo|de\s+do|baat|karao|karwao|karvao|aur|bhi|mein|abhi|kal|aaj|samajh|samjhao|kyun|kyu|matlab|suno|dekho|khana|khaya|haal|sab|bas|dhanyavad|shukriya)\b/g,
    ) || []
  ).length;

  const englishHits = (
    lower.match(
      /\b(what|which|where|when|how|who|why|can|could|would|should|please|pls|plz|tell|explain|share|send|want|need|interested|looking|about|courses|course|details|eligibility|duration|placement|placements|facilities|thank|thanks|hello|hi|hey|yes|no|okay|ok)\b/g,
    ) || []
  ).length;

  if (hinglishHits >= 1 && hinglishHits >= englishHits) {
    return "hinglish";
  }
  if (hinglishHits >= 1 && /\b(hai|hain|kya|kitna|kitni|kaise|mujhe|mera|chahiye|chaiye|batao|bhejo|nahi|nehi|haan)\b/.test(lower)) {
    return "hinglish";
  }

  // Short neutral tokens ("hi", "hello", "ok", "yes", "bhm", "brochure") preserve active session mode or default to Hinglish
  const wordCount = lower.split(/\s+/).filter(Boolean).length;
  if (wordCount <= 2 && !/\b(what|which|where|how|can|please|tell|explain)\b/.test(lower)) {
    if (/^(hi+|hello+|hey+|ok+|okay|yes|no|bhm|mhm|diploma|pg|brochure|catalog|events?|fees?|hostel|thanks|thank you)[.!?👋🙏\s]*$/i.test(lower)) {
      return fallbackFromLead();
    }
  }

  if (englishHits >= 1) return "en";
  return fallbackFromLead();
}

function mentionsBrochure(text: string): boolean {
  return /\b(brochure|brocher|broucher|brouchure|prospectus|pamphlet|pdf)\b|ब्रोशर|ବ୍ରୋସର/i.test(text);
}

function mentionsCatalog(text: string): boolean {
  return /\b(catalog|catalogue|syllabus|curriculum)\b|कैटलॉग|କ୍ୟାଟାଲଗ/i.test(text);
}

function mentionsEvents(text: string): boolean {
  return /\b(events?|open\s*day|seminar|workshop|orientation|webinar)\b|इवेंट|ଇଭେଣ୍ଟ/i.test(text);
}

export function requestedKitItems(text: string): KitItem[] {
  const items: KitItem[] = [];
  if (mentionsBrochure(text)) items.push("brochure");
  if (mentionsCatalog(text)) items.push("catalog");
  if (mentionsEvents(text)) items.push("events");
  return items;
}

function isAffirmative(text: string): boolean {
  const s = text.trim();
  if (isNegative(s)) return false;
  return /\b(yes|yeah|yep|yup|sure|ok|okay|please|pls|haan+|han|ji|bilkul|zaroor|bhej\s*do|bhejo|de\s*do|send\s*it|send\s*all|all|sab|hau|haan\s*bhejo|pathai\s*dia|pathantu)\b|हां|हाँ|जी|ठीक है|ହଁ|ହୁଁ|ଆଜ୍ଞା|ଠିକ୍ ଅଛି/i.test(
    s,
  );
}

function isNegative(text: string): boolean {
  const s = text.trim();
  if (/\b(yes|yeah|haan+|han|sure|bilkul)\b|हां|हाँ|ହଁ/i.test(s) && !/\b(no|nahi|nehi|not)\b/i.test(s)) return false;
  return /^(no+|nope|nah|nahi+|nahin|nehi|nai|not\s*now|no\s*thanks|no\s*thank\s*you|nahi\s*chahiye|abhi\s*nahi|rehne\s*do|na)\b[.!?\s]*$/i.test(s)
    || /^(नहीं|अभी नहीं|ना|ନା|ନାହିଁ|ନାଇଁ)[.!?\s]*$/u.test(s);
}

function isExplicitAdmissionRejection(text: string): boolean {
  const s = text.trim();
  if (!s) return false;
  // Never mark NOT_INTERESTED if they are simply declining brochure/catalog/events/visit
  if (/\b(brochure|brocher|broucher|catalog|catalogue|events?|pdf|visit)\b/i.test(s)) {
    return false;
  }
  return /\b(not\s+interested|no\s+interest|don'?t\s+want\s+(?:admission|to\s+join|course|this\s+college)|do\s+not\s+want\s+admission|wrong\s+number|stop\s+messaging|don'?t\s+message|admission\s+(?:nahi|nehi|nai)\s*(?:lena|chahiye|karna)|course\s+(?:nahi|nehi|nai)\s*(?:lena|karna|chahiye)|mujhe\s+(?:admission|course|college)\s+(?:nahi|nehi)\s*(?:lena|karna|chahiye)|interest\s+(?:nahi|nehi)\s*hai|padhna\s+(?:nahi|nehi)\s*hai|admission\s+darkar\s+nahi|mu\s+interested\s+nuhe)\b|एडमिशन नहीं|कोर्स नहीं करना|रुचि नहीं है|ଆଡମିଶନ ଦରକାର ନାହିଁ|ଆଗ୍ରହ ନାହିଁ/i.test(
    s,
  );
}

export function detectWhatsAppIntent(
  text: string,
  state?: Partial<WhatsAppSessionState> | null,
): WhatsAppIntent {
  const s = text.trim();
  if (!s) return "casual";

  // 1. Explicit admission rejection (strict — never triggered by bare "no" or brochure rejection)
  if (isExplicitAdmissionRejection(s)) {
    return "not_interested";
  }

  // 2. Human counsellor request
  if (
    /\b(human|person|real\s+person|counsellor|counselor|sir|madam|mam|agent|staff)\b.*\b(talk|speak|call|connect|chat|baat|contact|number)\b|\b(talk|speak|connect|baat)\b.*\b(human|counsellor|counselor|person|sir|madam|staff)\b|\b(call\s+me|mujhe\s+call\s+karo|counsellor\s+se\s+baat|sir\s+se\s+baat|call\s+karwao|call\s+back|callback|katha\s+hebi\s+counsellor)\b|काउंसलर से बात|कॉल करो|କାଉନସେଲରଙ୍କ ସହ କଥା/i.test(
      s,
    )
  ) {
    return "human_counsellor";
  }

  // 3. Direct kit item requests (unless negated like "no brochure")
  const kitNamed = requestedKitItems(s);
  const negatedKit = /\b(no|nahi|nehi|nai|don'?t|mat)\b/i.test(s) && kitNamed.length > 0;
  if (!negatedKit && kitNamed.length > 0) {
    if (kitNamed.includes("brochure")) return "brochure_request";
    if (kitNamed.includes("catalog")) return "catalog_request";
    return "events_request";
  }

  // 4. Response to pending kit offer
  if (state?.kitOffered && !state?.kitAnswered) {
    if (isAffirmative(s) && s.split(/\s+/).length <= 5) {
      return "brochure_request";
    }
    if (isNegative(s) || negatedKit) {
      return "casual";
    }
  }

  // 5. Fee / scholarship / payment enquiry
  if (
    /\b(fees?|tuition|cost|price|charges|kitna\s+(?:paisa|kharcha|lagta|lagega|fee)|fee\s+structure|scholarship|installment|emi|payment|paisa|kharcha|kete\s+tanka|hostel\s+fee)\b|फीस|फ़ीस|खर्चा|छात्रवृत्ति|ଫି|ଟଙ୍କା|ଖର୍ଚ୍ଚ/i.test(
      s,
    )
  ) {
    return "fee_enquiry";
  }

  // 6. Campus visit / location / address enquiry
  if (
    /\b(campus\s*visit|visit\s+(?:the\s+)?(?:campus|college)|college\s+dekhna|aana\s+chahta|come\s+to\s+(?:campus|college)|address|location|where\s+is\s+(?:the\s+)?(?:college|campus)|kahan\s+hai|kidhar\s+hai|kouthi\s+achhi|timings?\s+for\s+visit)\b|कैंपस विजिट|कहाँ है|कॉलेज देखना|କ୍ୟାମ୍ପସ ଭିଜିଟ|କେଉଁଠି ଅଛି/i.test(
      s,
    )
  ) {
    return "campus_visit";
  }

  // 7. Eligibility / 12th / documents / age / stream criteria
  if (
    /\b(eligib\w*|criteria|qualif\w*|minimum\s+marks|percentage\s+required|kitna\s+percent|10th|11th|9th|arts\s+student|commerce\s+student|science\s+student|without\s+maths|documents?|marksheet|age\s+limit|entrance\s+exam|appearing\s+student)\b|योग्यता|मार्कशीट|दस्तावेज|ଯୋଗ୍ୟତା|ଡକ୍ୟୁମେଣ୍ଟ/i.test(
      s,
    ) &&
    (/\?|\b(can|eligible|allowed|required|need|kya|kitna|milega|hoga|chahiye|achhi|haba|ki)\b/i.test(s) || /eligib|criteria|document/i.test(s))
  ) {
    return "eligibility_enquiry";
  }

  // 8. Course / hostel / placement / duration / facilities enquiry
  if (
    /\b(courses?|programmes?|programs?|bhm|bachelor|diploma|degree|duration|how\s+long|kitne\s+saal|seats?|placement|placements|job|jobs|salary|package|career|cruise|internship|practical|kitchen|chef|culinary|front\s+office|housekeeping|hostel|mess|food|stay|accommodation|facility|facilities|affiliation|university)\b|कोर्स|डिप्लोमा|हॉस्टल|प्लेसमेंट|नौकरी|କୋର୍ସ|ଡିପ୍ଲୋମା|ହଷ୍ଟେଲ|ପ୍ଲେସମେଣ୍ଟ|ଚାକିରି/i.test(
      s,
    ) &&
    !/\b(i\s+want\s+to\s+(?:join|take\s+admission|apply|enroll)|mujhe\s+admission\s+lena|admission\s+chahiye|join\s+karna\s+hai|apply\s+karna\s+hai|padhibaku\s+chahunchi)\b/i.test(
      s,
    )
  ) {
    return "course_enquiry";
  }

  // 9. Explicit admission interest / sharing personal admission details
  if (
    /\b(interested|want\s+to\s+(?:join|apply|enroll|enrol|take\s+admission|study)|how\s+to\s+(?:apply|join|take\s+admission)|admission\s+(?:process|lena|chahiye|chaiye|karna|kb\s+se|kab\s+se|open)|apply\s+(?:kaise|karna|now)|join\s+karna|seat\s+book|padhibaku\s+chahunchi|admission\s+nebi|12th\s+(?:pass|passed|appearing))\b|एडमिशन लेना|जॉइन करना|आवेदन|ଆଡମିଶନ ନେବି/i.test(
      s,
    )
  ) {
    return "admission_interest";
  }

  // 10. Conversation closing / gratitude
  if (
    /^(thanks?|thank\s*you(\s+so\s+much)?|thx|ty|ok\s*thanks|okay\s*thank\s*you|bye+|good\s*bye|see\s*ya|alvida|dhanyavad|dhanyawad|shukriya|bas\s*itna\s*hi|got\s*it\s*thanks|thik\s*hai\s*dhanyavad|dhanyabad)[.!?\s🙏😊]*$/i.test(
      s,
    ) ||
    /^(धन्यवाद|शुक्रिया|बाय|अलविदा|ଧନ୍ୟବାଦ|ବିଦାୟ)[.!?\s🙏]*$/u.test(s)
  ) {
    return "closing";
  }

  // 11. Pure greeting
  if (
    /^(hi+|hello+|hey+|hlo+|hlw|namaste|namaskar|pranam|good\s*(?:morning|afternoon|evening)|gm|jai\s*jagannath|salam)[.!?\s👋🙏]*$/i.test(
      s,
    ) ||
    /^(नमस्ते|नमस्कार|हेलो|हैलो|प्रणाम|ନମସ୍କାର|ନମସ୍ତେ|ହ୍ୟାଲୋ)[.!?\s👋🙏]*$/u.test(s)
  ) {
    return "greeting";
  }

  // 12. Student sharing name / city / marks in a short message
  const entities = extractWhatsAppEntities(s);
  if (entities.courseInterest || entities.percentage != null || entities.studyLevel || entities.city || entities.name) {
    return "admission_interest";
  }

  return "casual";
}

export function extractWhatsAppEntities(
  text: string,
  courseNames: string[] = [
    "Bachelor of Hotel Management",
    "Master of Hotel Management",
    "Diploma in Hotel Management",
    "PG in Hotel Management",
  ],
): WhatsAppExtractedProfile {
  const s = text.trim();
  const out: WhatsAppExtractedProfile = {};
  if (!s) return out;

  // Name extraction (explicit phrases only so casual words never become names)
  const nameMatch = s.match(
    /(?:my\s+name\s+is|i\s+am|i'm|this\s+is|myself|mera\s+naam|mera\s+nam|naam\s+hai|mo\s+naa|mo\s+naam|mu\s+heuchi|मेरा नाम|मो नाम|ମୋ ନାଁ|ମୋ ନାମ)\s+([\p{L}\p{M}]+(?:\s+[\p{L}\p{M}]+){0,2})/iu,
  );
  if (nameMatch?.[1]) {
    const candidate = nameMatch[1]
      .replace(
        /\b(and|aur|from|studying|passed|interested|want|looking|hoon|hu|hai|achhi|ru|se|speaking|here)\b.*/iu,
        "",
      )
      .trim();
    const cleaned = cleanWhatsAppProfileName(candidate);
    if (cleaned && !/\b(interested|student|studying|from|pass|passed|appearing|hotel|bhm|diploma|fine|good)\b/i.test(cleaned)) {
      out.name = cleaned;
    }
  }

  // Course preference
  const bachelorName = courseNames.find((c) => /bachelor/i.test(c)) || "Bachelor of Hotel Management";
  const masterName = courseNames.find((c) => /master/i.test(c)) || "Master of Hotel Management";
  const pgName = courseNames.find((c) => /\bp\.?\s*g\.?\b|post[\s-]*graduate/i.test(c)) || "PG in Hotel Management";
  const diplomaName = courseNames.find((c) => /diploma/i.test(c) && !/\bp\.?\s*g\.?\b/i.test(c)) || "Diploma in Hotel Management";
  const hasPg = /\bp\.?\s*g\.?\s*(?:d\.?\s*h\.?\s*m|diploma|in\s+hotel(?:\s+management)?|hotel(?:\s+management)?)|post[\s-]*graduate/i.test(s);
  const withoutPg = s.replace(/\bp\.?\s*g\.?\s*(?:d\.?\s*h\.?\s*m|diploma|in\s+hotel(?:\s+management)?|hotel(?:\s+management)?)|post[\s-]*graduate(?:\s+(?:diploma|in\s+hotel(?:\s+management)?))?/gi, " ");
  const hasMaster = /\b(mhm|masters?)\b|मास्टर|ମାଷ୍ଟର/i.test(withoutPg);
  const hasBachelor = /\b(bhm|bachelor|degree|3\s*(?:year|yr|saal))\b|बैचलर|डिग्री/i.test(withoutPg);
  const hasDiploma = /\b(diploma|1\s*(?:year|yr|saal))\b|डिप्लोमा|ଡିପ୍ଲୋମା/i.test(withoutPg);
  const pickedCount = [hasPg, hasMaster, hasBachelor, hasDiploma].filter(Boolean).length;
  if (pickedCount === 1) {
    if (hasPg) out.courseInterest = pgName;
    else if (hasMaster) out.courseInterest = masterName;
    else if (hasBachelor) out.courseInterest = bachelorName;
    else if (hasDiploma) out.courseInterest = diplomaName;
  }

  // Qualification / class level
  if (/\b(?:class|std|standard|grade)\s*9\b|\b9th\b|नौवीं|ନବମ/i.test(s)) {
    out.studyLevel = "9";
    out.appearing = false;
  } else if (/\b(?:class|std|standard|grade)\s*10\b|\b10th\b|दसवीं|ଦଶମ/i.test(s) && !/12th|\+2/i.test(s)) {
    out.studyLevel = "10";
    out.appearing = false;
  } else if (/\b(?:class|std|standard|grade)\s*11\b|\b11th\b|\+2\s*1st\s*year|ग्यारहवीं|ଏକାଦଶ/i.test(s)) {
    out.studyLevel = "11";
    out.appearing = false;
  } else if (/\b(12th|class\s*12|\+2|plus\s*two|plus\s*2|intermediate|chse|cbse\s*12)\b|बारहवीं|ଦ୍ୱାଦଶ/i.test(s)) {
    if (/\b(appearing|giving\s+exam|going\s+to\s+give|running|studying\s+in\s+12|final\s+year\s+\+2|abhi\s+12th\s+mein|de\s+raha|de\s+rahi)\b|परीक्षा दे/i.test(s)) {
      out.studyLevel = "12-appearing";
      out.appearing = true;
    } else if (/\b(pass|passed|complete|completed|ho\s+gaya|kar\s+liya|clear|cleared)\b|पास/i.test(s)) {
      out.studyLevel = "12-pass";
      out.appearing = false;
    }
  }

  // Percentage
  const pctMatch = s.match(/\b([3-9]\d(?:\.\d{1,2})?)\s*(?:%|\b(?:percent|percentage)\b|प्रतिशत|ପ୍ରତିଶତ)/iu);
  if (pctMatch?.[1] && !/\b(minimum|required|kitna|criteria|eligible)\b/i.test(s)) {
    const pct = Number(pctMatch[1]);
    if (pct >= 30 && pct <= 100) {
      out.percentage = pct;
      if (!out.studyLevel) {
        out.studyLevel = "12-pass";
        out.appearing = false;
      }
    }
  }

  // Stream
  const streamMatch = s.match(/\b(PCM|PCB|PCMB|Science|Commerce|Arts|Humanities)\b/i);
  if (streamMatch?.[1] && !/\b(any\s+stream|which\s+stream|all\s+streams)\b/i.test(s)) {
    const raw = streamMatch[1];
    out.stream = /^pcm|pcb/i.test(raw) ? raw.toUpperCase() : raw.charAt(0).toUpperCase() + raw.slice(1).toLowerCase();
  }

  // City / location
  const knownCities = s.match(
    /\b(Bhubaneswar|Cuttack|Puri|Rourkela|Sambalpur|Berhampur|Brahmapur|Balasore|Baleswar|Bhadrak|Baripada|Jharsuguda|Angul|Dhenkanal|Kendrapara|Jajpur|jagatsinghpur|Khordha|Nayagarh|Koraput|Rayagada|Jeypore|Kalahandi|Bolangir|Balangir|Bargarh|Sundargarh|Keonjhar|Mayurbhanj|Ganjam|Kolkata|Ranchi|Raipur|Patna|Visakhapatnam|Vizag|Delhi|Mumbai|Hyderabad|Bengaluru|Bangalore)\b/i,
  );
  if (knownCities?.[1]) {
    // Don't treat "where is college in Bhubaneswar" as student's city unless student says from/in/main
    const city = normalizeCityName(knownCities[1]);
    if (
      city.toLowerCase() !== "bhubaneswar" ||
      /\b(from|live\s+in|stay\s+in|belong\s+to|se\s+hu|se\s+hoon|mein\s+rehta|mein\s+rehti|ru\s+katha|ru\s+achhi|i\s+am\s+in)\b/i.test(s)
    ) {
      out.city = city;
    }
  } else {
    const indicCity = extractCity(s);
    if (
      indicCity &&
      (indicCity.toLowerCase() !== "bhubaneswar" ||
        /(?:from|live\s+in|stay\s+in|belong\s+to|ରୁ|ଠାରୁ|ସେ|से|କହୁଛି|बोल\s+रहा|बोल\s+रही|मैं)/iu.test(s))
    ) {
      out.city = indicCity;
    } else {
      const fromMatch = s.match(/\b(?:i\s+am\s+from|i'm\s+from|coming\s+from|live\s+in|mera\s+city|main)\s+([A-Z][a-zA-Z]{2,24})\b/);
      if (fromMatch?.[1] && !/^(Xavier|Hotel|Science|Commerce|Arts|India|Odisha)$/i.test(fromMatch[1])) {
        out.city = normalizeCityName(fromMatch[1]);
      }
    }
  }

  // Explicit interest
  if (isExplicitAdmissionRejection(s)) {
    out.interested = false;
  } else if (
    /\b(i\s+am\s+interested|i'm\s+interested|want\s+to\s+(?:join|take\s+admission|apply|enroll)|mujhe\s+admission\s+lena|admission\s+chahiye|join\s+karna\s+hai|apply\s+karna\s+hai|padhibaku\s+chahunchi|admission\s+nebi)\b/i.test(
      s,
    )
  ) {
    out.interested = true;
  }

  // Visit preferred day/time
  if (
    /\b(visit|come|aana|aaunga|aaungi|asibi)\b/i.test(s) &&
    /\b(tomorrow|kal|monday|tuesday|wednesday|thursday|friday|saturday|next\s+week|morning|afternoon|\d{1,2}\s*(?:am|pm|baje))\b/i.test(s)
  ) {
    out.visitWhen = s.slice(0, 80);
  }

  if (/\b(2026\s*[-–]\s*27|this\s+year|is\s+saal|ehi\s+barsa)\b/i.test(s)) {
    out.intakeYear = "2026-27";
  }

  return out;
}

function availableDeskKit(desk: Desk): KitItem[] {
  const out: KitItem[] = [];
  if (desk.brochureUrl.trim()) out.push("brochure");
  if (desk.catalogUrl.trim()) out.push("catalog");
  if (desk.eventsNote.trim()) out.push("events");
  return out;
}

function llmConfig() {
  const base = (process.env.LLM_BASE_URL || "https://generativelanguage.googleapis.com/v1beta/openai").replace(/\/$/, "");
  const sarvam = /sarvam\.ai/i.test(base);
  const gemini = /generativelanguage\.googleapis\.com/i.test(base);
  const key = sarvam
    ? process.env.SARVAM_API_KEY || process.env.LLM_API_KEY || ""
    : gemini
      ? process.env.GEMINI_API_KEY || process.env.LLM_API_KEY || ""
      : process.env.LLM_API_KEY || process.env.GEMINI_API_KEY || "";
  const model = process.env.LLM_MODEL || (sarvam ? "sarvam-105b-conversations" : gemini ? "gemini-2.5-flash" : "gpt-4o-mini");
  const headers: Record<string, string> = { "Content-Type": "application/json" };
  if (sarvam) headers["api-subscription-key"] = key;
  else headers.Authorization = `Bearer ${key}`;
  return { base, key: key.trim(), model, headers };
}

function buildKnowledgeContext(desk: Desk): string {
  const courses = desk.courses
    .map(
      (c) =>
        `- ${c.name}: Duration ${c.duration} | Seats: ${c.seats || "N/A"} | Intake: ${c.intake} | Eligibility: ${c.eligibility} | Info: ${c.description}`,
    )
    .join("\n");
  const articles = desk.articles
    .map((a) => `- [${a.category}] ${a.title}: ${a.body.replace(/\s+/g, " ").trim()}`)
    .join("\n");
  const kitAvailable = availableDeskKit(desk);
  return [
    `College: ${desk.collegeName}, ${desk.collegeCity} (Academic Session: ${desk.academicYear || "2026-27"})`,
    desk.collegeAddress?.trim() ? `Address: ${desk.collegeAddress.trim()}` : "Exact street address: Shared by counsellor when confirming a free campus visit (campus is in Bhubaneswar).",
    desk.collegeWebsite?.trim() ? `Website: ${desk.collegeWebsite.trim()}` : "",
    `Counselling & Calling Hours: ${desk.callingStart}:00 to ${desk.callingEnd}:00 IST (Campus visits: Monday–Friday, 9:00 AM to 5:00 PM, completely free, parents welcome).`,
    `Verified Fee Summary: ${feeSummary}`,
    `Verified Hostel Summary: ${desk.hostelSummary.trim() || "Hostel & mess details are shared by the counsellor."}`,
    desk.scholarshipNote?.trim() ? `Scholarships: ${desk.scholarshipNote.trim()} (Early-bird & merit scholarships confirmed from official sheet).` : "",
    desk.alumniStory?.trim() ? `Placements & Alumni: ${desk.alumniStory.trim()}` : "",
    desk.documentList?.trim() ? `Documents Required for Admission: ${desk.documentList.trim()}` : "",
    `Digital Kit Currently Uploaded on Desk: ${kitAvailable.length ? kitAvailable.join(", ") : "None uploaded yet (if student asks for brochure/catalog/events, let them know a counsellor will share the latest PDF directly on WhatsApp)."}`,
    `Courses Offered:\n${courses || "- Bachelor of Hotel Management (3 years)\n- Diploma in Hotel Management (1 year)"}`,
    `Additional Knowledge Base:\n${articles}`,
  ]
    .filter(Boolean)
    .join("\n");
}

function languageInstruction(mode: WhatsAppLangMode): string {
  switch (mode) {
    case "hi":
      return "Respond naturally in polite, conversational Hindi (Devanagari script).";
    case "hinglish":
      return "Respond naturally in warm, conversational Hinglish (Hindi written in Roman/English alphabet, the way Indian students chat on WhatsApp). Do NOT use Devanagari script.";
    case "or":
      return "Respond naturally in polite, conversational Odia (Odia script).";
    case "roman_or":
      return "Respond naturally in warm, conversational Roman Odia (Odia written in English alphabet, e.g. 'Namaskar! Xavier Hotel Management re...'). Do NOT switch to Hindi.";
    default:
      return "Respond naturally in warm, clear, conversational Indian English.";
  }
}

type LlmStructuredResult = {
  reply?: string;
  intent?: WhatsAppIntent;
  extracted?: {
    name?: string | null;
    city?: string | null;
    courseInterest?: string | null;
    studyLevel?: string | null;
    stream?: string | null;
    percentage?: number | null;
    interested?: boolean | null;
    visitWhen?: string | null;
  };
  offerKit?: boolean;
  requestVisit?: boolean;
  handover?: boolean;
};

export type LlmCaller = (messages: Array<{ role: "system" | "user" | "assistant"; content: string }>) => Promise<string>;

async function defaultLlmCaller(messages: Array<{ role: "system" | "user" | "assistant"; content: string }>): Promise<string> {
  const cfg = llmConfig();
  if (!cfg.key) return "";
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), 7500);
  try {
    const response = await fetch(`${cfg.base}/chat/completions`, {
      method: "POST",
      headers: cfg.headers,
      signal: controller.signal,
      body: JSON.stringify({
        model: cfg.model,
        temperature: 0.35,
        max_tokens: 380,
        response_format: { type: "json_object" },
        messages,
      }),
    });
    if (!response.ok) return "";
    const json = (await response.json()) as { choices?: Array<{ message?: { content?: string | null } }> };
    return (json.choices?.[0]?.message?.content || "").trim();
  } catch {
    return "";
  } finally {
    clearTimeout(timer);
  }
}

function parseLlmJson(raw: string): LlmStructuredResult | null {
  if (!raw) return null;
  const cleaned = raw
    .replace(/^```(?:json)?\s*/i, "")
    .replace(/\s*```$/i, "")
    .trim();
  const firstBrace = cleaned.indexOf("{");
  const lastBrace = cleaned.lastIndexOf("}");
  if (firstBrace === -1 || lastBrace <= firstBrace) return null;
  try {
    return JSON.parse(cleaned.slice(firstBrace, lastBrace + 1)) as LlmStructuredResult;
  } catch {
    return null;
  }
}

function stripRepeatedGreeting(reply: string, greeted: boolean): string {
  if (!greeted) return reply;
  let out = reply.trim();
  // Remove redundant full self-introductions on mid-conversation turns
  out = out.replace(
    /^(?:hi|hello|hey|namaste|namaskar)[!,.👋🙏\s]+(?:welcome\s+to\s+xavier\s+hotel\s+management[^.!?]*[.!?]\s*)?(?:i\s+am|i'm|main|mu)\s+[^.!?]*(?:muskan|ai\s+admission|admission\s+assistant|xavier\s+hotel\s+management)[^.!?]*[.!?]\s*/i,
    "",
  );
  out = out.replace(/^welcome\s+to\s+xavier\s+hotel\s+management[^.!?]*[.!?]\s*/i, "");
  return out.trim() || reply.trim();
}

function clampSingleQuestion(reply: string): string {
  const parts = reply.split("?");
  if (parts.length <= 2) return reply.trim();
  // Keep everything up to and including the first question mark if multiple questions were stacked
  return `${parts[0].trim()}?`;
}

function buildKnownProfileSummary(lead: WhatsAppLeadSnapshot | null | undefined, extracted: WhatsAppExtractedProfile): Record<string, unknown> {
  const realName =
    extracted.name ||
    (!isPlaceholderStudentName(lead?.name) ? cleanWhatsAppProfileName(lead?.name) || lead?.name : null);
  return {
    name: realName || null,
    courseInterest: extracted.courseInterest || lead?.courseInterest || null,
    studyLevel: extracted.studyLevel || lead?.studyLevel || (lead?.appearing ? "12-appearing" : null),
    stream: extracted.stream || lead?.stream || null,
    percentage: extracted.percentage ?? lead?.percentage ?? null,
    city: extracted.city || lead?.city || null,
    interested: extracted.interested ?? lead?.interested ?? null,
    intakeYear: extracted.intakeYear || lead?.intakeYear || null,
  };
}

function pickFollowUpQuestion(
  mode: WhatsAppLangMode,
  known: Record<string, unknown>,
  intent: WhatsAppIntent,
): string {
  if (intent === "closing" || intent === "not_interested" || intent === "human_counsellor") return "";
  if (!known.courseInterest) {
    if (mode === "hi") return "आप 3-साल के BHM डिग्री कोर्स या 1-साल के डिप्लोमा में किसके बारे में सोच रहे हैं?";
    if (mode === "hinglish") return "Aap 3-year BHM degree dekh rahe hain ya 1-year Diploma?";
    if (mode === "or") return "ଆପଣ 3-ବର୍ଷର BHM ଡିଗ୍ରୀ ନା 1-ବର୍ଷର ଡିପ୍ଲୋମା ବିଷୟରେ ଭାବୁଛନ୍ତି?";
    if (mode === "roman_or") return "Aapana 3-year BHM degree na 1-year Diploma pain interested achhanti?";
    return "Are you looking at the 3-year BHM degree or the 1-year Diploma?";
  }
  if (!known.studyLevel && known.percentage == null) {
    if (mode === "hi") return "क्या आपने 12वीं पास कर ली है या अभी परीक्षा दे रहे हैं?";
    if (mode === "hinglish") return "Aapne 12th complete kar li hai ya abhi appearing hain?";
    if (mode === "or") return "ଆପଣ ଦ୍ୱାଦଶ ପାସ୍ କରିସାରିଛନ୍ତି ନା ଏବେ ପରୀକ୍ଷା ଦେଉଛନ୍ତି?";
    if (mode === "roman_or") return "Aapana +2 pass karisarichhanti na ebe appearing achhanti?";
    return "Have you completed Class 12 or are you appearing this year?";
  }
  if (!known.name) {
    if (mode === "hi") return "वैसे आपका शुभ नाम क्या है?";
    if (mode === "hinglish") return "Waise aapka naam kya hai?";
    if (mode === "or") return "ଆପଣଙ୍କ ଶୁଭ ନାମ କଣ ଜାଣିପାରିବି କି?";
    if (mode === "roman_or") return "Aapananka naa kana janiparibi ki?";
    return "May I know your name so I can note your enquiry?";
  }
  return "";
}

function buildFallbackReply(input: {
  text: string;
  intent: WhatsAppIntent;
  mode: WhatsAppLangMode;
  desk: Desk;
  known: Record<string, unknown>;
  state: WhatsAppSessionState;
  kitToSend: KitItem[];
  missingKitItems: KitItem[];
  kitDeclinedNow: boolean;
  kitOfferedNow: boolean;
}): string {
  const { intent, mode, desk, known, state, kitToSend, missingKitItems, kitDeclinedNow, kitOfferedNow } = input;
  const firstName = typeof known.name === "string" && known.name ? known.name.split(/\s+/)[0] : "";
  const college = desk.collegeName || "Xavier Hotel Management";
  const city = desk.collegeCity || "Bhubaneswar";
  const s = input.text.trim();

  if (kitDeclinedNow) {
    if (mode === "hi") return "कोई बात नहीं! अगर कोर्स, फीस या कैंपस विजिट के बारे में कुछ और पूछना हो तो बेझिझक बताइए।";
    if (mode === "hinglish") return "Koi baat nahi! Agar course, fees ya campus visit ke baare mein kuch aur poochna ho toh zaroor bataiye.";
    if (mode === "or") return "କିଛି ଅସୁବିଧା ନାହିଁ! କୋର୍ସ, ଫି କିମ୍ବା କ୍ୟାମ୍ପସ ଭିଜିଟ ବିଷୟରେ ଆଉ କିଛି ଜାଣିବାକୁ ଚାହିଁଲେ ପଚାରନ୍ତୁ।";
    if (mode === "roman_or") return "Kichhi asubidha nahi! Course, fees kimba campus visit bisayare kichhi janibaku chahile pacharantu.";
    return "No problem at all! Feel free to ask if you have any other questions about courses, fees, or campus visits.";
  }

  if (intent === "brochure_request" || intent === "catalog_request" || intent === "events_request") {
    if (kitToSend.length > 0 && missingKitItems.length === 0) {
      const label = kitToSend.join(" & ");
      if (mode === "hi") return `जी बिल्कुल! मैंने ${label} आपके WhatsApp पर भेज दिया है 📄 देखकर कोई भी सवाल हो तो बताइए।`;
      if (mode === "hinglish") return `Bilkul! Maine ${label} aapke WhatsApp par share kar diya hai 📄 Koi bhi doubt ho toh pooch lijiye.`;
      if (mode === "or") return `ନିଶ୍ଚୟ! ମୁଁ ${label} ଆପଣଙ୍କ WhatsApp ରେ ପଠାଇ ଦେଇଛି 📄 କିଛି ପ୍ରଶ୍ନ ଥିଲେ କୁହନ୍ତୁ।`;
      if (mode === "roman_or") return `Nischaya! Mu ${label} aapananka WhatsApp re pathai deichhi 📄 Kichhi doubt thile kuhantu.`;
      return `Sure! I've just shared the ${label} here on WhatsApp 📄 Let me know if you'd like details on eligibility or fees.`;
    }
    if (kitToSend.length > 0 && missingKitItems.length > 0) {
      const sentLabel = kitToSend.join(", ");
      const missLabel = missingKitItems.join(", ");
      if (mode === "hinglish" || mode === "hi") {
        return `Maine ${sentLabel} bhej diya hai 📄 Latest ${missLabel} hamare counsellor aapko directly WhatsApp par share kar denge.`;
      }
      return `I've shared the ${sentLabel} with you 📄 Our counsellor will share the updated ${missLabel} directly with you shortly.`;
    }
    // Requested item is either already sent or not uploaded on Desk yet
    const requested = requestedKitItems(s);
    const alreadySent = requested.length > 0 && requested.every((k) => state.kitSent.includes(k));
    if (alreadySent) {
      if (mode === "hinglish" || mode === "hi") {
        return `Maine ${requested.join(", ")} upar chat mein pehle hi share kar diya hai 😊 Kuch aur jankari chahiye toh bataiye!`;
      }
      return `I've already shared the ${requested.join(", ")} earlier in our chat 😊 Let me know if you need any other details!`;
    }
    if (mode === "hi") {
      return `हमारी अपडेटेड ब्रोशर/कैटलॉग PDF अभी अपलोड हो रही है — मैंने नोट कर लिया है, हमारे एडमिशन काउंसलर इसे सीधे आपके WhatsApp पर भेज देंगे। 📄`;
    }
    if (mode === "hinglish") {
      return `Hamari updated PDF abhi desk par update ho rahi hai — maine aapka request note kar liya hai, hamare counsellor aapko directly WhatsApp par bhej denge 📄`;
    }
    if (mode === "or") {
      return `ଆମର ନୂଆ PDF ଏବେ ଅପଡେଟ୍ ହେଉଛି — ମୁଁ ନୋଟ୍ କରିନେଇଛି, ଆମ କାଉନସେଲର ସିଧା ଆପଣଙ୍କ WhatsApp ରେ ପଠାଇଦେବେ 📄`;
    }
    if (mode === "roman_or") {
      return `Amara updated PDF ebe prepare heuchhi — mu note karineichhi, amara counsellor sidha aapananka WhatsApp re pathaidebe 📄`;
    }
    return `Our updated digital PDF is currently being refreshed on the desk, so I've flagged this for our admission counsellor to share directly with you on WhatsApp 📄`;
  }

  if (intent === "human_counsellor") {
    if (mode === "hi") return `जी बिल्कुल${firstName ? ` ${firstName}` : ""}! मैंने आपकी रिक्वेस्ट हमारे एडमिशन काउंसलर को भेज दी है — वे कॉलिंग आवर्स (${desk.callingStart}:00–${desk.callingEnd}:00 IST) में आपसे संपर्क करेंगे। 😊`;
    if (mode === "hinglish") return `Bilkul${firstName ? ` ${firstName}` : ""}! Maine aapki request hamare admission counsellor ko forward kar di hai — woh (${desk.callingStart}:00 AM – ${desk.callingEnd - 12}:00 PM) ke beech aapse connect karenge 😊`;
    if (mode === "or") return `ନିଶ୍ଚୟ${firstName ? ` ${firstName}` : ""}! ମୁଁ ଆପଣଙ୍କ ଅନୁରୋଧ ଆମ ଆଡମିଶନ କାଉନସେଲରଙ୍କୁ ପଠାଇ ଦେଇଛି — ସେ ଶୀଘ୍ର ଆପଣଙ୍କ ସହ ଯୋଗାଯୋଗ କରିବେ 😊`;
    if (mode === "roman_or") return `Nischaya${firstName ? ` ${firstName}` : ""}! Mu aapananka request admission counsellor nku pathai deichhi — se sighra aapananka saha katha hebe 😊`;
    return `Of course${firstName ? `, ${firstName}` : ""}! I've handed your chat over to our admission counsellor — they'll reach out to you directly during counselling hours (${desk.callingStart}:00–${desk.callingEnd}:00 IST) 😊`;
  }

  if (intent === "not_interested") {
    if (mode === "hi") return "कोई बात नहीं, अपना समय देने के लिए धन्यवाद! भविष्य में कभी मदद चाहिए तो बेझिझक मैसेज कीजिएगा। शुभकामनाएँ! 🙏";
    if (mode === "hinglish") return "Koi baat nahi, batane ke liye shukriya! Future mein kabhi hotel management ke baare mein janna ho toh message kar sakte hain. All the best! 🙏";
    if (mode === "or") return "କିଛି ଅସୁବିଧା ନାହିଁ, ଜଣାଇଥିବାରୁ ଧନ୍ୟବାଦ! ଭବିଷ୍ୟତରେ କେବେ ସାହାଯ୍ୟ ଦରକାର ହେଲେ ମେସେଜ୍ କରିବେ। ଶୁଭକାମନା! 🙏";
    if (mode === "roman_or") return "Kichhi asubidha nahi, janaithibaru dhanyabad! Bhabisyatare kebe darkar hele message karibe. Subhakamana! 🙏";
    return "No problem at all — thank you for letting me know! Wishing you all the very best, and feel free to message anytime in the future. 🙏";
  }

  if (intent === "closing") {
    if (kitOfferedNow) {
      if (mode === "hinglish" || mode === "hi") return `Most welcome${firstName ? ` ${firstName}` : ""}! 😊 Jate-jate kya main aapko brochure ya upcoming events ki details WhatsApp par bhej doon?`;
      if (mode === "or" || mode === "roman_or") return `Dhanyabad${firstName ? ` ${firstName}` : ""}! 😊 Aapananka WhatsApp re brochure kimba events details pathaidebi ki?`;
      return `You're most welcome${firstName ? `, ${firstName}` : ""}! 😊 Before we wrap up, would you like me to share our brochure or upcoming event details here?`;
    }
    if (mode === "hi") return `आपका बहुत-बहुत स्वागत है${firstName ? ` ${firstName}` : ""}! कभी भी कोई सवाल हो तो यहाँ मैसेज कर सकते हैं। 😊`;
    if (mode === "hinglish") return `Most welcome${firstName ? ` ${firstName}` : ""}! 😊 Kabhi bhi koi aur sawal ho toh yahin WhatsApp par pooch sakte hain.`;
    if (mode === "or") return `ଆପଣଙ୍କୁ ଅନେକ ଧନ୍ୟବାଦ${firstName ? ` ${firstName}` : ""}! ଯେକୌଣସି ପ୍ରଶ୍ନ ଥିଲେ ଏଠାରେ ମେସେଜ୍ କରିପାରିବେ 😊`;
    if (mode === "roman_or") return `Aapananku aneka dhanyabad${firstName ? ` ${firstName}` : ""}! Kichhi bi prasna thile ethare message kariparibe 😊`;
    return `You're very welcome${firstName ? `, ${firstName}` : ""}! 😊 Feel free to message here anytime if more questions come up.`;
  }

  if (intent === "greeting") {
    if (!state.greeted && state.history.length === 0) {
      const session = desk.academicYear || "2026-27";
      if (mode === "hi") return `नमस्ते${firstName ? ` ${firstName}` : ""}! 👋 ${college} में आपका स्वागत है। मैं मुस्कान, ${session} सेशन के लिए आपकी एडमिशन असिस्टेंट हूँ — कोर्स, फीस या एडमिशन के बारे में मैं आपकी क्या मदद कर सकती हूँ?`;
      if (mode === "hinglish") return `Namaste${firstName ? ` ${firstName}` : ""}! 👋 ${college} mein aapka swagat hai. Main Muskan, ${session} session ke liye aapki admission assistant hoon — courses, fees ya admission ke baare mein kya janna chahenge?`;
      if (mode === "or") return `ନମସ୍କାର${firstName ? ` ${firstName}` : ""}! 👋 ${college} କୁ ସ୍ୱାଗତ। ମୁଁ ମୁସ୍କାନ, ${session} ସେସନ ପାଇଁ ଆପଣଙ୍କ ଆଡମିଶନ ଆସିଷ୍ଟାଣ୍ଟ — କୋର୍ସ, ଫି କିମ୍ବା ଆଡମିଶନ ବିଷୟରେ କଣ ଜାଣିବାକୁ ଚାହୁଁଛନ୍ତି?`;
      if (mode === "roman_or") return `Namaskar${firstName ? ` ${firstName}` : ""}! 👋 ${college} ku swagat. Mu Muskan, ${session} session pain aapananka admission assistant — course, fees kimba admission bisayare kana janibaku chahunchhanti?`;
      return `Hi${firstName ? ` ${firstName}` : ""}! 👋 Welcome to ${college}. I'm Muskan, your admission assistant for the ${session} session — how can I help you today with courses, fees, or admissions?`;
    }
    const courseCtx = typeof known.courseInterest === "string" ? known.courseInterest : "";
    if (mode === "hi") return `नमस्ते${firstName ? ` ${firstName}` : ""}! बताइए, ${courseCtx ? `${courseCtx} या ` : ""}एडमिशन के बारे में और क्या जानना चाहेंगे?`;
    if (mode === "hinglish") return `Hi${firstName ? ` ${firstName}` : ""}! Bataiye, ${courseCtx ? `${courseCtx} ya ` : ""}admission ke baare mein aur kya help kar sakti hoon?`;
    if (mode === "or") return `ନମସ୍କାର${firstName ? ` ${firstName}` : ""}! କୁହନ୍ତୁ, ଆଡମିଶନ ବିଷୟରେ ଆଉ କଣ ସାହାଯ୍ୟ କରିପାରିବି?`;
    if (mode === "roman_or") return `Namaskar${firstName ? ` ${firstName}` : ""}! Kuhantu, admission bisayare aau kana sahajya kariparibi?`;
    return `Hi again${firstName ? `, ${firstName}` : ""}! How can I help you further${courseCtx ? ` with ${courseCtx}` : " with your admission enquiry"}?`;
  }

  if (intent === "fee_enquiry") {
    if (mode === "hi") {
      return "ज़रूर! हमारे एडमिशन काउंसलर आपको पूरी फीस संरचना, पेमेंट विकल्प और एडमिशन प्रक्रिया के बारे में व्यक्तिगत रूप से कॉल करके मार्गदर्शन करेंगे। क्या मैं आपके लिए काउंसलर कॉलबैक अरेंज कर दूँ? कृपया अपना पसंदीदा दिन और समय बताएं।";
    }
    if (mode === "hinglish") {
      return "Bilkul! Hamare admission counsellor aapko complete fee structure, payment options aur admission process ke baare mein call karke personally guide karenge. Kya main aapke liye ek callback arrange kar doon? Aapko kis din aur time par call karna best rahega?";
    }
    if (mode === "or") {
      return "ନିଶ୍ଚୟ! ଆମର ଆଡମିଶନ କାଉନସେଲର ଆପଣଙ୍କୁ ସମ୍ପୂର୍ଣ୍ଣ ଫି, ପେମେଣ୍ଟ ବିକଳ୍ପ ଏବଂ ଆଡମିଶନ ପ୍ରକ୍ରିୟା ବିଷୟରେ କଲ୍ କରି ବ୍ୟକ୍ତିଗତ ଭାବେ ବୁଝାଇବେ। ମୁଁ ଆପଣଙ୍କ ପାଇଁ ଏକ କଲବ୍ୟାକ୍ ଆରେଞ୍ଜ କରିଦେବି କି? କେଉଁ ଦିନ ଓ ସମୟରେ କଲ୍ କଲେ ସୁବିଧା ହେବ?";
    }
    if (mode === "roman_or") {
      return "Nischaya! Amara admission counsellor aapananku complete fee structure, payment options au admission process bisayare call kari guide karibe. Mu aapananka pain callback arrange karidebi ki? Keun dina o samayare call kale subidha heba?";
    }
    return "Sure! Our admission counsellor will personally guide you with the complete fee structure, payment options, and current admission process. May I arrange a callback for you, and what date and time works best?";
  }

  if (intent === "eligibility_enquiry") {
    if (known.studyLevel === "9" || known.studyLevel === "10" || known.studyLevel === "11") {
      const lvl = String(known.studyLevel);
      if (lvl === "10") {
        if (mode === "hinglish" || mode === "hi") {
          return `10th ke baad aap Diploma in Hotel Management (60 seats) pursue kar sakte hain 😊 BHM (3 years) ke liye +2 with minimum 50% chahiye!`;
        }
        return `You can pursue the Diploma in Hotel Management (60 seats) after Class 10 😊 For the 3-year BHM, +2 with minimum 50% is required.`;
      }
      if (mode === "hinglish" || mode === "hi") {
        return `Diploma in Hotel Management 10th ya +2 ke baad kar sakte hain, aur BHM ke liye +2 (minimum 50%) chahiye 😊 Class ${lvl} ke baad aap apply kar sakte hain!`;
      }
      return `Diploma in Hotel Management can be pursued after 10th or +2, and BHM requires +2 with minimum 50% 😊`;
    }
    const q = pickFollowUpQuestion(mode, known, intent);
    if (mode === "hi") {
      return `योग्यता: BHM (3 साल) के लिए +2 में कम से कम 50%, Master of Hotel Management (2 साल) के लिए Graduation में 45%, Diploma 10वीं या +2 के बाद, और PG in Hotel Management (1.5 साल) के लिए Graduation चाहिए।${q ? ` ${q}` : ""}`;
    }
    if (mode === "hinglish") {
      return `Eligibility: BHM (3 years) — +2 with minimum 50%, Master of Hotel Management (2 years) — Graduation with minimum 45%, Diploma — 10th ya +2 ke baad, aur PG in Hotel Management (1.5 years) — Graduation.${q ? ` ${q}` : ""}`;
    }
    if (mode === "or") {
      return `ଯୋଗ୍ୟତା: BHM (3 ବର୍ଷ) — +2 ରେ ସର୍ବନିମ୍ନ 50%, Master of Hotel Management (2 ବର୍ଷ) — Graduation ରେ 45%, Diploma — 10th କିମ୍ବା +2 ପରେ, ଏବଂ PG in Hotel Management (1.5 ବର୍ଷ) — Graduation।${q ? ` ${q}` : ""}`;
    }
    if (mode === "roman_or") {
      return `Eligibility: BHM (3 years) — +2 re minimum 50%, Master of Hotel Management (2 years) — Graduation re 45%, Diploma — 10th kimba +2 pare, au PG in Hotel Management (1.5 years) — Graduation.${q ? ` ${q}` : ""}`;
    }
    return `Eligibility: BHM (3 years) requires +2 with minimum 50%, Master of Hotel Management (2 years) requires Graduation with minimum 45%, Diploma in Hotel Management can be pursued after 10th or +2, and PG in Hotel Management (1.5 years) requires Graduation.${q ? ` ${q}` : ""}`;
  }

  if (intent === "campus_visit") {
    if (mode === "hi") {
      return `${college} ${city} में स्थित है। आप माता-पिता के साथ सोमवार से शुक्रवार (सुबह 9 से शाम 5 बजे) मुफ्त कैंपस विजिट कर सकते हैं — क्या आप किसी खास दिन आना चाहेंगे?`;
    }
    if (mode === "hinglish") {
      return `${college} ${city} mein hai. Aap parents ke saath Monday se Friday (9 AM – 5 PM) free campus visit par aa sakte hain — kis din aana pasand karenge?`;
    }
    if (mode === "or") {
      return `${college} ${city} ରେ ଅବସ୍ଥିତ। ଆପଣ ସୋମବାର ରୁ ଶୁକ୍ରବାର (ସକାଳ 9 ରୁ ସନ୍ଧ୍ୟା 5) ମାଗଣା କ୍ୟାମ୍ପସ ଭିଜିଟ ପାଇଁ ଆସିପାରିବେ — କେଉଁ ଦିନ ଆସିବାକୁ ଚାହିଁବେ?`;
    }
    if (mode === "roman_or") {
      return `${college} ${city} re achhi. Aapana Monday ru Friday (9 AM – 5 PM) parents nka sahita free campus visit re asiparibe — keun dina asibaku chahibe?`;
    }
    return `${college} is located in ${city}, and we host free campus visits Monday to Friday (9:00 AM – 5:00 PM) where you and your parents can tour the labs and meet a counsellor. Would you like me to request a visit slot for you?`;
  }

  if (intent === "course_enquiry") {
    if (/hostel|mess|stay|accommodation|हॉस्टल|ହଷ୍ଟେଲ/i.test(s)) {
      const hostelInfo = desk.hostelSummary.trim() || "Separate hostels for boys and girls with meals and security.";
      const q = pickFollowUpQuestion(mode, known, intent);
      if (mode === "hinglish" || mode === "hi") {
        return `Haan, boys aur girls ke liye separate AC/Non-AC hostels hain jismein 24/7 security, hygienic food aur Wi-Fi milta hai (₹45,000/year food ke saath).${q ? ` ${q}` : ""}`;
      }
      if (mode === "or" || mode === "roman_or") {
        return `Haan, boys au girls pain alaga AC/Non-AC hostel subidha achhi — 24/7 security, khadya au Wi-Fi sahita.${q ? ` ${q}` : ""}`;
      }
      return `Yes! We have ${hostelInfo.charAt(0).toLowerCase()}${hostelInfo.slice(1)}${q ? ` ${q}` : ""}`;
    }
    if (/placement|job|career|cruise|salary|package|alumni|नौकरी|प्लेसमेंट|ପ୍ଲେସମେଣ୍ଟ|ଚାକିରି/i.test(s)) {
      const q = pickFollowUpQuestion(mode, known, intent);
      if (mode === "hinglish" || mode === "hi") {
        return `Hamare students leading hotels (Taj, Oberoi, Marriott, ITC) aur cruise lines mein kitchen, front office aur housekeeping roles mein place hote hain. Exact placement record hamare counsellor counselling mein dikhate hain.${q ? ` ${q}` : ""}`;
      }
      if (mode === "or" || mode === "roman_or") {
        return `Amara students Taj, Oberoi, Marriott, ITC bhali top hotels au cruise lines re placement panti (kitchen, front office ও housekeeping re).${q ? ` ${q}` : ""}`;
      }
      return `Our students build careers with leading hospitality brands like Taj, Oberoi, Marriott, ITC, and international cruise lines across culinary, front office, and housekeeping.${q ? ` ${q}` : ""}`;
    }
    const q = pickFollowUpQuestion(mode, known, intent);
    if (mode === "hi") {
      return `हम 2026-27 के लिए 4 कोर्स (कुल 210 सीटें) ऑफर करते हैं: BHM (3 साल, 60 सीटें), Master of Hotel Management (2 साल, 30 सीटें), Diploma (60 सीटें, 10वीं या +2 के बाद) और PG in Hotel Management (1.5 साल, 60 सीटें)।${q ? ` ${q}` : ""}`;
    }
    if (mode === "hinglish") {
      return `Hum 2026-27 mein 4 programmes (210 seats) offer karte hain: BHM (3 yrs, 60 seats), Master of Hotel Management (2 yrs, 30 seats), Diploma (60 seats, 10th/+2 ke baad), aur PG in Hotel Management (1.5 yrs, 60 seats).${q ? ` ${q}` : ""}`;
    }
    if (mode === "or") {
      return `ଆମେ 2026-27 ପାଇଁ 4ଟି କୋର୍ସ (ମୋଟ 210 ସିଟ୍) ଦେଉଛୁ: BHM (3 ବର୍ଷ, 60), Master of Hotel Management (2 ବର୍ଷ, 30), Diploma (60), ଓ PG in Hotel Management (1.5 ବର୍ଷ, 60)।${q ? ` ${q}` : ""}`;
    }
    if (mode === "roman_or") {
      return `Ame 2026-27 pain 4ti course (210 seats) offer karuchhu: BHM (3 yrs, 60), Master of Hotel Management (2 yrs, 30), Diploma (60), au PG in Hotel Management (1.5 yrs, 60).${q ? ` ${q}` : ""}`;
    }
    return `We offer four programmes (210 seats total) for 2026-27: BHM (3 years, 60 seats), Master of Hotel Management (2 years, 30 seats), Diploma in Hotel Management (60 seats, after 10th or +2), and PG in Hotel Management (1.5 years, 60 seats).${q ? ` ${q}` : ""}`;
  }

  if (intent === "admission_interest") {
    const q = pickFollowUpQuestion(mode, known, intent);
    const coursePart = typeof known.courseInterest === "string" ? ` for ${known.courseInterest}` : "";
    if (mode === "hi") {
      return `बहुत बढ़िया${firstName ? ` ${firstName}` : ""}! मैंने आपकी जानकारी नोट कर ली है।${q ? ` ${q}` : " क्या आप कैंपस विजिट या काउंसलर कॉल बुक करना चाहेंगे?"}`;
    }
    if (mode === "hinglish") {
      return `Bahut badhiya${firstName ? ` ${firstName}` : ""}! Maine aapki details${coursePart} note kar li hain.${q ? ` ${q}` : " Kya aap free campus visit ya counsellor call chahenge?"}`;
    }
    if (mode === "or") {
      return `ବହୁତ ଭଲ${firstName ? ` ${firstName}` : ""}! ମୁଁ ଆପଣଙ୍କ ବିବରଣୀ ନୋଟ୍ କରିନେଇଛି।${q ? ` ${q}` : " ଆପଣ ମାଗଣା କ୍ୟାମ୍ପସ ଭିଜିଟ ଚାହିଁବେ କି?"}`;
    }
    if (mode === "roman_or") {
      return `Bahut bhala${firstName ? ` ${firstName}` : ""}! Mu aapananka details note karineichhi.${q ? ` ${q}` : " Aapana free campus visit chahibe ki?"}`;
    }
    return `That's wonderful${firstName ? `, ${firstName}` : ""}! I've noted your details${coursePart}.${q ? ` ${q}` : " Would you like to schedule a free campus visit or have a counsellor call you?"}`;
  }

  // Casual / identity / general chat
  if (/\b(who\s+are\s+you|are\s+you\s+(?:a\s+)?(?:bot|ai|human|real)|tum\s+kaun|aap\s+kaun|kaun\s+bol|your\s+name|tama\s+naa)\b|आप कौन|तुम कौन|ଆପଣ କିଏ/i.test(s)) {
    if (mode === "hi") return `मैं मुस्कान हूँ, ${college} की एडमिशन असिस्टेंट 😊 मैं कोर्स, पात्रता, फीस और कैंपस विजिट से जुड़े आपके सवालों में तुरंत मदद कर सकती हूँ!`;
    if (mode === "hinglish") return `Main Muskan hoon, ${college} ki admission assistant 😊 Courses, eligibility, fees ya campus visit ke baare mein aap mujhse kuch bhi pooch sakte hain!`;
    if (mode === "or") return `ମୁଁ ମୁସ୍କାନ, ${college} ର ଆଡମିଶନ ଆସିଷ୍ଟାଣ୍ଟ 😊 କୋର୍ସ, ଫି କିମ୍ବା ଆଡମିଶନ ବିଷୟରେ ଆପଣ ମୋତେ ପଚାରିପାରିବେ!`;
    if (mode === "roman_or") return `Mu Muskan, ${college} ra admission assistant 😊 Course, fees kimba admission bisayare aapana mote pachariparibe!`;
    return `I'm Muskan, your admission assistant for ${college} 😊 I'm here to help you with courses, fees, eligibility, and campus visits — and I can connect you to a human counsellor anytime!`;
  }
  if (/\b(how\s+are\s+you|how\s+r\s+u|kaise\s+ho|kaisi\s+ho|kya\s+haal|kemiti\s+achha|kemiti\s+achhi)\b|कैसे हो|कैसी हो|କେମିତି ଅଛ/i.test(s)) {
    if (mode === "hi") return "मैं बिल्कुल ठीक हूँ, पूछने के लिए धन्यवाद! 😊 बताइए, आज एडमिशन या कोर्स के बारे में आपकी क्या मदद करूँ?";
    if (mode === "hinglish") return "Main bilkul badhiya hoon, poochne ke liye shukriya! 😊 Bataiye, courses ya admission ke baare mein kya janna chahenge?";
    if (mode === "or") return "ମୁଁ ବହୁତ ଭଲ ଅଛି, ପଚାରିଥିବାରୁ ଧନ୍ୟବାଦ! 😊 ଆଡମିଶନ କିମ୍ବା କୋର୍ସ ବିଷୟରେ କଣ ସାହାଯ୍ୟ କରିପାରିବି?";
    if (mode === "roman_or") return "Mu bahut bhala achhi, pacharithibaru dhanyabad! 😊 Course kimba admission bisayare kana sahajya kariparibi?";
    return "I'm doing great, thanks for asking! 😊 How can I help you today with courses or admissions at Xavier Hotel Management?";
  }

  if (mode === "hi") return `मैं ${college} के कोर्स (BHM, MHM, Diploma और PG in Hotel Management), पात्रता, फीस, हॉस्टल और कैंपस विजिट में आपकी मदद कर सकती हूँ — आप किस विषय में जानना चाहेंगे?`;
  if (mode === "hinglish") return `Main ${college} ke courses (BHM, MHM, Diploma & PG in Hotel Management), fees, hostel ya admission process mein aapki help kar sakti hoon — aap kya janna chahenge?`;
  if (mode === "or") return `ମୁଁ ${college} ର କୋର୍ସ, ଫି, ହଷ୍ଟେଲ ଏବଂ ଆଡମିଶନ ବିଷୟରେ ସାହାଯ୍ୟ କରିପାରିବି — ଆପଣ କଣ ଜାଣିବାକୁ ଚାହୁଁଛନ୍ତି?`;
  if (mode === "roman_or") return `Mu ${college} ra courses, fees, hostel au admission bisayare help kariparibi — aapana kana janibaku chahunchhanti?`;
  return `I'd be happy to help you with ${college}'s courses (BHM, MHM, Diploma & PG in Hotel Management), fees, hostel, placements, or a free campus visit — what would you like to explore?`;
}

function buildCrmSummaryNote(
  known: Record<string, unknown>,
  state: WhatsAppSessionState,
  lastIntent: WhatsAppIntent,
): string {
  const lines = [
    "WhatsApp counselling",
    `Name: ${known.name || "not shared yet"}`,
    `Course: ${known.courseInterest || "exploring"}`,
    `Qualification: ${
      known.studyLevel
        ? `${known.studyLevel}${known.percentage != null ? ` (${known.percentage}%)` : ""}`
        : known.percentage != null
          ? `${known.percentage}%`
          : "not shared yet"
    }${known.stream ? ` · ${known.stream}` : ""}`,
    `City: ${known.city || "not shared yet"}`,
    `Interest: ${known.interested === true ? "Interested" : known.interested === false ? "Not interested" : "Enquiring"}`,
    `Kit sent: ${state.kitSent.length ? state.kitSent.join(", ") : "none"}`,
    `Last intent: ${lastIntent}${state.humanHandover ? " (Human handover active)" : ""}`,
  ];
  const recent = state.history.slice(-4).map((h) => `${h.role === "user" ? "Student" : "AI"}: ${h.content}`);
  if (recent.length) {
    lines.push("Recent chat:\n" + recent.join("\n"));
  }
  return lines.join("\n");
}

export async function runWhatsAppTurn(
  input: WhatsAppTurnInput,
  deps?: { desk?: Desk; llm?: LlmCaller },
): Promise<WhatsAppTurnOutput> {
  const text = String(input.text || input.button || "").trim();
  const state = emptyWhatsAppState(input.state);
  const lead = input.lead || null;
  const nowIso = new Date().toISOString();

  if (isProtectedDemoLead(lead)) {
    return {
      reply: "",
      intent: "casual",
      langMode: state.langMode || "hinglish",
      optOut: false,
      paused: true,
      protectedLead: true,
      markNotInterested: false,
      kitToSend: [],
      missingKitItems: [],
      kitOfferedNow: false,
      kitDeclinedNow: false,
      requestVisit: { requested: false, when: null },
      requestCallback: { requested: false, when: null, reason: null },
      handover: { requested: false, reason: null },
      leadPatch: {},
      nextState: state,
      summaryNote: "",
    };
  }

  const langMode = detectWhatsAppLanguage(text, state.langMode, lead?.language);
  state.langMode = langMode;
  state.lastInboundAt = nowIso;

  if (!text || isWhatsAppOptOut(text)) {
    return {
      reply: "",
      intent: "closing",
      langMode,
      optOut: Boolean(text && isWhatsAppOptOut(text)),
      paused: false,
      protectedLead: false,
      markNotInterested: false,
      kitToSend: [],
      missingKitItems: [],
      kitOfferedNow: false,
      kitDeclinedNow: false,
      requestVisit: { requested: false, when: null },
      requestCallback: { requested: false, when: null, reason: null },
      handover: { requested: false, reason: null },
      leadPatch: text && isWhatsAppOptOut(text) ? { consent: false } : {},
      nextState: state,
      summaryNote: "",
    };
  }

  // Respect human counsellor takeover pause
  if (state.humanHandover || lead?.status === "TRANSFERRED") {
    const pausedHistory = [...state.history, { role: "user" as const, content: text, at: nowIso }].slice(-16);
    const nextState: WhatsAppSessionState = { ...state, humanHandover: true, history: pausedHistory };
    const known = buildKnownProfileSummary(lead, extractWhatsAppEntities(text));
    return {
      reply: "",
      intent: "human_counsellor",
      langMode,
      optOut: false,
      paused: true,
      protectedLead: false,
      markNotInterested: false,
      kitToSend: [],
      missingKitItems: [],
      kitOfferedNow: false,
      kitDeclinedNow: false,
      requestVisit: { requested: false, when: null },
      requestCallback: { requested: false, when: null, reason: null },
      handover: { requested: false, reason: null },
      leadPatch: {},
      nextState,
      summaryNote: buildCrmSummaryNote(known, nextState, "human_counsellor"),
    };
  }

  const desk = deps?.desk || (await loadDesk());
  const courseNames = desk.courses.map((c) => c.name);
  const ruleIntent = detectWhatsAppIntent(text, state);
  const ruleEntities = extractWhatsAppEntities(text, courseNames);
  const directFee = ruleIntent !== "not_interested" && ruleIntent !== "human_counsellor" && courseFeeQuestion(text);
  const coursesAsked = mentionedCourses(text);
  if (coursesAsked.length === 1 && ["MHM", "PG Diploma"].includes(coursesAsked[0].code)) {
    ruleEntities.courseInterest = coursesAsked[0].name;
  }
  if (coursesAsked.length > 1) delete ruleEntities.courseInterest;

  // Check kit request / kit offer acceptance / kit decline deterministically
  const availableKit = availableDeskKit(desk);
  const explicitKit = requestedKitItems(text);
  const negatedKit = /\b(no|nahi|nehi|nai|don'?t|mat)\b/i.test(text) && explicitKit.length > 0;
  let kitDeclinedNow = false;
  let wantedKit: KitItem[] = [];

  if (state.kitOffered && !state.kitAnswered) {
    if (isNegative(text) || negatedKit) {
      kitDeclinedNow = true;
      state.kitAnswered = true;
      state.kitDeclined = true;
    } else if (!negatedKit && explicitKit.length > 0) {
      wantedKit = explicitKit;
      state.kitAnswered = true;
    } else if (isAffirmative(text) && text.split(/\s+/).length <= 5) {
      wantedKit = availableKit.length > 0 ? [...availableKit] : ["brochure", "catalog", "events"];
      state.kitAnswered = true;
    }
  } else if (!negatedKit && explicitKit.length > 0 && ruleIntent !== "not_interested") {
    wantedKit = explicitKit;
  }

  const asksResend = /\b(again|resend|once\s+more|dubara|phir\s+se|au\s+thare)\b/i.test(text);
  const kitToSend = wantedKit.filter(
    (item) => availableKit.includes(item) && (asksResend || !state.kitSent.includes(item)),
  );
  const missingKitItems = wantedKit.filter((item) => !availableKit.includes(item));

  const verifiedFeeNumbers = extractNumbersFromText(desk.feeSummary);
  const priorKnown = buildKnownProfileSummary(lead, ruleEntities);

  const callLlm = deps?.llm || defaultLlmCaller;
  const systemPrompt = [
    `You are Muskan, the warm, intelligent, natural admission assistant on WhatsApp for ${desk.collegeName} (Session ${desk.academicYear || "2026-27"}).`,
    `IDENTITY RULES: Introduce yourself as Muskan, the admission assistant for ${desk.collegeName} for the ${desk.academicYear || "2026-27"} session ONLY on the first greeting or when asked who you are. Do NOT say "AI admission assistant" or "our AI", and do NOT mention "Bhubaneswar" or the city name in your welcome greeting.`,
    `LANGUAGE RULE: ${languageInstruction(langMode)} Handle spelling mistakes, informal WhatsApp abbreviations, and mixed language naturally.`,
    `MEMORY & NO-REPETITION RULES:`,
    `- Session already greeted: ${state.greeted || state.history.length > 0 ? "YES (DO NOT introduce yourself again or say 'Welcome to Xavier...' again, even if the student says Hi/Hello!)" : "NO (give a warm, concise 1-2 sentence welcome introducing yourself as Muskan without mentioning the city name, plus a helpful prompt)."}`,
    `- Known student profile (NEVER ask again for any field that is non-null here): ${JSON.stringify(priorKnown)}`,
    `- Kit already sent: ${state.kitSent.length ? state.kitSent.join(", ") : "none"} | Kit being sent right now: ${kitToSend.length ? kitToSend.join(", ") : "none"} | Missing/unuploaded kit items requested: ${missingKitItems.length ? missingKitItems.join(", ") : "none"}.`,
    `CONVERSATION STYLE:`,
    `- Sound like a genuinely helpful, smart admission counsellor chatting on WhatsApp — NEVER robotic, NEVER scripted, NEVER a forced questionnaire.`,
    `- Answer the student's actual question directly FIRST.`,
    `- Ask AT MOST ONE gentle, relevant follow-up question ONLY when it naturally helps move counselling forward. On casual chat, closings, or clear answers, you don't even need a question.`,
    `- Keep replies concise: 1 to 3 short sentences (under 320 characters). Plain text, 0 or 1 natural emoji.`,
    `- Course prices are handled by the verified fee response. Never invent amounts. When a student asks about unlisted charges or Scholarships, inform them that our admission counsellor will personally call to guide them with the complete fee structure, payment options, and admission process, and ask for their consent and preferred date & time for a callback.`,
    `- NEVER invent fees, salary figures, exact street addresses, university affiliation, or URLs. Use ONLY the verified Knowledge Base below. If a detail is not in the Knowledge Base, explain naturally and offer to have our human counsellor confirm it.`,
    `- Rejecting a brochure/catalog or saying "No" to an offer is NOT admission rejection (intent should be "casual", NOT "not_interested"). Use "not_interested" ONLY when the student explicitly says they do not want admission/courses.`,
    `VERIFIED KNOWLEDGE BASE:\n${buildKnowledgeContext(desk)}`,
    `OUTPUT FORMAT: Return strictly a valid JSON object with keys:`,
    `{"reply":"string","intent":"greeting|casual|course_enquiry|fee_enquiry|admission_interest|eligibility_enquiry|campus_visit|brochure_request|catalog_request|events_request|human_counsellor|not_interested|closing","extracted":{"name":null,"city":null,"courseInterest":null,"studyLevel":null,"stream":null,"percentage":null,"interested":null,"visitWhen":null},"offerKit":false,"requestVisit":false,"handover":false}`,
  ].join("\n");

  const llmMessages: Array<{ role: "system" | "user" | "assistant"; content: string }> = [
    { role: "system", content: systemPrompt },
    ...state.history.slice(-12).map((turn) => ({ role: turn.role, content: turn.content })),
    { role: "user", content: text },
  ];

  let parsed: LlmStructuredResult | null = null;
  // Skip LLM call only when deterministic safety overrides require exact handling
  if (!directFee && !kitDeclinedNow && ruleIntent !== "not_interested" && ruleIntent !== "human_counsellor") {
    const raw = await callLlm(llmMessages);
    parsed = parseLlmJson(raw);
  }

  // Merge intent safely (never let LLM misclassify a kit decline or casual "no" as not_interested)
  const validIntents = new Set<WhatsAppIntent>([
    "greeting",
    "casual",
    "course_enquiry",
    "fee_enquiry",
    "admission_interest",
    "eligibility_enquiry",
    "campus_visit",
    "brochure_request",
    "catalog_request",
    "events_request",
    "human_counsellor",
    "not_interested",
    "closing",
  ]);
  let finalIntent: WhatsAppIntent =
    parsed?.intent && validIntents.has(parsed.intent) ? parsed.intent : ruleIntent;
  if (finalIntent === "not_interested" && !isExplicitAdmissionRejection(text)) {
    finalIntent = kitDeclinedNow ? "casual" : ruleIntent === "not_interested" ? "casual" : ruleIntent;
  }
  if (ruleIntent === "human_counsellor" || parsed?.handover === true) {
    finalIntent = "human_counsellor";
  }
  if (ruleIntent === "not_interested") {
    finalIntent = "not_interested";
  }
  if (wantedKit.length > 0) {
    finalIntent = wantedKit.includes("brochure")
      ? "brochure_request"
      : wantedKit.includes("catalog")
        ? "catalog_request"
        : "events_request";
  }

  if (directFee) finalIntent = "fee_enquiry";

  // Merge extracted student profile safely
  const mergedEntities: WhatsAppExtractedProfile = { ...ruleEntities };
  if (parsed?.extracted) {
    if (!mergedEntities.city && typeof parsed.extracted.city === "string" && parsed.extracted.city.trim()) {
      mergedEntities.city = parsed.extracted.city.trim().slice(0, 48);
    }
    if (!mergedEntities.courseInterest && typeof parsed.extracted.courseInterest === "string") {
      const c = parsed.extracted.courseInterest;
      if (/\bp\.?\s*g\.?\b|post[\s-]*graduate/i.test(c)) mergedEntities.courseInterest = courseNames.find((n) => /\bp\.?\s*g\.?\b|post[\s-]*graduate/i.test(n)) || "PG in Hotel Management";
      else if (/master|mhm/i.test(c)) mergedEntities.courseInterest = courseNames.find((n) => /master/i.test(n)) || "Master of Hotel Management";
      else if (/diploma/i.test(c)) mergedEntities.courseInterest = courseNames.find((n) => /diploma/i.test(n) && !/\bp\.?\s*g\.?\b/i.test(n)) || "Diploma in Hotel Management";
      else if (/bachelor|bhm/i.test(c)) mergedEntities.courseInterest = courseNames.find((n) => /bachelor/i.test(n)) || "Bachelor of Hotel Management";
    }
    if (!mergedEntities.studyLevel && typeof parsed.extracted.studyLevel === "string") {
      const sl = parsed.extracted.studyLevel;
      if (sl === "9" || sl === "10" || sl === "11" || sl === "12-appearing" || sl === "12-pass") {
        mergedEntities.studyLevel = sl;
      }
    }
    if (!mergedEntities.stream && typeof parsed.extracted.stream === "string" && parsed.extracted.stream.trim()) {
      mergedEntities.stream = parsed.extracted.stream.trim().slice(0, 24);
    }
    if (mergedEntities.percentage == null && typeof parsed.extracted.percentage === "number" && parsed.extracted.percentage >= 30 && parsed.extracted.percentage <= 100) {
      mergedEntities.percentage = parsed.extracted.percentage;
    }
    if (mergedEntities.interested == null && typeof parsed.extracted.interested === "boolean") {
      if (parsed.extracted.interested === true || isExplicitAdmissionRejection(text)) {
        mergedEntities.interested = parsed.extracted.interested;
      }
    }
    if (!mergedEntities.visitWhen && typeof parsed.extracted.visitWhen === "string" && parsed.extracted.visitWhen.trim()) {
      mergedEntities.visitWhen = parsed.extracted.visitWhen.trim().slice(0, 80);
    }
  }

  const known = buildKnownProfileSummary(lead, mergedEntities);
  const meaningfulTurn = ["course_enquiry", "fee_enquiry", "eligibility_enquiry", "admission_interest", "campus_visit"].includes(finalIntent);
  const nextCounsellingTurns = (state.counsellingTurns || 0) + (meaningfulTurn ? 1 : 0);

  // Decide whether to naturally offer available kit items during wrap-up or after meaningful counselling
  const canProactivelyOfferKit =
    availableKit.length > 0 &&
    !state.kitOffered &&
    !state.kitDeclined &&
    kitToSend.length === 0 &&
    availableKit.some((k) => !state.kitSent.includes(k)) &&
    ((finalIntent === "closing" && nextCounsellingTurns >= 1) || (meaningfulTurn && nextCounsellingTurns >= 3 && known.interested === true));

  const kitOfferedNow = Boolean(canProactivelyOfferKit || (parsed?.offerKit && availableKit.length > 0 && !state.kitOffered));

  const paymentContext = finalIntent === "fee_enquiry" || /\b(pay|payment|upi|razorpay|online\s+fee|link)\b/i.test(text);

  const callbackTimeMatch = text.match(
    /\b((?:today|tomorrow|kal|aaj|monday|tuesday|wednesday|thursday|friday|saturday|sunday)(?:\s+(?:morning|afternoon|evening|subah|dopahar|shaam|sham|\d{1,2}(?::\d{2})?\s*(?:am|pm)?))?|\d{1,2}(?::\d{2})?\s*(?:am|pm)|morning|afternoon|evening|subah|shaam|anytime)\b/i,
  )?.[1]?.trim() || null;
  const callbackDeclinedNow = Boolean(
    !directFee && state.awaitingCallbackConsent &&
      /^(no|nahi|nope|not\s+now|don'?t\s+call|mat\s+karo|ନାଇଁ|ନା|नहीं)$/i.test(text.trim()),
  );
  const callbackAcceptedNow = Boolean(
    !directFee && state.awaitingCallbackConsent &&
      !callbackDeclinedNow &&
      (/\b(yes|yeah|yep|ok|okay|sure|please|haan|han|kar\s+do|karo|call\s+me|arrange|ହଁ|हाँ|हां|ठीक)\b/i.test(text) ||
        Boolean(callbackTimeMatch)),
  );

  let reply = "";
  if (directFee) {
    reply = feeAnswer(text, langMode, false, lead?.courseInterest);
  } else if (callbackAcceptedNow) {
    const whenText = callbackTimeMatch || "at your preferred time";
    if (langMode === "hi") {
      reply = `बहुत बढ़िया! मैंने आपका अनुरोध नोट कर लिया है। हमारे एडमिशन काउंसलर आपको ${whenText} कॉल करके फीस और आगे की प्रक्रिया बताएंगे।`;
    } else if (langMode === "hinglish") {
      reply = `Great! Maine aapka request note kar liya hai. Hamare admission counsellor aapko ${whenText} call karke fee details aur next steps share karenge.`;
    } else if (langMode === "or") {
      reply = `ବହୁତ ଭଲ! ମୁଁ ଆପଣଙ୍କ ଅନୁରୋଧ ନୋଟ୍ କରିନେଇଛି। ଆମର ଆଡମିଶନ କାଉନସେଲର ${whenText} ରେ କଲ୍ କରି ଫି ଓ ପରବର୍ତ୍ତୀ ପଦକ୍ଷେପ ଜଣାଇବେ।`;
    } else if (langMode === "roman_or") {
      reply = `Bahut bhala! Mu aapananka request note karineichhi. Amara admission counsellor ${whenText} re call kari fee details o next steps janaibe.`;
    } else {
      reply = `Great! I have noted your request. Our admission counsellor will call you ${whenText} to share the fee details and next steps.`;
    }
  } else if (parsed?.reply && parsed.reply.trim()) {
    const alreadyGreeted = state.greeted || state.history.length > 0;
    let candidate = stripRepeatedGreeting(parsed.reply, alreadyGreeted);
    candidate = clampSingleQuestion(candidate);
    candidate = guardWhatsAppText(candidate, {
      allowVerifiedFees: finalIntent !== "fee_enquiry",
      verifiedNumbers: verifiedFeeNumbers,
      paymentContext,
    });
    // Reject generic legacy fallback if LLM ever echoed it
    if (!/^a counsellor will confirm this\.?$/i.test(candidate)) {
      reply = candidate;
    }
  }

  if (!reply) {
    reply = buildFallbackReply({
      text,
      intent: finalIntent,
      mode: langMode,
      desk,
      known,
      state,
      kitToSend,
      missingKitItems,
      kitDeclinedNow,
      kitOfferedNow,
    });
    reply = guardWhatsAppText(reply, {
      allowVerifiedFees: finalIntent !== "fee_enquiry",
      verifiedNumbers: verifiedFeeNumbers,
      paymentContext,
    });
  }

  // Update kit & session state
  const updatedKitSent = [...new Set([...state.kitSent, ...kitToSend])];
  const handoverRequested = finalIntent === "human_counsellor" && !callbackAcceptedNow;
  const visitRequested =
    finalIntent === "campus_visit" &&
    (Boolean(mergedEntities.visitWhen) ||
      Boolean(parsed?.requestVisit) ||
      /\b(book|schedule|want\s+to\s+visit|aana\s+hai|visit\s+karna|asibi)\b/i.test(text));

  const updatedQuestions = [...(state.questionsAsked || [])];
  if (meaningfulTurn || text.includes("?")) {
    updatedQuestions.push(text.slice(0, 120));
  }

  const nextHistory: WhatsAppHistoryTurn[] = [
    ...state.history,
    { role: "user" as const, content: text, at: nowIso },
    ...(reply ? [{ role: "assistant" as const, content: reply, at: nowIso }] : []),
  ].slice(-16);

  const nextState: WhatsAppSessionState = {
    ...state,
    history: nextHistory,
    greeted: true,
    langMode,
    kitOffered: state.kitOffered || kitOfferedNow,
    kitAnswered: state.kitAnswered || kitToSend.length > 0 || kitDeclinedNow,
    kitSent: updatedKitSent,
    kitDeclined: state.kitDeclined || kitDeclinedNow,
    humanHandover: state.humanHandover || handoverRequested,
    handoverAt: handoverRequested ? nowIso : state.handoverAt ?? null,
    awaitingCallbackConsent: directFee || callbackAcceptedNow || callbackDeclinedNow ? false : finalIntent === "fee_enquiry" ? true : Boolean(state.awaitingCallbackConsent),
    pendingCallbackTopic: directFee || callbackAcceptedNow || callbackDeclinedNow ? null : finalIntent === "fee_enquiry" ? "fee_enquiry" : state.pendingCallbackTopic ?? null,
    lastInboundAt: nowIso,
    questionsAsked: updatedQuestions.slice(-12),
    counsellingTurns: nextCounsellingTurns,
  };

  // Build conservative CRM leadPatch (NEVER mark every inbound message HOT!)
  const leadPatch: Record<string, string | number | boolean> = {
    language: langModeToDbEnum(langMode),
  };

  if (mergedEntities.name && (isPlaceholderStudentName(lead?.name) || mergedEntities.name !== lead?.name)) {
    leadPatch.name = mergedEntities.name;
  }

  if (mergedEntities.city) leadPatch.city = mergedEntities.city;
  if (mergedEntities.courseInterest) leadPatch.courseInterest = mergedEntities.courseInterest;
  if (mergedEntities.studyLevel) leadPatch.studyLevel = mergedEntities.studyLevel;
  if (mergedEntities.stream) leadPatch.stream = mergedEntities.stream;
  if (mergedEntities.percentage != null) leadPatch.percentage = mergedEntities.percentage;
  if (typeof mergedEntities.appearing === "boolean") leadPatch.appearing = mergedEntities.appearing;
  if (mergedEntities.intakeYear) leadPatch.intakeYear = mergedEntities.intakeYear;
  if (mergedEntities.visitWhen) leadPatch.bestTime = mergedEntities.visitWhen;

  const currentStatus = String(lead?.status || "NEW");
  const currentScore = String(lead?.score || "UNQUALIFIED");
  const terminalProtected = currentStatus === "ENROLLED" || currentStatus === "CLOSED";

  if (callbackAcceptedNow) {
    leadPatch.callbackOk = true;
    leadPatch.interested = true;
    if (callbackTimeMatch) leadPatch.bestTime = callbackTimeMatch;
    if (!terminalProtected && currentStatus !== "TRANSFERRED") {
      leadPatch.status = "INTERESTED";
    }
  }

  if (finalIntent === "not_interested") {
    leadPatch.interested = false;
    if (!terminalProtected) {
      leadPatch.status = "NOT_INTERESTED";
      leadPatch.score = "COLD";
    }
  } else if (handoverRequested) {
    if (!terminalProtected) {
      leadPatch.status = "TRANSFERRED";
      if (currentScore === "UNQUALIFIED") leadPatch.score = "WARM";
    }
  } else if (!terminalProtected && currentStatus !== "TRANSFERRED") {
    const showsGenuineInterest =
      mergedEntities.interested === true ||
      finalIntent === "admission_interest" ||
      visitRequested ||
      (meaningfulTurn && nextCounsellingTurns >= 2);

    const effectiveCourse = String(mergedEntities.courseInterest || lead?.courseInterest || "");
    const effectiveStudy = String(mergedEntities.studyLevel || lead?.studyLevel || "");
    const effectivePct = mergedEntities.percentage ?? lead?.percentage ?? null;
    const effectiveAppearing = mergedEntities.appearing ?? lead?.appearing ?? false;
    const eligibleTwelfth =
      effectiveStudy === "12-pass" ||
      effectiveStudy === "12-appearing" ||
      effectiveAppearing === true ||
      (typeof effectivePct === "number" && effectivePct >= 45);
    const earlyStudent = effectiveStudy === "9" || effectiveStudy === "10" || effectiveStudy === "11";

    // HOT requires strong multi-signal readiness: explicit interest/visit + course chosen + 12th eligibility confirmed
    const qualifiesHot =
      !earlyStudent &&
      Boolean(effectiveCourse) &&
      eligibleTwelfth &&
      (mergedEntities.interested === true || finalIntent === "admission_interest") &&
      (visitRequested || Boolean(mergedEntities.visitWhen) || nextCounsellingTurns >= 2);

    if (mergedEntities.interested === true || finalIntent === "admission_interest") {
      leadPatch.interested = true;
    }

    if (earlyStudent) {
      if (currentStatus === "NEW") leadPatch.status = "CONTACTED";
      if (currentScore === "UNQUALIFIED") leadPatch.score = "COLD";
    } else if (qualifiesHot) {
      leadPatch.interested = true;
      leadPatch.status = "INTERESTED";
      leadPatch.score = "HOT";
    } else if (showsGenuineInterest) {
      leadPatch.status = "INTERESTED";
      if (currentScore !== "HOT") leadPatch.score = "WARM";
    } else if (currentStatus === "NEW") {
      leadPatch.status = "CONTACTED";
    }
  }

  return {
    reply,
    intent: finalIntent,
    langMode,
    optOut: false,
    paused: false,
    protectedLead: false,
    markNotInterested: finalIntent === "not_interested",
    kitToSend,
    missingKitItems,
    kitOfferedNow,
    kitDeclinedNow,
    requestVisit: { requested: visitRequested, when: mergedEntities.visitWhen || null },
    requestCallback: {
      requested: callbackAcceptedNow,
      when: callbackAcceptedNow ? callbackTimeMatch || "preferred time" : null,
      reason: callbackAcceptedNow
        ? `Fee/scholarship counsellor callback requested on WhatsApp${callbackTimeMatch ? ` (${callbackTimeMatch})` : ""}`
        : null,
    },
    handover: {
      requested: handoverRequested,
      reason: handoverRequested ? `Student requested human counsellor on WhatsApp: "${text.slice(0, 120)}"` : null,
    },
    leadPatch,
    nextState,
    summaryNote: buildCrmSummaryNote(known, nextState, finalIntent),
  };
}

/** Backwards-compatible helper used by legacy callers/endpoints. */
export async function answerForWhatsApp(text: string, language: Lang | "auto" = "en"): Promise<string> {
  const spoken = text.trim();
  if (!spoken || isWhatsAppOptOut(spoken)) return "";
  const initialMode: WhatsAppLangMode =
    language === "auto" ? "hinglish" : spokenLanguage(language) === "or" ? "or" : spokenLanguage(language) === "hi" ? "hi" : "en";
  const result = await runWhatsAppTurn({
    text: spoken,
    lead: { language: langModeToDbEnum(initialMode) },
    state: { greeted: false, langMode: initialMode },
  });
  return result.reply;
}

