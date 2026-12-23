import { courseFeeQuestion, feeAnswer, scholarshipAnswer, scholarshipQuestion } from "./fees";
import type { Lang } from "./languages";
import type { Slot } from "./conversation";

export type CourseBrief = {
  name: string;
  duration?: string | null;
  eligibility?: string | null;
  fees?: string | null;
  seats?: string | null;
  description?: string | null;
  intake?: string | null;
};

export type EnquiryFacts = {
  name: string | null;
  nameDeclined: boolean;
  courseInterest: string | null;
  courseSkipped: boolean;
  interested?: boolean | null;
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
  studyLevel?: "9" | "10" | "11" | "12-pass" | "12-appearing" | null;
};

const QUESTIONISH = /\?|\b(what|why|how|when|where|which|who|kya|kaise|kab|kahan|kaha|kitna|kitne|kitte|konsa|kaun|explain|difference|matlab|samajh|batao|bataiye|sikhte|sikha)\b|\u0915\u094D\u092F\u093E|\u0915\u0948\u0938\u0947|\u0915\u093F\u0924\u0928|\u0938\u092E\u091D|\u092E\u0924\u0932\u092C|\u092C\u0924\u093E\u0913|\u0B15\u0B23|\u0B15\u0B47\u0B24\u0B47|\u0B15\u0B47\u0B2E\u0B3F\u0B24\u0B3F|\u0B2C\u0B41\u0B1D/i;

const STRONG_TOPIC = /placement|salary|package|\bjobs?\b|career|internship|industrial|house\s*keep|front\s*office|cruise|eligib|duration|how long|\bseats?\b|campus|address|document|marksheet|scholarship|hostel|\bmess\b|\bfees?\b|paisa|paise|rupee|kharcha|practical|uniform|entrance|apply|admission process|affiliation|university|refund|payment|kitchen|chef|cook|culinary|food production/i;

export function needsPlainExplain(text: string) {
  return /samajh.{0,16}(nahi|nahin|nai)|nahi.{0,10}samajh|don'?t understand|do not understand|didn'?t understand|what do you mean|kya matlab|matlab kya|dubara samjha|phir se samjha|simple (me|mein) (bolo|bata)|kya puch|ye kya puch|explain (this|that|please|karo|karna)|i didn'?t get|not clear|samajh me nahi|\u0938\u092E\u091D \u0928\u0939\u0940\u0902|\u0915\u094D\u092F\u093E \u092E\u0924\u0932\u092C|\u092B\u093F\u0930 \u0938\u0947 \u0938\u092E\u091D|\u0B2C\u0B41\u0B1D\u0B3F \u0B2A\u0B3E\u0B30\u0B3F\u0B32\u0B3F \u0B28\u0B3E\u0B39\u0B3F\u0B01|\u0B2C\u0B41\u0B1D\u0B3E\u0B07/i.test(text);
}

export function isHotelTopic(text: string) {
  const spoken = text.trim();
  if (!spoken) return false;
  if (/^(hotel management( course)?|kitchen( and operations)?|diploma( in hotel management)?|bhm|front office|housekeeping)$/i.test(spoken)) return false;
  if (STRONG_TOPIC.test(spoken)) return true;
  if (/\bhotel management\b/i.test(spoken) && QUESTIONISH.test(spoken)) return true;
  if (/(\bdifference\b|\bvs\b|versus|compare)/i.test(spoken) && /course|diploma|bachelor|hotel/i.test(spoken)) return true;
  return false;
}

function pick(language: Lang, text: { en: string; hi: string; or: string }) {
  return text[language];
}

function degree(courses: CourseBrief[]) {
  return courses.find((course) => /bachelor/i.test(course.name)) || courses[0];
}

function diploma(courses: CourseBrief[]) {
  return courses.find((course) => /diploma/i.test(course.name)) || null;
}

function mentionsDiploma(text: string) {
  return /diploma|\u0921\u093F\u092A\u094D\u0932\u094B\u092E\u093E|\u0B21\u0B3F\u0B2A\u0B4D\u0B32\u0B4B\u0B2E\u093E/i.test(text);
}

