import type { Lang } from "./languages";

type Mode = Lang | "hinglish" | "roman_or";
type Scholarship = { threshold?: number | null; amount: number; kind?: string };
type Programme = { code: string; name: string; duration?: string; eligibility?: string; seats?: number; amount: number; scholarship?: Scholarship };
const sheet: { admission: number; programmes: Programme[] } = require("../../../desk/resources/admissions/fees.json");
const money = (n: number) => "₹" + n.toLocaleString("en-IN");
export const feeSummary = sheet.programmes.map(p => p.name + " " + money(p.amount)).join(". ")
  + ". At admission for any course: " + money(sheet.admission) + ".";

export function mentionedCourses(text: string) {
  const matches = new Set<string>();
  const rest = text.toLowerCase().replace(/\bp\.?\s*g\.?\s*(?:d\.?\s*h\.?\s*m|diploma|in\s+hotel(?:\s+management)?|hotel(?:\s+management)?)|post[\s-]*graduate(?:\s+(?:diploma|in\s+hotel(?:\s+management)?))?|पी\s*जी(?:\s*(?:डिप्लोमा|होटल(?:\s*मैनेजमेंट)?))?|ପି\s*ଜି(?:\s*(?:ଡିପ୍ଲୋମା|ହୋଟେଲ(?:\s*ମ୍ୟାନେଜମେଣ୍ଟ)?))?/gi, () => {
    matches.add("PG Diploma");
    return " ";
  });
  if (/\bm\.?\s*h\.?\s*m\b|\bmasters?\b|मास्टर|एम\s*एच\s*एम|ମାଷ୍ଟର|ଏମ୍?\s*ଏଚ୍?\s*ଏମ୍?/i.test(rest)) matches.add("MHM");
  if (/\bb\.?\s*h\.?\s*m\b|\bbachelors?\b|बैचलर|बैचलर्स|बी\s*एच\s*एम|ବ୍ୟାଚେଲର|ବି\s*ଏଚ୍?\s*ଏମ୍?/i.test(rest)) matches.add("BHM");
  if (/\bd\.?\s*h\.?\s*m\b|\bdiploma\b|डिप्लोमा|ଡିପ୍ଲୋମା/i.test(rest)) matches.add("Diploma");
  return sheet.programmes.filter(p => matches.has(p.code));
}

export function courseFeeQuestion(text: string) {
  const course = mentionedCourses(text).length > 0 || /course|program|कोर्स|କୋର୍ସ/i.test(text);
  if (/payment link|pay online|upi|refund|scholarship|salary|placement package|छात्रवृत्ति|ସ୍କଲାରସିପ/i.test(text) && !/course fee|tuition/i.test(text)) return false;
  if (/hostel|mess fee|हॉस्टल|ହଷ୍ଟେଲ/i.test(text) && !/tuition|course fees?|fees?.*(?:and|aur|&).*hostel/i.test(text)) return false;
  if (/admission|एडमिशन|ଆଡମିଶନ/i.test(text) && /pay|deposit|kitn|kete|amount|कितन|କେତେ/i.test(text)) return true;
  return /\b(?:fees?|fees?structure|fess|tuition|cost|price|charges?|paisa|paise|kharcha|rupees?|tanka|fis|feez)\b|फ़?ीस|खर्च|पैस|रुपय|शुल्क|ଫି|ଟଙ୍କା|ଖର୍ଚ୍ଚ/i.test(text)
    || ((course || /admission|एडमिशन|ଆଡମିଶନ/i.test(text)) && /how much|kitn[aei]|ket[eai]|कितन|କେତେ|amount|payable/i.test(text));
}

const words: Record<number, Record<Lang,string>> = {
  164000: { en:"one lakh sixty-four thousand", hi:"एक लाख चौंसठ हज़ार", or:"ଏକ ଲକ୍ଷ ଚଉଷଠି ହଜାର" },
  294000: { en:"two lakh ninety-four thousand", hi:"दो लाख चौरानवे हज़ार", or:"ଦୁଇ ଲକ୍ଷ ଚଉରାନବେ ହଜାର" },
  94000: { en:"ninety-four thousand", hi:"चौरानवे हज़ार", or:"ଚଉରାନବେ ହଜାର" },
  84000: { en:"eighty-four thousand", hi:"चौरासी हज़ार", or:"ଚଉରାଶି ହଜାର" },
  34000: { en:"thirty-four thousand", hi:"चौंतीस हज़ार", or:"ଚଉତିରିଶ ହଜାର" },
  30000: { en:"thirty thousand", hi:"तीस हज़ार", or:"ତିରିଶ ହଜାର" },
  10000: { en:"ten thousand", hi:"दस हज़ार", or:"ଦଶ ହଜାର" },
};

