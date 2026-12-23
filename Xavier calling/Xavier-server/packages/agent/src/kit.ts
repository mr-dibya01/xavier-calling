import { isFarewell, isGreetingOnly, isNo, isNotInterested, isYes } from "./conversation";
import { spokenLanguage, type Lang } from "./languages";

export type KitItem = "events" | "brochure" | "catalog";

export type KitChoice = {
  decline: boolean;
  items: KitItem[];
};

const ALL: KitItem[] = ["events", "brochure", "catalog"];

function mentions(text: string, item: KitItem) {
  if (item === "brochure") return /brochure|broucher|brouchure|prospectus/i.test(text);
  if (item === "catalog") return /catalog|catalogue/i.test(text);
  return /\bevents?\b|open day|seminar/i.test(text);
}

export function namedKitItems(text: string): KitItem[] {
  return ALL.filter((item) => mentions(text, item));
}

export function showsInterest(text: string) {
  if (isNotInterested(text)) return false;
  return /\binterested\b|interest\s+(hai|hain)|admission\s+(lena|leni|chahiye|karna|chahta|chahti|karunga|karungi)|course\s+(lena|leni|chahiye|karna)|join\s+kar|padhna\s+(hai|chahta|chahti)|hotel\s+management\s+(karna|padhna|join)|apply\s+kar/i.test(text)
    || (isYes(text) && /admission|course|join|padh|hotel|college|campus/i.test(text));
}

export function isWrapUp(text: string) {
  const spoken = text.trim();
  if (!spoken || isGreetingOnly(spoken)) return false;
  if (isFarewell(spoken)) return true;
  return /^bas[.!]?\s*$/i.test(spoken) || /\b(itna hi|bas itna|bus karo)\b/i.test(spoken);
}

/** Answer to the kit question. A bare yes is all three. Named files win over a plain yes. */
export function kitReply(text: string): KitChoice | null {
  const spoken = text.trim();
  if (!spoken || isNotInterested(spoken)) return null;
  const named = namedKitItems(spoken);
  if (named.length && !isNo(spoken)) return { decline: false, items: named };
  if (isNo(spoken)) return { decline: true, items: [] };
  if (isYes(spoken) || /\b(sab|sabkuch|everything|all three|all of them|bhej do)\b/i.test(spoken)) {
    return { decline: false, items: [...ALL] };
  }
  return null;
}

export function kitOfferLine(language: Lang | "auto") {
  const spoken = spokenLanguage(language);
  if (spoken === "hi") return "Kya main aapke WhatsApp par events, brochure, aur catalog bhej doon?";
  if (spoken === "or") return "Events, brochure, au catalog aapanka WhatsApp ku pathibi ki?";
  return "Shall I send the events, brochure, and catalog on your WhatsApp?";
}

export function kitHelloLine(language: Lang | "auto") {
  const spoken = spokenLanguage(language);
  if (spoken === "hi") return "Namaste. Xavier Hotel Management se baat ho rahi hai. Kya aap admission mein interested hain?";
  if (spoken === "or") return "Namaskar. Xavier Hotel Management ru katha heuchhi. Admission pain aapana interested ki?";
  return "Namaste. This is Xavier Hotel Management. Are you interested in admission?";
}

export function kitCloseLine(language: Lang | "auto") {
  const spoken = spokenLanguage(language);
  if (spoken === "hi") return "Theek hai. Main aapko aur message nahi karungi. Aapka din achha rahe.";
  if (spoken === "or") return "Thik achhi. Mu aapanku aau message karibi nahi. Aapanka dina bhala rahu.";
  return "Okay. I will not message you again. Have a good day.";
}

export function kitDeclineLine(language: Lang | "auto") {
  const spoken = spokenLanguage(language);
  if (spoken === "hi") return "Theek hai. Main events, brochure, ya catalog nahi bhejungi.";
  if (spoken === "or") return "Thik achhi. Mu events, brochure, ki catalog pathibi nahi.";
  return "Okay. I will not send the events, brochure, or catalog.";
}

export function kitSentLine(language: Lang | "auto", sent: KitItem[], missing: KitItem[]) {
  const spoken = spokenLanguage(language);
  const sentLabel = sent.join(", ");
  const missingLabel = missing.join(", ");
  if (sent.length && missing.length) {
    if (spoken === "hi") return `${sentLabel} WhatsApp par bhej diya. ${missingLabel} abhi desk par nahi hai.`;
    if (spoken === "or") return `${sentLabel} WhatsApp re pathai deli. ${missingLabel} ekhon desk re nahi.`;
    return `I sent ${sentLabel} on WhatsApp. ${missingLabel} is not on the desk yet.`;
  }
  if (sent.length) {
    if (spoken === "hi") return `${sentLabel} aapke WhatsApp par bhej diya hai.`;
    if (spoken === "or") return `${sentLabel} aapanka WhatsApp ku pathai deli.`;
    return `I have sent ${sentLabel} on your WhatsApp.`;
  }
  if (spoken === "hi") return "Woh file abhi desk par nahi hai, isliye maine nahi bheji.";
  if (spoken === "or") return "Sehi file ekhon desk re nahi, seithiru mu pathili nahi.";
  return "That file is not on the desk yet, so I have not sent it.";
}

export function classifyKit(text: string, language: Lang | "auto" = "en") {
  const spoken = text.trim();
  return {
    notInterested: isNotInterested(spoken),
    interested: showsInterest(spoken),
    wrapUp: isWrapUp(spoken),
    opening: isGreetingOnly(spoken),
    namedItems: isNotInterested(spoken) ? [] : namedKitItems(spoken).filter(() => !isNo(spoken)),
    choice: kitReply(spoken),
    offerLine: kitOfferLine(language),
    helloLine: kitHelloLine(language),
    closeLine: kitCloseLine(language),
    declineLine: kitDeclineLine(language),
  };
}