export function answerHotel(text: string, language: Lang, courses: CourseBrief[], collegeName = "Xavier Hotel Management", city = "Bhubaneswar", academicYear = "2026-27") {
  const spoken = text.trim();
  if (courseFeeQuestion(spoken)) return feeAnswer(spoken, language, true);
  if (!spoken || (!isHotelTopic(spoken) && !needsPlainExplain(spoken))) return "";
  const bachelor = degree(courses);
  const shorter = diploma(courses);
  const master = courses.find((course) => /master/i.test(course.name)) || null;
  const pg = courses.find((course) => /\bp\.?\s*g\.?\b|post[\s-]*graduate/i.test(course.name)) || null;
  const bachelorName = bachelor?.name || "Bachelor of Hotel Management";
  const masterName = master?.name || "Master of Hotel Management";
  const diplomaName = shorter?.name || "Diploma in Hotel Management";
  const pgName = pg?.name || "PG in Hotel Management";
  const bachelorDuration = bachelor?.duration || "3 years";
  const masterDuration = master?.duration || "2 years";
  const diplomaDuration = shorter?.duration || "1 year";
  const pgDuration = pg?.duration || "1.5 years";
  const bachelorSeats = bachelor?.seats || "60";
  const masterSeats = master?.seats || "30";
  const diplomaSeats = shorter?.seats || "60";
  const pgSeats = pg?.seats || "60";
  const totalSeats = [bachelorSeats, masterSeats, diplomaSeats, pgSeats]
    .map((s) => Number(String(s).replace(/\D+/g, "")))
    .reduce((sum, n) => sum + (Number.isFinite(n) ? n : 0), 0) || 210;
  const say = (text: { en: string; hi: string; or: string }) => pick(language, text);

  if (/refund|payment link|pay now|online pay|upi|koi (fee|payment) (mat|nahi)/i.test(spoken)) {
    return say({
      en: "This call does not take any payment, and I will not send a payment link.",
      hi: "\u0907\u0938 \u0915\u0949\u0932 \u092A\u0930 \u0915\u094B\u0908 \u092A\u0947\u092E\u0947\u0902\u091F \u0928\u0939\u0940\u0902 \u0939\u094B\u0924\u093E, \u0914\u0930 \u092E\u0948\u0902 payment link \u0928\u0939\u0940\u0902 \u092D\u0947\u091C\u0942\u0901\u0917\u0940\u0964",
      or: "ଏ କଲରେ ପେମେଣ୍ଟ ନାହିଁ, ପେମେଣ୍ଟ ଲିଙ୍କ ବି ନାହିଁ।",
    });
  }
  if (/difference|versus|\bvs\b|compare|farq|farak|\u092B\u0930\u094D\u0915|\u0B24\u0B2B\u0B3E\u0B24/i.test(spoken) && /course|diploma|bachelor|master|\bpg\b|degree|hotel/i.test(spoken)) {
    return say({
      en: `${bachelorName} is ${bachelorDuration} (+2 with minimum 50%). ${diplomaName} is ${diplomaDuration} (after 10th or +2). After graduation, we also offer ${masterName} (${masterDuration}) and ${pgName} (${pgDuration}).`,
      hi: `${bachelorName} ${bachelorDuration} का है (+2 में कम से कम 50%)। ${diplomaName} ${diplomaDuration} का है (10th या +2 के बाद)। Graduation के बाद ${masterName} (${masterDuration}) और ${pgName} (${pgDuration}) उपलब्ध हैं।`,
      or: `${bachelorName} ${bachelorDuration} (+2 ରେ ସର୍ବନିମ୍ନ 50%)। ${diplomaName} ${diplomaDuration} (10th କିମ୍ବା +2 ପରେ)। Graduation ପରେ ${masterName} (${masterDuration}) ଓ ${pgName} (${pgDuration}) ଅଛି।`,
    });
  }
  if (/\bfees?\b|tuition|paisa|paise|\brupees?\b|₹|\binr\b|payment|\u092B\u093C\u0940\u0938|\u092B\u0940\u0938|\u092A\u0948\u0938\u093E|\u0B2B\u0B3F|\u0B2A\u0B07\u0B38\u0B3E|kitna (paisa|kharcha)|kharcha/i.test(spoken)) {
    return say({
      en: "I have sent your details to the counsellor. The counsellor will contact you.",
      hi: "मैंने आपकी डिटेल counsellor को भेज दी है। Counsellor आपसे संपर्क करेंगे।",
      or: "ମୁଁ ଆପଣଙ୍କ ଡିଟେଲ୍ କାଉନସେଲରଙ୍କୁ ପଠାଇଦେଲି। କାଉନସେଲର ଆପଣଙ୍କୁ ଯୋଗାଯୋଗ କରିବେ।",
    });
  }
  if (/hostel|\bmess\b|food stay|accommodation|\u0939\u0949\u0938\u094D\u091F\u0932|\u0B39\u0B37\u0B4D\u0B1F\u0B47\u0B32|\u0930\u0939\u0928\u093E|\u0996\u093E\u0935\u093E/i.test(spoken) && !/house\s*keep/i.test(spoken)) {
    return say({
      en: "I have sent your details to the counsellor. The counsellor will contact you about hostel and mess.",
      hi: "मैंने आपकी डिटेल counsellor को भेज दी है। Hostel और mess के बारे में counsellor आपसे संपर्क करेंगे।",
      or: "ମୁଁ ଆପଣଙ୍କ ଡିଟେଲ୍ କାଉନସେଲରଙ୍କୁ ପଠାଇଦେଲି। ହଷ୍ଟେଲ ଓ ମେସ ପାଇଁ କାଉନସେଲର ଆପଣଙ୍କୁ ଯୋଗାଯୋଗ କରିବେ।",
    });
  }
  if (scholarshipQuestion(spoken) || /discount/i.test(spoken)) {
    return scholarshipAnswer(spoken, language, true);
  }
  if (/salary|package|placement|\bjobs?\b|career|naukri|\u0928\u094C\u0915\u0930\u0940|\u091C\u0949\u092C|\u0B1A\u0B3E\u0915\u0B3F\u0B30\u0B3F/i.test(spoken)) {
    return say({
      en: "Students move into hotels and cruise lines, in kitchen, front office, and housekeeping. I do not quote a salary on this call. A counsellor shares the current placement note.",
      hi: "\u091B\u093E\u0924\u094D\u0930 hotel \u0914\u0930 cruise \u092E\u0947\u0902 \u091C\u093E\u0924\u0947 \u0939\u0948\u0902, kitchen, front office, \u0914\u0930 housekeeping \u092E\u0947\u0902\u0964 \u0907\u0938 \u0915\u0949\u0932 \u092A\u0930 \u092E\u0948\u0902 salary \u0928\u0939\u0940\u0902 \u092C\u0924\u093E\u0924\u0940\u0964 Counsellor placement note \u0926\u093F\u0916\u093E\u0924\u0947 \u0939\u0948\u0902\u0964",
      or: "ଛାତ୍ର hotel ଓ cruise ରେ ଯିବେ, kitchen, front office, housekeeping। ଏ କଲରେ ଦରମା ନାହିଁ। କାଉନସେଲର ପ୍ଲେସମେଣ୍ଟ ନୋଟ୍ ଦେଖାଇବେ।",
    });
  }
  if (/cruise/i.test(spoken)) {
    return say({
      en: `${bachelorName} prepares students for hotel jobs and cruise jobs. A counsellor explains the current openings on the campus visit.`,
      hi: `${bachelorName} hotel \u0914\u0930 cruise \u091C\u0949\u092C \u0915\u0947 \u0932\u093F\u090F \u0924\u0948\u092F\u093E\u0930 \u0915\u0930\u0924\u093E \u0939\u0948\u0964 \u0916\u0941\u0932\u0940 \u0938\u0940\u091F\u0947\u0902 counsellor campus visit \u092A\u0930 \u092C\u0924\u093E\u0924\u0947 \u0939\u0948\u0902\u0964`,
      or: `${bachelorName} hotel ଓ cruise ଚାକିରି ପାଇଁ। କାଉନସେଲର କ୍ୟାମ୍ପସ ଭିଜିଟରେ ଖାଲି ପଦ କହିବେ।`,
    });
  }
  if (/kitchen|chef|cook|culinary|food production|\u0930\u0938\u094B\u0908|\u0B30\u0B3E\u0B28\u094D\u0B27\u0B28/i.test(spoken)) {
    return say({
      en: `Kitchen training is food preparation and hotel kitchen work. It is taught inside ${bachelorName}, along with front office and housekeeping.`,
      hi: `Kitchen training \u092E\u0947\u0902 \u0916\u093E\u0928\u093E \u092C\u0928\u093E\u0928\u093E \u0914\u0930 hotel kitchen \u0938\u093F\u0916\u093E\u092F\u093E \u091C\u093E\u0924\u093E \u0939\u0948\u0964 \u092F\u0939 ${bachelorName} \u0915\u0947 \u0905\u0902\u0926\u0930 \u0939\u0948, front office \u0914\u0930 housekeeping \u0915\u0947 \u0938\u093E\u0925\u0964`,
      or: `kitchen ଟ୍ରେନିଂରେ ଖାଦ୍ୟ ଓ hotel kitchen। ଏହା ${bachelorName} ଭିତରେ, front office ଓ housekeeping ସହିତ।`,
    });
  }
  if (/front\s*office|reception|front desk/i.test(spoken)) {
    return say({
      en: `Front office is reception, guest check-in, and the front desk. It is part of ${bachelorName}.`,
      hi: `Front office reception, guest check-in, \u0914\u0930 front desk \u0939\u0948\u0964 \u092F\u0939 ${bachelorName} \u0915\u093E \u0939\u093F\u0938\u094D\u0938\u093E \u0939\u0948\u0964`,
      or: `Front office ମାନେ ରିସେପସନ ଓ ଅତିଥି check-in। ଏହା ${bachelorName} ର ଭାଗ।`,
    });
  }
  if (/house\s*keep/i.test(spoken)) {
    return say({
      en: `Housekeeping is rooms and cleanliness in a hotel. It is part of hotel operations in ${bachelorName}.`,
      hi: `Housekeeping hotel \u0915\u0947 \u0915\u092E\u0930\u0947 \u0914\u0930 \u0938\u093E\u092B\u093C\u093E\u0908 \u0939\u0948\u0964 \u092F\u0939 ${bachelorName} \u0915\u0947 hotel operations \u092E\u0947\u0902 \u0939\u0948\u0964`,
      or: `Housekeeping hotel ରୁମ୍ ଓ ସଫାଇ। ଏହା ${bachelorName} ର ହୋଟେଲ କାମରେ।`,
    });
  }
  if (/eligib|percent|percentage|criteria|any stream|appearing|\u092F\u094B\u0917\u094D\u092F|\u0B2F\u0B4B\u0B17\u0B4D\u0B5F/i.test(spoken)) {
    const bachelorRule = bachelor?.eligibility || "+2 with minimum 50%";
    const masterRule = master?.eligibility || "Graduation with minimum 45%";
    const diplomaRule = shorter?.eligibility || "Can be pursued after 10th or +2";
    const pgRule = pg?.eligibility || "Graduation";
    return say({
      en: `${bachelorName}: ${bachelorRule}. ${masterName}: ${masterRule}. ${diplomaName}: ${diplomaRule}. ${pgName}: ${pgRule}.`,
      hi: `${bachelorName}: ${bachelorRule}। ${masterName}: ${masterRule}। ${diplomaName}: ${diplomaRule}। ${pgName}: ${pgRule}।`,
      or: `${bachelorName}: ${bachelorRule}। ${masterName}: ${masterRule}। ${diplomaName}: ${diplomaRule}। ${pgName}: ${pgRule}।`,
    });
  }
  if (/how long|duration|\u0915\u093F\u0924\u0928\u0947 (sal|saal|year)|\u0B15\u0B47\u0B24\u0B47 \u0B2C\u0B30\u094D\u0B37/i.test(spoken) || (/\b(year|years|saal|sal)\b/i.test(spoken) && /course|diploma|bachelor|master|\bpg\b/i.test(spoken))) {
    if (/\bp\.?\s*g\.?\b|post[\s-]*graduate/i.test(spoken)) {
      return say({
        en: `${pgName} is ${pgDuration}.`,
        hi: `${pgName} ${pgDuration} का है।`,
        or: `${pgName} ${pgDuration}.`,
      });
    }
    if (/\bm\.?\s*h\.?\s*m\b|\bmasters?\b|मास्टर|ମାଷ୍ଟର/i.test(spoken)) {
      return say({
        en: `${masterName} is ${masterDuration}.`,
        hi: `${masterName} ${masterDuration} का है।`,
        or: `${masterName} ${masterDuration}.`,
      });
    }
    if (mentionsDiploma(spoken) && !/bachelor|degree|\bbhm\b/i.test(spoken)) {
      return say({
        en: `${diplomaName} is ${diplomaDuration}.`,
        hi: `${diplomaName} ${diplomaDuration} का है।`,
        or: `${diplomaName} ${diplomaDuration}.`,
      });
    }
    return say({
      en: `${bachelorName} is ${bachelorDuration}, ${masterName} is ${masterDuration}, ${diplomaName} is ${diplomaDuration}, and ${pgName} is ${pgDuration}.`,
      hi: `${bachelorName} ${bachelorDuration}, ${masterName} ${masterDuration}, ${diplomaName} ${diplomaDuration} और ${pgName} ${pgDuration} का है।`,
      or: `${bachelorName} ${bachelorDuration}, ${masterName} ${masterDuration}, ${diplomaName} ${diplomaDuration} ଓ ${pgName} ${pgDuration}.`,
    });
  }
  if (/\bseats?\b|kitni seat|kitne seat|\u0938\u0940\u091F/i.test(spoken)) {
    return say({
      en: `${bachelorName} has ${bachelorSeats} seats, ${masterName} has ${masterSeats} seats, ${diplomaName} has ${diplomaSeats} seats, and ${pgName} has ${pgSeats} seats. Together that is ${totalSeats}.`,
      hi: `${bachelorName} में ${bachelorSeats} seats, ${masterName} में ${masterSeats}, ${diplomaName} में ${diplomaSeats} और ${pgName} में ${pgSeats} seats हैं। कुल ${totalSeats}।`,
      or: `${bachelorName} ରେ ${bachelorSeats}, ${masterName} ରେ ${masterSeats}, ${diplomaName} ରେ ${diplomaSeats} ଓ ${pgName} ରେ ${pgSeats} ସିଟ। ମିଶି ${totalSeats}।`,
    });
  }
  if (/document|marksheet|certificate|paper|kaagaz|\u0915\u093E\u0917\u091C|\u0B15\u0B3E\u0B17\u0B1C/i.test(spoken)) {
    return say({
      en: "After the campus visit the counsellor shares a checklist: 10th and 12th marksheets, a photo, a government ID, and a transfer certificate.",
      hi: "Campus visit \u0915\u0947 \u092C\u093E\u0926 counsellor checklist \u0926\u0947\u0924\u0947 \u0939\u0948\u0902: 10th \u0914\u0930 12th marksheet, photo, government ID, \u0914\u0930 transfer certificate\u0964",
      or: "କ୍ୟାମ୍ପସ ଭିଜିଟ ପରେ କାଉନସେଲର checklist ଦେବେ: 10th ଓ 12th marksheet, photo, government ID, ଓ transfer certificate।",
    });
  }
  if (/deadline|last date|important date|session|intake|kab (start|shuru)|when (does|is) (the )?(session|class|admission)/i.test(spoken)) {
    return say({
      en: `The admission season is ${academicYear || "2026-27"}. Campus visits are on weekdays, 9 in the morning to 5 in the evening. A counsellor confirms the joining date.`,
      hi: `Admission season ${academicYear || "2026-27"} \u0939\u0948\u0964 Campus visit \u0938\u094B\u092E\u0935\u093E\u0930 \u0938\u0947 \u0936\u0941\u0915\u094D\u0930\u0935\u093E\u0930, \u0938\u0941\u092C\u0939 9 \u0938\u0947 \u0936\u093E\u092E 5 \u0924\u0915\u0964 Joining date counsellor confirm \u0915\u0930\u0924\u0947 \u0939\u0948\u0902\u0964`,
      or: `ଆଡମିଶନ ସିଜନ ${academicYear || "2026-27"}। କ୍ୟାମ୍ପସ ଭିଜିଟ ସପ୍ତାହ ଦିନ, ସକାଳ 9 ରୁ ସନ୍ଧ୍ୟା 5। ଯୋଗଦାନ ତାରିଖ କାଉନସେଲର ନିଶ୍ଚିତ କରିବେ।`,
    });
  }
  if (/campus|address|location|kahan hai|kidhar hai|\u0915\u0939\u093E\u0901 \u0939\u0948|\u0B15\u0B47\u0B09\u0B01\u0B20\u0B3F|\bbhubaneswar\b/i.test(spoken) && !/where are you calling from|kahan se (baat|bol|call)/i.test(spoken)) {
    return say({
      en: `${collegeName} is in ${city}. The counsellor shares the exact address when you come for the free campus visit.`,
      hi: `${collegeName} ${city} \u092E\u0947\u0902 \u0939\u0948\u0964 \u0938\u091F\u0940\u0915 \u092A\u0924\u093E counsellor \u092E\u0941\u092B\u094D\u0924 campus visit \u092A\u0930 \u092C\u0924\u093E\u0924\u0947 \u0939\u0948\u0902\u0964`,
      or: `${collegeName} ${city}ରେ। ଠିକ୍ ଠିକଣା କାଉନସେଲର ମାଗଣା କ୍ୟାମ୍ପସ ଭିଜିଟରେ କହିବେ।`,
    });
  }
  if (/campus visit|college (dekh|visit)|visit the campus/i.test(spoken)) {
    return say({
      en: "The campus visit is free. You can come with your parents on a weekday between 9 and 5. A counsellor confirms the time.",
      hi: "Campus visit \u092E\u0941\u092B\u094D\u0924 \u0939\u0948\u0964 \u0906\u092A \u092E\u093E\u0924\u093E-\u092A\u093F\u0924\u093E \u0915\u0947 \u0938\u093E\u0925 \u0938\u094B\u092E\u0935\u093E\u0930 \u0938\u0947 \u0936\u0941\u0915\u094D\u0930\u0935\u093E\u0930, 9 \u0938\u0947 5 \u0924\u0915 \u0906 \u0938\u0915\u0924\u0947 \u0939\u0948\u0902\u0964 \u0938\u092E\u092F counsellor confirm \u0915\u0930\u0924\u0947 \u0939\u0948\u0902\u0964",
      or: "କ୍ୟାମ୍ପସ ଭିଜିଟ ମାଗଣା। ବାପା ମା ସହିତ ସପ୍ତାହ ଦିନ, 9 ରୁ 5। ସମୟ କାଉନସେଲର ନିଶ୍ଚିତ କରିବେ।",
    });
  }
  if (/practical|internship|industrial|training|practice/i.test(spoken)) {
    return say({
      en: "You practice kitchen, front office, and housekeeping. The counsellor explains industrial training on the campus visit.",
      hi: "\u0906\u092A kitchen, front office, \u0914\u0930 housekeeping \u0915\u0940 practice \u0915\u0930\u0924\u0947 \u0939\u0948\u0902\u0964 Industrial training counsellor campus visit \u092A\u0930 \u0938\u092E\u091D\u093E\u0924\u0947 \u0939\u0948\u0902\u0964",
      or: "Kitchen, front office, ଓ housekeeping ଅଭ୍ୟାସ ହେବ। Industrial training କାଉନସେଲର କ୍ୟାମ୍ପସ ଭିଜିଟରେ ବୁଝାଇବେ।",
    });
  }
  if (/how (to|do) (apply|join|take admission)|admission process|apply kaise|form kaise|enrol|enroll/i.test(spoken)) {
    return say({
      en: "This call is your enquiry. I note your name, course, city, and class 12. A counsellor then confirms a free campus visit. There is no fee on this call.",
      hi: "\u092F\u0939 \u0915\u0949\u0932 \u0906\u092A\u0915\u0940 enquiry \u0939\u0948\u0964 \u092E\u0948\u0902 \u0928\u093E\u092E, \u0915\u094B\u0930\u094D\u0938, \u0936\u0939\u0930, \u0914\u0930 12th \u0928\u094B\u091F \u0915\u0930\u0924\u0940 \u0939\u0942\u0901\u0964 \u092B\u093F\u0930 counsellor \u092E\u0941\u092B\u094D\u0924 campus visit confirm \u0915\u0930\u0924\u0947 \u0939\u0948\u0902\u0964 \u0907\u0938 \u0915\u0949\u0932 \u092A\u0930 fee \u0928\u0939\u0940\u0902 \u0939\u0948\u0964",
      or: "ଏ କଲ ଆପଣଙ୍କ ଏନକ୍ୱାୟରୀ। ମୁଁ ନାମ, କୋର୍ସ, ସହର, ଓ ଦ୍ୱାଦଶ ନୋଟ୍ କରିବି। ପରେ କାଉନସେଲର ମାଗଣା କ୍ୟାମ୍ପସ ଭିଜିଟ ନିଶ୍ଚିତ କରିବେ। ଏ କଲରେ ଫି ନାହିଁ।",
    });
  }
  if (/parent|mummy|papa|mother|father|\u092E\u093E\u0924\u093E|\u092A\u093F\u0924\u093E|\u0B2C\u0B3E\u0B2A\u093E/i.test(spoken) && QUESTIONISH.test(spoken)) {
    return say({
      en: "Parents can come to the free campus visit and hear the course, hostel, and fee sheet from the counsellor.",
      hi: "\u092E\u093E\u0924\u093E-\u092A\u093F\u0924\u093E \u092E\u0941\u092B\u094D\u0924 campus visit \u092A\u0930 \u0906 \u0938\u0915\u0924\u0947 \u0939\u0948\u0902, \u0914\u0930 counsellor \u0938\u0947 \u0915\u094B\u0930\u094D\u0938, hostel, \u0914\u0930 fee sheet \u0938\u0941\u0928 \u0938\u0915\u0924\u0947 \u0939\u0948\u0902\u0964",
      or: "ବାପା ମା ମାଗଣା କ୍ୟାମ୍ପସ ଭିଜିଟକୁ ଆସିପାରିବେ, କାଉନସେଲରଙ୍କଠାରୁ କୋର୍ସ, ହଷ୍ଟେଲ, ଓ ଫି ସିଟ୍ ଶୁଣିପାରିବେ।",
    });
  }
  if (/uniform/i.test(spoken)) {
    return say({
      en: "The counsellor shows the uniform on the campus visit. I will not guess the uniform on this call.",
      hi: "Uniform counsellor campus visit \u092A\u0930 \u0926\u093F\u0916\u093E\u0924\u0947 \u0939\u0948\u0902\u0964 \u0907\u0938 \u0915\u0949\u0932 \u092A\u0930 \u092E\u0948\u0902 uniform \u0905\u0902\u0926\u093E\u091C\u093C\u093E \u0928\u0939\u0940\u0902 \u0932\u0917\u093E\u090A\u0901\u0917\u0940\u0964",
      or: "ୟୁନିଫର୍ମ କାଉନସେଲର କ୍ୟାମ୍ପସ ଭିଜିଟରେ ଦେଖାଇବେ। ଏ କଲରେ ମୁଁ ଅନୁମାନ କରିବି ନାହିଁ।",
    });
  }
  if (/class timing|college timing|time of class|kitne baje class|period/i.test(spoken)) {
    return say({
      en: "Class timings are confirmed by the counsellor. This admission line is open from 9 in the morning to 8 in the evening.",
      hi: "Class timing counsellor confirm \u0915\u0930\u0924\u0947 \u0939\u0948\u0902\u0964 \u092F\u0939 admission line \u0938\u0941\u092C\u0939 9 \u0938\u0947 \u0930\u093E\u0924 8 \u0924\u0915 \u0916\u0941\u0932\u0940 \u0939\u0948\u0964",
      or: "କ୍ଲାସ ସମୟ କାଉନସେଲର ନିଶ୍ଚିତ କରିବେ। ଏ ଆଡମିଶନ ଲାଇନ ସକାଳ 9 ରୁ ରାତି 8।",
    });
  }
  if (/entrance|exam|test dena/i.test(spoken)) {
    return say({
      en: "This enquiry uses class 12, passed or appearing. A counsellor confirms if any extra test is needed. There is no fee on this call.",
      hi: "\u0907\u0938 enquiry \u092E\u0947\u0902 12th \u091A\u093E\u0939\u093F\u090F, pass \u092F\u093E appearing\u0964 \u0915\u094B\u0908 \u0914\u0930 test \u0939\u0948 \u092F\u093E \u0928\u0939\u0940\u0902, counsellor confirm \u0915\u0930\u0924\u0947 \u0939\u0948\u0902\u0964 \u0907\u0938 \u0915\u0949\u0932 \u092A\u0930 fee \u0928\u0939\u0940\u0902 \u0939\u0948\u0964",
      or: "ଏ ଏନକ୍ୱାୟରୀରେ ଦ୍ୱାଦଶ, ପାସ କିମ୍ବା ପରୀକ୍ଷା। ଅତିରିକ୍ତ ଟେଷ୍ଟ ଥିଲେ କାଉନସେଲର ନିଶ୍ଚିତ କରିବେ। ଏ କଲରେ ଫି ନାହିଁ।",
    });
  }
  if (/affiliat|university|ugc|recognised|recognized|approved by/i.test(spoken)) {
    return say({
      en: "A counsellor confirms the affiliation from the college file. I will not guess it on this call.",
      hi: "Affiliation counsellor college file \u0938\u0947 confirm \u0915\u0930\u0924\u0947 \u0939\u0948\u0902\u0964 \u0907\u0938 \u0915\u0949\u0932 \u092A\u0930 \u092E\u0948\u0902 \u0905\u0902\u0926\u093E\u091C\u093C\u093E \u0928\u0939\u0940\u0902 \u0932\u0917\u093E\u090A\u0901\u0917\u0940\u0964",
      or: "ଆଫିଲିଏସନ କାଉନସେଲର କଲେଜ ଫାଇଲରୁ ନିଶ୍ଚିତ କରିବେ। ଏ କଲରେ ମୁଁ ଅନୁମାନ କରିବି ନାହିଁ।",
    });
  }
  if (/age limit|kitni age|how old|umar/i.test(spoken)) {
    return say({
      en: "A counsellor confirms the age rule. On this call I note whether class 12 is passed or appearing.",
      hi: "Age rule counsellor confirm \u0915\u0930\u0924\u0947 \u0939\u0948\u0902\u0964 \u0907\u0938 \u0915\u0949\u0932 \u092A\u0930 \u092E\u0948\u0902 \u092F\u0939 \u0928\u094B\u091F \u0915\u0930\u0924\u0940 \u0939\u0942\u0901 \u0915\u093F 12th pass \u0939\u0948 \u092F\u093E appearing\u0964",
      or: "ବୟସ ନିୟମ କାଉନସେଲର ନିଶ୍ଚିତ କରିବେ। ଏ କଲରେ ମୁଁ ନୋଟ୍ କରିବି ଦ୍ୱାଦଶ ପାସ କି ପରୀକ୍ଷା।",
    });
  }
  if (/boys?|girls?|co-?ed|ladies hostel|gents/i.test(spoken)) {
    return say({
      en: "The counsellor confirms hostel options for boys and girls on the campus visit.",
      hi: "\u0932\u0921\u093C\u0915\u094B\u0902 \u0914\u0930 \u0932\u0921\u093C\u0915\u093F\u092F\u094B\u0902 \u0915\u093E hostel counsellor campus visit \u092A\u0930 \u092C\u0924\u093E\u0924\u0947 \u0939\u0948\u0902\u0964",
      or: "ବାଳକ ଓ ବାଳିକା ହଷ୍ଟେଲ କାଉନସେଲର କ୍ୟାମ୍ପସ ଭିଜିଟରେ କହିବେ।",
    });
  }
  if (/medium|which language|class (in )?english|odia class|hindi class/i.test(spoken)) {
    return say({
      en: "I can talk in Odia, Hindi, or English. A counsellor confirms the classroom language.",
      hi: "\u092E\u0948\u0902 \u0913\u0921\u093C\u093F\u092F\u093E, \u0939\u093F\u0902\u0926\u0940, \u092F\u093E English \u092E\u0947\u0902 \u092C\u093E\u0924 \u0915\u0930 \u0938\u0915\u0924\u0940 \u0939\u0942\u0901\u0964 Class \u0915\u0940 \u092D\u093E\u0937\u093E counsellor confirm \u0915\u0930\u0924\u0947 \u0939\u0948\u0902\u0964",
      or: "ମୁଁ ଓଡ଼ିଆ, ହିନ୍ଦୀ, କିମ୍ବା ଇଂରାଜୀରେ କଥା କରିପାରିବି। କ୍ଲାସ ଭାଷା କାଉନସେଲର ନିଶ୍ଚିତ କରିବେ।",
    });
  }
  if (/what is hotel|hotel management (kya|what)|kya hota hai|kya sikh|what do you teach|what will i learn|course me kya/i.test(spoken) || (/\bhotel management\b/i.test(spoken) && QUESTIONISH.test(spoken))) {
    return say({
      en: `Hotel management means learning how a hotel runs: kitchen, front office, housekeeping, and guest service. ${collegeName} teaches this in ${city} for hotel and cruise jobs.`,
      hi: `Hotel management \u092E\u0947\u0902 \u0938\u0940\u0916\u0924\u0947 \u0939\u0948\u0902 \u0915\u093F hotel \u0915\u0948\u0938\u0947 \u091A\u0932\u0924\u093E \u0939\u0948: kitchen, front office, housekeeping, \u0914\u0930 guest service. ${collegeName} \u092F\u0939 ${city} \u092E\u0947\u0902 \u092A\u0922\u093C\u093E\u0924\u093E \u0939\u0948, hotel \u0914\u0930 cruise \u091C\u0949\u092C \u0915\u0947 \u0932\u093F\u090F\u0964`,
      or: `ହୋଟେଲ ମ୍ୟାନେଜମେଣ୍ଟ ମାନେ ହୋଟେଲ କେମିତି ଚାଲେ: kitchen, front office, housekeeping, ଓ guest service। ${collegeName} ଏହା ${city}ରେ ପଢ଼ାଏ, hotel ଓ cruise ଚାକିରି ପାଇଁ।`,
    });
  }
  if (needsPlainExplain(spoken)) return "";
  if (!isHotelTopic(spoken)) return "";
  return say({
    en: `I can explain the course, fees, hostel, placement, eligibility, and documents for ${collegeName}. A counsellor confirms anything outside that file.`,
    hi: `\u092E\u0948\u0902 ${collegeName} \u0915\u093E \u0915\u094B\u0930\u094D\u0938, fee, hostel, placement, eligibility, \u0914\u0930 documents \u0938\u092E\u091D\u093E \u0938\u0915\u0924\u0940 \u0939\u0942\u0901\u0964 \u0907\u0938\u0915\u0947 \u092C\u093E\u0939\u0930 \u0915\u0940 \u092C\u093E\u0924 counsellor confirm \u0915\u0930\u0924\u0947 \u0939\u0948\u0902\u0964`,
      or: `ମୁଁ ${collegeName} ର କୋର୍ସ, ଫି, ହଷ୍ଟେଲ, placement, ଯୋଗ୍ୟତା, ଓ ଦଲିଲ ବୁଝାଇପାରିବି। ବାକି କଥା କାଉନସେଲର ନିଶ୍ଚିତ କରିବେ।`,
  });
}