export function feeAnswer(text: string, mode: Mode, voice = false, context?: string | null) {
  let selected = mentionedCourses(text);
  if (!selected.length && !/\ball\b|sab|sare|saare|each|every|सभी|सब|ସବୁ/i.test(text)) selected = mentionedCourses(context || "");
  if (!selected.length) selected = sheet.programmes;
  const amount = (n:number) => voice && words[n] && mode in words[n] ? words[n][mode as Lang] : money(n);
  const due = amount(sheet.admission);
  const admission = {
    en:"For any course, the amount due at admission is "+due+(voice?" rupees.":"."),
    hi:"हर कोर्स में एडमिशन के समय "+due+(voice?" रुपये":"")+" देने हैं।",
    hinglish:"Har course mein admission ke time "+due+" dene hain.",
    or:"ସବୁ କୋର୍ସ ପାଇଁ ଆଡମିଶନ ସମୟରେ "+due+" ଟଙ୍କା ଦେବାକୁ ହେବ।",
    roman_or:"Sabu course pain admission samayare "+due+" debaku heba.",
  }[mode];
  if (/admission|एडमिशन|ଆଡମିଶନ/i.test(text) && !/course fee|total|tuition|कोर्स की फीस|all courses/i.test(text)
      && (!mentionedCourses(text).length || /admission (fee|time|ke time)|at admission|pay at|deposit/i.test(text))) return admission;
  const lines = selected.map(p => {
    const name = p.code === "BHM" ? "Bachelor of Hotel Management (3 years)" : p.name;
    if (!voice) return "• "+name+" — "+amount(p.amount);
    const label = p.code === "BHM" ? "Bachelor of Hotel Management" : p.code === "MHM" ? p.name : p.code;
    if (mode === "hi") return label+" की फीस "+amount(p.amount)+" रुपये है।";
    if (mode === "or") return label+" ର ଫି "+amount(p.amount)+" ଟଙ୍କା।";
    return label+" costs "+amount(p.amount)+" rupees.";
  });
  return lines.join(voice?" ":"\n")+(voice?" ":"\n\n")+admission;
}

export function scholarshipQuestion(text: string): boolean {
  return /scholarship|छात्रवृत्ति|स्कॉलरशिप|ସ୍କଲାରସିପ|waiver/i.test(text);
}

export function scholarshipFor(code: string): Scholarship | null {
  const programme = sheet.programmes.find(p => p.code === code);
  return programme?.scholarship ?? null;
}

export const scholarshipSummary = sheet.programmes
  .filter(p => p.scholarship)
  .map(p => p.scholarship!.threshold != null
    ? `${p.name}: ${p.scholarship!.threshold}% or above — ${money(p.scholarship!.amount)} scholarship`
    : `${p.name}: ${money(p.scholarship!.amount)} scholarship`)
  .join(". ") + ".";

function statedPercentage(text: string): number | null {
  const match = text.match(/(\d{1,3}(?:\.\d+)?)\s*(?:%|percent|percentage|marks?)/i);
  if (!match) return null;
  const value = Number(match[1]);
  return value >= 0 && value <= 100 ? value : null;
}