export function explainSlot(slot: Slot, language: Lang, courses: CourseBrief[] = []) {
  const bachelor = degree(courses);
  const shorter = diploma(courses);
  const say = (text: { en: string; hi: string; or: string }) => pick(language, text);
  if (slot === "intent") {
    return say({
      en: "I can talk about the courses, the college, or a campus visit. Tell me what you want to know.",
      hi: "\u092E\u0948\u0902 \u0915\u094B\u0930\u094D\u0938, \u0915\u0949\u0932\u0947\u091C, \u092F\u093E campus visit \u092C\u0924\u093E \u0938\u0915\u0924\u0940 \u0939\u0942\u0901\u0964 \u0906\u092A \u0915\u094D\u092F\u093E \u091C\u093E\u0928\u0928\u093E \u091A\u093E\u0939\u0924\u0947 \u0939\u0948\u0902, \u0935\u0939\u0940 \u092C\u0924\u093E\u0907\u090F\u0964",
      or: "ମୁଁ କୋର୍ସ, କଲେଜ, କିମ୍ବା କ୍ୟାମ୍ପସ ଭିଜିଟ କଥା କହିପାରିବି। ଆପଣ କଣ ଜାଣିବାକୁ ଚାହୁଁଛନ୍ତି, ସେଇଟା କୁହନ୍ତୁ।",
    });
  }
  if (slot === "laterCall") {
    return say({
      en: "Class 12 is required for admission. I am asking if I should save a call for when you reach class 12.",
      hi: "Admission \u0915\u0947 \u0932\u093F\u090F 12th \u091A\u093E\u0939\u093F\u090F\u0964 \u092E\u0948\u0902 \u092A\u0942\u091B \u0930\u0939\u0940 \u0939\u0942\u0901 \u0915\u093F class 12 \u092E\u0947\u0902 \u0906\u0928\u0947 \u092A\u0930 call save \u0915\u0930\u0942\u0901?",
      or: "ଆଡମିଶନ ପାଇଁ ଦ୍ୱାଦଶ ଦରକାର। ମୁଁ ପଚାରୁଛି, ଦ୍ୱାଦଶରେ ପହଞ୍ଚିଲେ କଲ୍ ସେଭ୍ କରିବି କି?",
    });
  }
  if (slot === "availability") {
    return say({
      en: "I am only asking if you can talk right now.",
      hi: "\u092E\u0948\u0902 \u092C\u0938 \u092F\u0939 \u092A\u0942\u091B \u0930\u0939\u0940 \u0939\u0942\u0901 \u0915\u093F \u0905\u092D\u0940 \u092C\u093E\u0924 \u0939\u094B \u0938\u0915\u0924\u0940 \u0939\u0948\u0964",
      or: "ମୁଁ କେବଳ ପଚାରୁଛି, ଏବେ କଥା ହେଇପାରିବ କି।",
    });
  }
  if (slot === "name") {
    return say({
      en: "I need your name so the enquiry form has a student name. For example, Ravi Kumar.",
      hi: "Enquiry form \u092E\u0947\u0902 \u0928\u093E\u092E \u091A\u093E\u0939\u093F\u090F\u0964 \u091C\u0948\u0938\u0947, Ravi Kumar\u0964",
      or: "ଏନକ୍ୱାୟରୀ ଫର୍ମରେ ଆପଣଙ୍କ ନାମ ଦରକାର। ଯେମିତି, Ravi Kumar।",
    });
  }
  if (slot === "studyClass") {
    return say({
      en: "I am asking which class you are in now, for example 10, 11, or 12.",
      hi: "मैं पूछ रही हूँ आप अभी किस क्लास में हैं, जैसे 10, 11, या 12।",
      or: "ମୁଁ ପଚାରୁଛି ଆପଣ ଏବେ କେଉଁ କ୍ଲାସରେ ଅଛନ୍ତି, ଯେମିତି 10, 11, କିମ୍ବା 12।",
    });
  }
  if (slot === "interest") {
    return say({
      en: "I am asking if you want this hotel management course, yes or no.",
      hi: "मैं पूछ रही हूँ क्या आपको यह होटल मैनेजमेंट कोर्स चाहिए, हाँ या नहीं।",
      or: "ମୁଁ ପଚାରୁଛି ଏହି ହୋଟେଲ ମ୍ୟାନେଜମେଣ୍ଟ କୋର୍ସ ଚାହୁଁଛନ୍ତି କି, ହଁ ନା ନାହିଁ।",
    });
  }
  if (slot === "course") {
    const list = courses.length ? courses : [
      { name: bachelor?.name || "Bachelor of Hotel Management", duration: bachelor?.duration || "3 years" },
      { name: shorter?.name || "Diploma in Hotel Management", duration: shorter?.duration || "1 year" },
    ];
    const enCount = ["zero", "one", "two", "three", "four", "five", "six"][list.length] || String(list.length);
    const hiCount = ["शून्य", "एक", "दो", "तीन", "चार", "पाँच", "छह"][list.length] || String(list.length);
    const orCount = ["ଶୂନ୍ୟ", "ଗୋଟିଏ", "ଦୁଇଟି", "ତିନିଟି", "ଚାରିଟି", "ପାଞ୍ଚଟି", "ଛଅଟି"][list.length] || String(list.length);
    const items = list.map((course, index) => `${index + 1}, ${course.name}${course.duration ? `, ${course.duration}` : ""}`).join(". ");
    return say({
      en: `There are ${enCount} courses. ${items}. Tell me which one you want.`,
      hi: `${hiCount} कोर्स हैं। ${items}। बताइए कौन सा चाहिए।`,
      or: `ମୋଟ ${orCount} କୋର୍ସ। ${items}। କେଉଁଟି ଚାହୁଁଛନ୍ତି, କୁହନ୍ତୁ।`,
    });
  }
  if (slot === "twelfth") {
    return say({
      en: "I am asking if class 12 is already finished, or you are still giving the exam.",
      hi: "\u092E\u0948\u0902 \u092A\u0942\u091B \u0930\u0939\u0940 \u0939\u0942\u0901 \u0915\u093F 12th \u0916\u0924\u094D\u092E \u0939\u094B \u0917\u0908 \u0939\u0948, \u092F\u093E \u0905\u092D\u0940 exam \u0926\u0947 \u0930\u0939\u0947 \u0939\u0948\u0902\u0964",
      or: "ମୁଁ ପଚାରୁଛି, ଦ୍ୱାଦଶ ସେଷ ହେଇଗଲା କି, ନା ଏବେ ପରୀକ୍ଷା ଦେଉଛନ୍ତି।",
    });
  }
  if (slot === "stream") {
    return say({
      en: "Stream means science, commerce, or arts. PCM is science. Tell me which one you studied.",
      hi: "Stream \u092E\u0924\u0932\u092C science, commerce, \u092F\u093E arts\u0964 PCM science \u0939\u0948\u0964 \u092C\u0924\u093E\u0907\u090F \u0906\u092A\u0928\u0947 \u0915\u094C\u0928 \u0938\u0940 \u092A\u0922\u093C\u0940\u0964",
      or: "ଷ୍ଟ୍ରିମ୍ ମାନେ science, commerce, କିମ୍ବା arts। PCM science। କେଉଁଟି ପଢ଼ିଛନ୍ତି, କୁହନ୍ତୁ।",
    });
  }
  if (slot === "city") {
    return say({
      en: "I am asking which town you live in, for example Cuttack or Bhubaneswar.",
      hi: "\u092E\u0948\u0902 \u092A\u0942\u091B \u0930\u0939\u0940 \u0939\u0942\u0901 \u0906\u092A \u0915\u093F\u0938 \u0936\u0939\u0930 \u092E\u0947\u0902 \u0930\u0939\u0924\u0947 \u0939\u0948\u0902, \u091C\u0948\u0938\u0947 Cuttack \u092F\u093E \u092D\u0941\u0935\u0928\u0947\u0936\u094D\u0935\u0930\u0964",
      or: "ମୁଁ ପଚାରୁଛି ଆପଣ କେଉଁ ସହରରେ ରହୁଛନ୍ତି, ଯେମିତି Cuttack କିମ୍ବା ଭୁବନେଶ୍ୱର।",
    });
  }
  if (slot === "parentDiscussed") {
    return say({
      en: "I am asking if you have already talked to your parents about this college.",
      hi: "\u092E\u0948\u0902 \u092A\u0942\u091B \u0930\u0939\u0940 \u0939\u0942\u0901 \u0915\u093F \u0906\u092A\u0928\u0947 \u0907\u0938 \u0915\u0949\u0932\u0947\u091C \u0915\u0947 \u092C\u093E\u0930\u0947 \u092E\u0947\u0902 \u092E\u093E\u0924\u093E-\u092A\u093F\u0924\u093E \u0938\u0947 \u092C\u093E\u0924 \u0915\u0940 \u0939\u0948 \u0915\u093F \u0928\u0939\u0940\u0902\u0964",
      or: "ମୁଁ ପଚାରୁଛି, ଏ କଲେଜ କଥା ବାପା ମାକୁ କହିଛନ୍ତି କି ନାହିଁ।",
    });
  }
  if (slot === "parentAgree") {
    return say({
      en: "I am asking if your parents are okay with you joining.",
      hi: "\u092E\u0948\u0902 \u092A\u0942\u091B \u0930\u0939\u0940 \u0939\u0942\u0901 \u0915\u093F \u092E\u093E\u0924\u093E-\u092A\u093F\u0924\u093E \u091C\u0949\u0907\u0928 \u0915\u0930\u0928\u0947 \u0915\u0947 \u0932\u093F\u090F \u0930\u093E\u091C\u093C\u0940 \u0939\u0948\u0902 \u0915\u093F \u0928\u0939\u0940\u0902\u0964",
      or: "ମୁଁ ପଚାରୁଛି, ବାପା ମା ଯୋଗ ଦେବାକୁ ରାଜି କି ନାହିଁ।",
    });
  }
  if (slot === "budget") {
    return say({
      en: "I am not taking any fee. I am asking if you are comfortable talking about the fee with a counsellor.",
      hi: "\u092E\u0948\u0902 fee \u0928\u0939\u0940\u0902 \u0932\u0947 \u0930\u0939\u0940\u0964 \u092A\u0942\u091B \u0930\u0939\u0940 \u0939\u0942\u0901 \u0915\u093F fee \u0915\u0940 \u092C\u093E\u0924 counsellor \u0938\u0947 \u0915\u0930\u0928\u093E comfortable \u0939\u0948 \u0915\u093F \u0928\u0939\u0940\u0902\u0964",
      or: "ମୁଁ ଫି ନେଉନି। ପଚାରୁଛି, ଫି କଥା କାଉନସେଲର ସହିତ ଠିକ୍ କି।",
    });
  }
  if (slot === "intake") {
    return say({
      en: "I am asking if you want to join this coming session, 2026-27.",
      hi: "\u092E\u0948\u0902 \u092A\u0942\u091B \u0930\u0939\u0940 \u0939\u0942\u0901 \u0915\u093F \u0906\u092A \u0907\u0938 \u0938\u0947\u0936\u0928 \u092E\u0947\u0902 join \u0915\u0930\u0928\u093E \u091A\u093E\u0939\u0924\u0947 \u0939\u0948\u0902, 2026-27\u0964",
      or: "ମୁଁ ପଚାରୁଛି, ଏ ସେସନରେ ଯୋଗ ଦେବେ, 2026 ରୁ 27।",
    });
  }
  if (slot === "visit") {
    return say({
      en: "A campus visit means you come and see the college. It is free, and a counsellor shows you around.",
      hi: "Campus visit \u092E\u0924\u0932\u092C \u0906\u092A \u0915\u0949\u0932\u0947\u091C \u0926\u0947\u0916\u0928\u0947 \u0906\u090F\u0901\u0964 \u092F\u0939 \u092E\u0941\u092B\u094D\u0924 \u0939\u0948, counsellor \u0918\u0941\u092E\u093E\u0924\u0947 \u0939\u0948\u0902\u0964",
      or: "କ୍ୟାମ୍ପସ ଭିଜିଟ ମାନେ କଲେଜ ଦେଖିବାକୁ ଆସିବା। ଏହା ମାଗଣା, କାଉନସେଲର ଘୁରାଇବେ।",
    });
  }
  if (slot === "visitWhen") {
    return say({
      en: "Tell me a day and a time, or say the counsellor can choose.",
      hi: "\u090F\u0915 \u0926\u093F\u0928 \u0914\u0930 \u0938\u092E\u092F \u092C\u0924\u093E\u0907\u090F, \u092F\u093E \u0915\u0939\u0940\u090F counsellor \u091A\u0941\u0928 \u0932\u0947\u0902\u0964",
      or: "ଦିନ ଓ ସମୟ କୁହନ୍ତୁ, ନା କୁହନ୍ତୁ କାଉନସେଲର ବାଛିବେ।",
    });
  }
  return say({
    en: "I have the enquiry details. A counsellor will follow up.",
    hi: "Enquiry \u0915\u0940 \u091C\u093E\u0928\u0915\u093E\u0930\u0940 \u092E\u0947\u0930\u0947 \u092A\u093E\u0938 \u0939\u0948\u0964 Counsellor follow-up \u0915\u0930\u0947\u0902\u0917\u0947\u0964",
    or: "ଏନକ୍ୱାୟରୀ ବିବରଣୀ ମୋ ପାଖରେ ଅଛି। କାଉନସେଲର ଫଲୋଅପ୍ କରିବେ।",
  });
}