export function scholarshipAnswer(text: string, mode: Mode, voice = false, context?: string | null): string {
  let selected = mentionedCourses(text).filter(p => p.scholarship);
  if (!selected.length && !/\ball\b|sab|sare|saare|each|every|सभी|सब|ସବୁ/i.test(text)) {
    selected = mentionedCourses(context || "").filter(p => p.scholarship);
  }
  if (!selected.length) selected = sheet.programmes.filter(p => p.scholarship);
  const pct = statedPercentage(text);
  const amount = (n: number) => voice && words[n] && mode in words[n] ? words[n][mode as Lang] : money(n);
  const lines = selected.map(p => {
    const s = p.scholarship!;
    const amt = amount(s.amount);
    if (s.threshold == null) {
      if (!voice) return `• ${p.name} — ${amt} scholarship (confirmed by counsellor).`;
      if (mode === "hi") return `${p.name} में ${amt} रुपये की scholarship मिलती है, counsellor confirm करेंगे।`;
      if (mode === "or") return `${p.name} ରେ ${amt} ଟଙ୍କା scholarship ମିଳେ, counsellor confirm କରିବେ।`;
      if (mode === "roman_or") return `${p.name} re ${amt} tanka scholarship mile, counsellor confirm karibe.`;
      if (mode === "hinglish") return `${p.name} mein ${amt} ki scholarship milti hai, counsellor confirm karenge.`;
      return `For ${p.name}, the scholarship is ${amt} rupees, confirmed by a counsellor.`;
    }
    const above = pct != null && pct >= s.threshold;
    if (!voice) {
      if (pct != null && above) return `• ${p.name} — with ${pct}% you cross the ${s.threshold}% merit line. Scholarship: ${amt}. A counsellor confirms it from your marksheet.`;
      if (pct != null) return `• ${p.name} — merit scholarship needs ${s.threshold}% and above. At ${pct}%, a counsellor can still guide you on this course.`;
      return `• ${p.name} — ${s.threshold}% or above: ${amt} scholarship.`;
    }
    if (mode === "hi") {
      if (pct != null && above) return `${p.name} में ${pct}% के साथ आप ${s.threshold}% की merit line से ऊपर हैं। Scholarship ${amt} रुपये की है, counsellor marksheet देखकर confirm करेंगे।`;
      if (pct != null) return `${p.name} की merit scholarship के लिए ${s.threshold}% या उससे ऊपर चाहिए। ${pct}% पर counsellor आपको course के बारे में सही जानकारी देंगे।`;
      return `${p.name} में ${s.threshold}% या उससे ऊपर पर ${amt} रुपये की scholarship मिलती है।`;
    }
    if (mode === "or") {
      if (pct != null && above) return `${p.name} ରେ ${pct}% ସହିତ ଆପଣ ${s.threshold}% merit line ଉପରେ ଅଛନ୍ତି। Scholarship ${amt} ଟଙ୍କା, counsellor marksheet ଦେଖି confirm କରିବେ।`;
      if (pct != null) return `${p.name} ର merit scholarship ପାଇଁ ${s.threshold}% କିମ୍ବା ତା' ଉପରେ ଦରକାର। ${pct}% ରେ counsellor course ବିଷୟରେ ଠିକ୍ କହିବେ।`;
      return `${p.name} ରେ ${s.threshold}% କିମ୍ବା ତା' ଉପରେ ${amt} ଟଙ୍କା scholarship ମିଳେ।`;
    }
    if (mode === "roman_or") {
      if (pct != null && above) return `${p.name} re ${pct}% sahita apana ${s.threshold}% merit line upare achhanti. Scholarship ${amt} tanka, counsellor marksheet dekhi confirm karibe.`;
      if (pct != null) return `${p.name} ra merit scholarship pain ${s.threshold}% kimba ta upare darkar. ${pct}% re counsellor course bisayare thik kahibe.`;
      return `${p.name} re ${s.threshold}% kimba ta upare ${amt} tanka scholarship mile.`;
    }
    if (mode === "hinglish") {
      if (pct != null && above) return `${p.name} mein ${pct}% ke saath aap ${s.threshold}% ki merit line se upar hain. Scholarship ${amt} hai, counsellor marksheet dekhkar confirm karenge.`;
      if (pct != null) return `${p.name} ki merit scholarship ke liye ${s.threshold}% ya usse upar chahiye. ${pct}% par counsellor aapko course ke baare mein sahi jaankari denge.`;
      return `${p.name} mein ${s.threshold}% ya usse upar par ${amt} ki scholarship milti hai.`;
    }
    if (pct != null && above) return `With ${pct}%, you are above the ${s.threshold}% merit line for ${p.name}. The scholarship is ${amt} rupees, and a counsellor will confirm it from your marksheet.`;
    if (pct != null) return `For ${p.name}, the merit scholarship needs ${s.threshold}% and above. At ${pct}%, a counsellor can still guide you on this course.`;
    return `For ${p.name}, ${s.threshold}% or above earns a ${amt} rupees scholarship.`;
  });
  return lines.join(voice ? " " : "\n");
}