function blank(value: string | null | undefined, empty: string) {
  const text = (value || "").trim();
  return text || empty;
}

export function enquiryFromConversation(state: EnquiryFacts) {
  const twelfth = state.appearing === true ? "appearing" : state.appearing === false ? "passed" : "not captured";
  const marks = state.percentage != null ? `${state.percentage}%` : "";
  const classLine = state.studyLevel === "12-pass"
    ? `passed${marks ? `, ${marks}` : ""}`
    : state.studyLevel === "12-appearing"
      ? `appearing${marks ? `, ${marks}` : ""}`
      : state.studyLevel
        ? `class ${state.studyLevel}, not eligible yet`
        : `${twelfth}${marks ? `, ${marks}` : ""}`;
  const interestLine = state.interested === true ? "yes" : state.interested === false ? "no" : "not captured";
  const lines = [
    `Name: ${state.nameDeclined ? "not shared" : blank(state.name, "not captured")}`,
    `Course: ${state.courseSkipped ? "not chosen" : blank(state.courseInterest, "not captured")}`,
    `Interest: ${interestLine}`,
    `Class 12: ${classLine}`,
    `Stream: ${blank(state.stream, "not captured")}`,
    `City: ${blank(state.city, "not captured")}`,
    `Parents discussed: ${state.parentDiscussed === null ? "not captured" : state.parentDiscussed ? "yes" : "no"}`,
    `Parents agree: ${blank(state.parentDecision, "not captured")}`,
    `Fee talk: ${blank(state.budgetComfort, "not captured")}`,
    `Intake: ${blank(state.intakeYear, "not captured")}`,
    `Campus visit: ${state.visitRequested === null ? "not captured" : state.visitRequested ? `yes${state.visitWhen ? `, ${state.visitWhen}` : ""}` : "no"}`,
  ];
  const patch: Record<string, string | number | boolean> = {};
  if (state.name && !state.nameDeclined) patch.name = state.name;
  if (state.courseInterest) patch.courseInterest = state.courseInterest;
  if (state.studyLevel) patch.studyLevel = state.studyLevel;
  if (state.interested === true || state.interested === false) patch.interested = state.interested;
  if (state.city) patch.city = state.city;
  if (state.stream) patch.stream = state.stream;
  if (state.percentage != null) patch.percentage = state.percentage;
  if (state.appearing === true || state.appearing === false) patch.appearing = state.appearing;
  if (state.parentDecision) patch.parentDecision = state.parentDecision;
  if (state.budgetComfort) patch.budgetComfort = state.budgetComfort;
  if (state.intakeYear) patch.intakeYear = state.intakeYear;
  if (state.visitWhen) patch.bestTime = state.visitWhen;
  const filled = lines.filter((line) => !line.endsWith("not captured") && !line.endsWith("not shared") && !line.endsWith("not chosen"));
  return {
    lines,
    note: ["Call enquiry", ...lines].join("\n"),
    summary: filled.join(". ") || "Call enquiry started. Details still open.",
    patch,
  };
}

export const HOTEL_ARTICLES: Array<{ title: string; category: string; body: string }> = [
  { title: "What is hotel management", category: "general", body: "Hotel management means learning how a hotel runs: kitchen, front office, housekeeping, and guest service. Xavier Hotel Management teaches this in Bhubaneswar for hotel and cruise jobs." },
  { title: "Bachelor and diploma", category: "general", body: "Xavier offers four hotel management programmes (210 seats total): 1) Bachelor of Hotel Management (BHM) — 3 years, 60 seats, +2 with minimum 50%. 2) Master of Hotel Management (MHM) — 2 years, 30 seats, Graduation with minimum 45%. 3) Diploma in Hotel Management — 1 year, 60 seats, can be pursued after 10th or +2. 4) PG in Hotel Management — 1.5 years, 60 seats, Graduation." },
  { title: "Kitchen and food production", category: "general", body: "Kitchen training covers food preparation and hotel kitchen work. It is part of the Bachelor of Hotel Management, with front office and housekeeping." },
  { title: "Front office", category: "general", body: "Front office is reception, guest check-in, and the front desk. It is part of the Bachelor of Hotel Management." },
  { title: "Housekeeping", category: "general", body: "Housekeeping is rooms and cleanliness in a hotel. It is part of hotel operations in the Bachelor of Hotel Management." },
  { title: "Cruise careers", category: "placement", body: "The Bachelor course prepares students for hotel jobs and cruise jobs. A counsellor explains current openings on the campus visit. This call does not quote a salary." },
  { title: "Placement", category: "placement", body: "Students move into hotels and cruise lines, in kitchen, front office, and housekeeping. A counsellor shares the placement note. This call does not quote a salary or collect a fee." },
  { title: "Fees", category: "fees", body: "The counsellor shares the current fee sheet on the free campus visit. This desk does not collect a fee and does not send a payment link." },
  { title: "Hostel", category: "hostel", body: "Hostel and mess details are confirmed by the counsellor during a free campus visit. This call does not send a payment link." },
  { title: "Merit scholarship", category: "scholarship", body: "Scholarships for the 2026-27 intake: Bachelor of Hotel Management (BHM), 60% or above → ₹30,000. Master of Hotel Management, 70% or above → ₹30,000. Diploma in Hotel Management, 60% → ₹10,000. PG in Hotel Management → ₹10,000. A counsellor confirms eligibility from the marksheet during counselling. This call does not collect a fee." },
  { title: "Eligibility", category: "general", body: "Bachelor of Hotel Management (BHM): +2 with minimum 50%. Master of Hotel Management: Graduation with minimum 45%. Diploma in Hotel Management: Can be pursued after 10th or +2. PG in Hotel Management: Graduation." },
  { title: "Documents", category: "documents", body: "After a campus visit, the counsellor shares a checklist: 10th and 12th marksheets, a photo, a government ID, and a transfer certificate." },
  { title: "Important dates", category: "dates", body: "The admission season is 2026-27. Campus visits are 9:00 to 17:00 IST on weekdays. A counsellor confirms the joining date." },
  { title: "Campus", category: "general", body: "Xavier Hotel Management is in Bhubaneswar. A free campus visit can be booked on the call. The exact address is shared by the counsellor. Any fee is handled later by a counsellor, not on this call." },
  { title: "How to apply", category: "general", body: "The phone call itself is the enquiry. The bot notes name, course, city, class 12, stream, parents, fee comfort, intake, and campus visit. A counsellor confirms the visit. No fee is taken on the call." },
  { title: "Practical training", category: "general", body: "Students practice kitchen, front office, and housekeeping. The counsellor explains industrial training on the campus visit." },
  { title: "Parents", category: "general", body: "Parents can join the free campus visit and hear the course, hostel, and fee sheet from the counsellor." },
];

