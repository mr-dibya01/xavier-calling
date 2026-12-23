import { feeAnswer } from "./fees";
import { voiceOpenChat } from "./runtime-secrets";

export type Lang = "or" | "hi" | "en";

export function langEnum(language: Lang | "auto"): "OR" | "HI" | "EN" | "AUTO" {
  if (language === "or") return "OR";
  if (language === "hi") return "HI";
  if (language === "en") return "EN";
  return "AUTO";
}

export function fromEnum(value: string | null | undefined): Lang | "auto" {
  if (value === "OR") return "or";
  if (value === "HI") return "hi";
  if (value === "EN") return "en";
  return "auto";
}

export function sarvamCode(language: Lang | "auto"): string {
  if (language === "or") return "or-IN";
  if (language === "hi") return "hi-IN";
  if (language === "en") return "en-IN";
  return "auto";
}

const STT_CODES = new Set([
  "auto", "hi-IN", "bn-IN", "kn-IN", "ml-IN", "mr-IN", "or-IN", "pa-IN", "ta-IN", "te-IN", "en-IN",
  "gu-IN", "as-IN", "ur-IN", "ne-IN", "kok-IN", "ks-IN", "sd-IN", "sa-IN", "sat-IN", "mni-IN", "brx-IN", "mai-IN", "doi-IN",
]);

/** Sarvam realtime STT. `unknown` and `od-IN` are rejected by the socket. Hear EN/HI/OR with `auto`; TTS language is separate. */
export function sttLanguageCode(configured = process.env.SARVAM_STT_LANGUAGE, _language?: Lang | "auto") {
  const value = (configured || "auto").trim();
  if (!value || value === "unknown") return "auto";
  if (value === "od-IN" || value === "or") return "or-IN";
  return STT_CODES.has(value) ? value : "auto";
}

/** Outbound call language. Hindi, Odia, or English on the lead wins. Otherwise Hindi. */
export function outboundCallLanguage(leadLanguage?: string | null): "OR" | "HI" | "EN" {
  const value = (leadLanguage || "").trim().toUpperCase();
  if (value === "HI" || value === "EN" || value === "OR") return value;
  return "HI";
}

/** Default spoken language for a new call is Hindi. Desk setting can choose Odia or English. */
export function startCallLanguage(configured?: string | null): Lang {
  const value = (configured || "").trim().toLowerCase();
  if (value === "or" || value === "odia" || value === "od") return "or";
  if (value === "en" || value === "english") return "en";
  return "hi";
}

export function spokenLanguage(language: Lang | "auto"): Lang {
  return language === "auto" ? "hi" : language;
}

export function languageName(language: Lang | "auto"): string {
  if (language === "or") return "Odia";
  if (language === "hi") return "Hindi";
  if (language === "en") return "English";
  return "the caller's language";
}

export function detectLanguage(text: string): Lang | null {
  const spoken = text.trim();
  if (!spoken) return null;
  if (/[\u0B00-\u0B7F]/.test(spoken)) return "or";
  if (/[\u0900-\u097F]/.test(spoken)) return "hi";
  if (/\b(odia|odisha|ଓଡ଼ିଆ)\b/i.test(spoken) || /ଓଡ଼ିଆ/.test(spoken)) return "or";
  if (/\b(hindi|हिंदी)\b/i.test(spoken)) return "hi";
  if (/\benglish\b/i.test(spoken)) return "en";
  if (/\b(kya|haan+|nahi+|aap|namaste|theek|kaise|kahan|kaha|kaun|konsa|batao|bataiye|mera|naam|hai|bol|rahe|ho|kitna|kidhar|mujhe|mein|bhai|yaar|chahiye|hoon|samajh|samjhao|karo|karna|kyun|kyu|matlab|accha|achha|suno)\b/i.test(spoken)) {
    return "hi";
  }
  if (/\b(the|what|who|where|how|yes|hello|please|which|your|from|interested|course|fees|name|calling|this|that|good|time|hotel|management|diploma|bachelor)\b/i.test(spoken)) {
    return "en";
  }
  return null;
}

/** Switch only when the caller asks for a language. Yes, hello, and course names stay on the current one. */
export function resolveCallLanguage(current: Lang | "auto", text: string): Lang | "auto" {
  const spoken = text.trim();
  if (!spoken) return current;
  if (/\u0b13\u0b21\u0b3c?\u0b3f\u0b06\u0b30\u0b47|\bodia\s*(re|mein|main|bolo|bol)\b|\bin odia\b|\bspeak odia\b/i.test(spoken)) return "or";
  if (/\u0939\u093f\u0902\u0926\u0940 \u092e\u0947\u0902|\u0939\u093f\u0928\u094d\u0926\u0940 \u092e\u0947\u0902|\bhindi\s*(mein|main|bolo|bol|samjhao|samjha)\b|\bin hindi\b|\bspeak hindi\b/i.test(spoken)) return "hi";
  if (/\benglish\s*(mein|main|bolo|bol)\b|\bangrezi\s*(mein|main|bolo|bol)\b|\bin english\b|\bspeak english\b/i.test(spoken)) return "en";
  return current;
}

function spokenCollegeLabel(college: string) {
  return college.trim().split(/\s+/)[0] || college;
}

const copy = {
  notice: {
    en: "This call is recorded for admission follow-up.",
    hi: "यह कॉल एडमिशन फॉलो-अप के लिए रिकॉर्ड की जा रही है।",
    or: "ଏହି କଲ୍ ଆଡମିଶନ ଫଲୋଅପ୍ ପାଇଁ ରେକର୍ଡ କରାଯାଉଛି।",
  },
  greet: {
    en: (college: string) => `Hello, I'm Romi Mohanty from ${spokenCollegeLabel(college)} admissions. I’m the AI assistant.`,
    hi: (college: string) => `नमस्ते! मैं रोमी मोहंती, ${spokenCollegeLabel(college)} की एआई एडमिशन असिस्टेंट हूँ।`,
    or: (college: string) => `ନମସ୍କାର, ମୁଁ ରୋମୀ ମହାନ୍ତି, ଏଆଇ ଆଡମିଶନ ସହାୟିକା, ${spokenCollegeLabel(college)} admissions।`,
  },
  openGreet: {
    en: (college: string) => `Hello! I'm Romi Mohanty, the AI admissions assistant at ${spokenCollegeLabel(college)}. How can I help?`,
    hi: (college: string) => `नमस्ते! मैं रोमी मोहंती, ${spokenCollegeLabel(college)} की एआई एडमिशन असिस्टेंट हूँ। बताइए, आप क्या जानना चाहेंगे?`,
    or: (college: string) => `ନମସ୍କାର। ମୁଁ ରୋମୀ ମହାନ୍ତି, ଏଆଇ ଆଡମିଶନ ସହାୟିକା, ${spokenCollegeLabel(college)} ରୁ। ଯାହା ଜାଣିବାକୁ ଚାହୁଁଛନ୍ତି, ଖୋଲାଖୋଲି ପଚାରନ୍ତୁ।`,
  },
  nightGreet: {
    en: (college: string) => `Namaste. This is the night line at ${college}.`,
    hi: (college: string) => `नमस्ते। यह ${college} की night line है।`,
    or: (college: string) => `ନମସ୍କାର। ଏହା ${college} ର ରାତି ଲାଇନ୍।`,
  },
  ask: {
    availability: {
      en: "Is this a good time to talk?",
      hi: "क्या अभी दो मिनट बात हो सकती है?",
      or: "ଏଇଟା ଠିକ୍ ଟାଇମ୍ କି କଥା ହେବାର?",
    },
    openHelp: {
      en: "I'm right here with you.",
      hi: "मैं यहीं हूँ।",
      or: "ମୁଁ ଏଠାରେ ଅଛି।",
    },
    intent: {
      en: "I can answer anything about the courses. What would you like to know?",
      hi: "\u0915\u094B\u0930\u094D\u0938 \u092F\u093E \u0915\u094B\u0908 \u092D\u0940 \u0938\u0935\u093E\u0932 \u092A\u0942\u091B \u0938\u0915\u0924\u0947 \u0939\u0948\u0902\u0964 \u0906\u092A \u0915\u094D\u092F\u093E \u091C\u093E\u0928\u0928\u093E \u091A\u093E\u0939\u0924\u0947 \u0939\u0948\u0902?",
      or: "କୋର୍ସ ବିଷୟରେ ଯାହା ପଚାରିବେ ମୁଁ କହିପାରିବି। ଆପଣ କଣ ଜାଣିବାକୁ ଚାହୁଁଛନ୍ତି?",
    },
    laterCall: {
      en: "Should I save a call for when you reach class 12?",
      hi: "\u0915\u094D\u092F\u093E class 12 \u092E\u0947\u0902 \u0906\u0928\u0947 \u092A\u0930 call save \u0915\u0930 \u0926\u0942\u0901?",
      or: "ଦ୍ୱାଦଶ ଶ୍ରେଣୀରେ ପହଞ୍ଚିଲେ କଲ୍ ସେଭ୍ କରିବି କି?",
    },
    name: {
      en: "May I know your full name?",
      hi: "आपका पूरा नाम क्या है?",
      or: "ଆପଣଙ୍କ ପୂରା ନାମ କଣ?",
    },
    studyClass: {
      en: "Which class are you studying in now?",
      hi: "आप अभी किस क्लास में पढ़ रहे हैं?",
      or: "ଆପଣ ଏବେ କେଉଁ କ୍ଲାସରେ ପଢ଼ୁଛନ୍ତି?",
    },
    interest: {
      en: "Are you interested in this course?",
      hi: "क्या आपको इस कोर्स में रुचि है?",
      or: "ଏହି କୋର୍ସରେ ଆପଣଙ୍କର ଆଗ୍ରହ ଅଛି କି?",
    },
    city: {
      en: "Which city are you calling from?",
      hi: "आप किस शहर से बोल रहे हैं?",
      or: "ଆପଣ କେଉଁ ସହରରୁ କଥା ହେଉଛନ୍ତି?",
    },
    stream: {
      en: "What was your 12th stream, for example PCM or PCB?",
      hi: "आपकी 12th की स्ट्रीम क्या थी, जैसे PCM या PCB?",
      or: "ଆପଣଙ୍କ ଦ୍ୱାଦଶ ଷ୍ଟ୍ରିମ୍ କଣ ଥିଲା, ଯେମିତି PCM କିମ୍ବା PCB?",
    },
    percentage: {
      en: "Have you passed class 12, or are you still appearing?",
      hi: "क्या आपने 12th pass कर ली है, या अभी appearing हैं?",
      or: "ଆପଣ ଦ୍ୱାଦଶ ପାସ କରିଛନ୍ତି, ନା ଏବେ ପରୀକ୍ଷା ଦେଉଛନ୍ତି?",
    },
    course: {
      en: "Which course are you interested in?",
      hi: "आप किस कोर्स में रुचि रखते हैं?",
      or: "ଆପଣ କେଉଁ କୋର୍ସରେ ଆଗ୍ରହୀ?",
    },
    intake: {
      en: "Are you thinking of joining this year, or next year?",
      hi: "क्या आप इस साल join करने की सोच रहे हैं, या अगले साल?",
      or: "ଆପଣ ଏହି ବର୍ଷ ଯୋଗ ଦେବାକୁ ଭାବୁଛନ୍ତି, ନା ଆସନ୍ତା ବର୍ଷ?",
    },
    parent: {
      en: "Have you discussed this admission with your parents?",
      hi: "क्या आपने यह admission अपने माता-पिता से discuss किया है?",
      or: "ଆପଣ ଏହି ଆଡମିଶନ ବିଷୟରେ ବାପା ମା ସହିତ ଆଲୋଚନା କରିଛନ୍ତି କି?",
    },
    parentDiscussed: {
      en: "Have you discussed this admission with your parents?",
      hi: "क्या आपने यह admission अपने माता-पिता से discuss किया है?",
      or: "ଆପଣ ଏହି ଆଡମିଶନ ବିଷୟରେ ବାପା ମା ସହିତ ଆଲୋଚନା କରିଛନ୍ତି କି?",
    },
    parentAgree: {
      en: "Have your parents agreed that you may join this programme?",
      hi: "क्या आपके माता-पिता इस प्रोग्राम में join करने के लिए सहमत हैं?",
      or: "ଆପଣଙ୍କ ବାପା ମା ଏହି ପ୍ରୋଗ୍ରାମରେ ଯୋଗ ଦେବା ପାଇଁ ରାଜି ଅଛନ୍ତି କି?",
    },
    parentAgreeRetry: {
      en: "Are your parents supportive of this admission?",
      hi: "क्या माता-पिता इस admission के लिए supportive हैं?",
      or: "ଆପଣଙ୍କ ବାପା ମା ଆଡମିଶନ ପାଇଁ ରାଜି ଅଛନ୍ତି କି?",
    },
    nextAction: {
      en: "Your details are with a counsellor. They will contact you.",
      hi: "आपकी details counsellor के पास हैं। वे आपको contact करेंगे।",
      or: "ଆପଣଙ୍କ ବିବରଣୀ କାଉନସେଲର ପାଖରେ ଅଛି। ସେ ଆପଣଙ୍କୁ ଯୋଗାଯୋଗ କରିବେ।",
    },
    nextActionVisit: {
      en: "Your details are with a counsellor. They will contact you about the campus visit.",
      hi: "आपकी details counsellor के पास हैं। campus visit के लिए वे आपको contact करेंगे।",
      or: "ଆପଣଙ୍କ ବିବରଣୀ କାଉନସେଲର ପାଖରେ ଅଛି। କ୍ୟାମ୍ପସ ଭିଜିଟ ପାଇଁ ସେ ଆପଣଙ୍କୁ ଯୋଗାଯୋଗ କରିବେ।",
    },
    nextActionNoVisit: {
      en: "Your details are with a counsellor. They will contact you.",
      hi: "आपकी details counsellor के पास हैं। वे आपको contact करेंगे।",
      or: "ଆପଣଙ୍କ ବିବରଣୀ କାଉନସେଲର ପାଖରେ ଅଛି। ସେ ଆପଣଙ୍କୁ ଯୋଗାଯୋଗ କରିବେ।",
    },
    budget: {
      en: "I have sent your details to the counsellor. The counsellor will contact you about fees. Is that all right?",
      hi: "मैंने आपकी डिटेल counsellor को भेज दी है। Counsellor फीस के बारे में आपसे संपर्क करेंगे। ठीक है?",
      or: "ମୁଁ ଆପଣଙ୍କ ଡିଟେଲ୍ କାଉନସେଲରଙ୍କୁ ପଠାଇଦେଲି। କାଉନସେଲର ଫି ପାଇଁ ଆପଣଙ୍କୁ ଯୋଗାଯୋଗ କରିବେ। ଠିକ୍ କି?",
    },
    visit: {
      en: "Would you like a free campus visit?",
      hi: "क्या आप मुफ्त campus visit चाहेंगे?",
      or: "ଆପଣ ମାଗଣା କ୍ୟାମ୍ପସ ଭିଜିଟ ଚାହିଁବେ କି?",
    },
    visitWhen: {
      en: "Which date and time works for the campus visit?",
      hi: "campus visit के लिए कौन सी तारीख और समय ठीक रहेगा?",
      or: "କ୍ୟାମ୍ପସ ଭିଜିଟ ପାଇଁ କେଉଁ ତାରିଖ ଏବଂ ସମୟ ଠିକ୍ ରହିବ?",
    },
    morning: {
      en: "A counsellor will call you after 9 in the morning.",
      hi: "counsellor सुबह 9 बजे के बाद कॉल करेंगे।",
      or: "କାଉନସେଲର ସକାଳ 9 ପରେ କଲ୍ କରିବେ।",
    },
    nightFees: {
      en: "I have sent your details to the counsellor. The counsellor will contact you about fees.",
      hi: "मैंने आपकी डिटेल counsellor को भेज दी है। Counsellor फीस के बारे में आपसे संपर्क करेंगे।",
      or: "ମୁଁ ଆପଣଙ୍କ ଡିଟେଲ୍ କାଉନସେଲରଙ୍କୁ ପଠାଇଦେଲି। କାଉନସେଲର ଫି ପାଇଁ ଆପଣଙ୍କୁ ଯୋଗାଯୋଗ କରିବେ।",
    },
  },
  notInterested: {
    en: "It was good talking with you. Have a good day. Thank you.",
    hi: "आपसे थोड़ी बात करके अच्छा लगा। आपका दिन शुभ हो, धन्यवाद।",
    or: "ଆପଣଙ୍କ ଟିକେ କଥା ହେଇ ଭଲ ଲାଗିଲା। ଆପଣଙ୍କ ଦିନ ଶୁଭମୟ ହେଉ, ଧନ୍ୟବାଦ।",
  },
  collegeIntro: {
    en: "Xavier in Bhubaneswar has hotel courses for 2026 to 27.",
    hi: "Bhubaneswar के Xavier में 2026-27 के होटल कोर्स हैं।",
    or: "ଭୁବନେଶ୍ୱରର Xavier ରେ 2026 ରୁ 27 ପାଇଁ ହୋଟେଲ କୋର୍ସ ଅଛି।",
  },
  feeHandoff: {
    en: "I have sent your details to the counsellor. The counsellor will contact you.",
    hi: "मैंने आपकी डिटेल counsellor को भेज दी है। Counsellor आपसे संपर्क करेंगे।",
    or: "ମୁଁ ଆପଣଙ୍କ ଡିଟେଲ୍ କାଉନସେଲରଙ୍କୁ ପଠାଇଦେଲି। କାଉନସେଲର ଆପଣଙ୍କୁ ଯୋଗାଯୋଗ କରିବେ।",
  },
  hot: {
    en: (course: string) =>
      `You match the eligibility we have on file for ${course}. I am marking you as an interested student and connecting a counsellor.`,
    hi: (course: string) =>
      `${course} के लिए हमारी फाइल के हिसाब से आप eligible हैं। मैं आपको interested मार्क करके counsellor से जोड़ रही हूँ।`,
    or: (course: string) =>
      `${course} ପାଇଁ ଆମ ରେକର୍ଡ ଅନୁସାରେ ଆପଣ ଯୋଗ୍ୟ। ମୁଁ ଆପଣଙ୍କୁ ଆଗ୍ରହୀ ଚିହ୍ନଟ କରି କାଉନସେଲର ସହିତ ଯୋଡ଼ୁଛି।`,
  },
  warm: {
    en: "I have saved your interest. A few details are still open, so I am marking this as a warm lead and scheduling a follow-up.",
    hi: "मैंने आपकी रुचि सेव कर दी है। कुछ विवरण बाकी हैं, इसलिए यह warm lead है और मैं फॉलो-अप रख रही हूँ।",
    or: "ଆପଣଙ୍କ ଆଗ୍ରହ ସେଭ୍ ହେଲା। କିଛି ବିବରଣୀ ବାକି ଅଛି, ତେଣୁ ଏହା ୱାର୍ମ ଲିଡ୍ ଏବଂ ମୁଁ ଫଲୋଅପ୍ ରଖୁଛି।",
  },
  coldEligible: {
    en: "On the published eligibility, this course is not a match. I can note another course, or a counsellor can confirm.",
    hi: "जो eligibility लिखी है, उसके हिसाब से यह कोर्स मैच नहीं करता। दूसरा कोर्स नोट कर सकती हूँ, या counsellor पुष्टि करेंगे।",
    or: "ଲେଖାଥିବା ଯୋଗ୍ୟତା ଅନୁସାରେ ଏହି କୋର୍ସ ମେଳ ଖାଉ ନାହିଁ। ଅନ୍ୟ କୋର୍ସ ନୋଟ୍ କରିପାରିବି, କିମ୍ବା କାଉନସେଲର ନିଶ୍ଚିତ କରିବେ।",
  },
  callback: {
    en: "I have scheduled a follow-up call. A counsellor will reach you then.",
    hi: "मैंने फॉलो-अप कॉल तय कर दी है। counsellor तब आपको कॉल करेंगे।",
    or: "ମୁଁ ଫଲୋଅପ୍ କଲ୍ ରଖିଦେଲି। କାଉନସେଲର ସେତେବେଳେ ଆପଣଙ୍କୁ କଲ୍ କରିବେ।",
  },
  transfer: {
    en: (name: string) => `I am connecting you to counsellor ${name}.`,
    hi: (name: string) => `मैं आपको counsellor ${name} से जोड़ रही हूँ।`,
    or: (name: string) => `ମୁଁ ଆପଣଙ୍କୁ କାଉନସେଲର ${name} ସହିତ ଯୋଡ଼ୁଛି।`,
  },
  transferFail: {
    en: (name: string) =>
      `I could not bridge this call to ${name}. They will call you back, and I have kept a follow-up on the desk.`,
    hi: (name: string) =>
      `इस कॉल को ${name} तक जोड़ नहीं पाई। वे आपको वापस कॉल करेंगे, और मैंने डेस्क पर फॉलो-अप रख दिया है।`,
    or: (name: string) =>
      `ଏହି କଲ୍ କୁ ${name} ପର୍ଯ୍ୟନ୍ତ ଯୋଡ଼ି ପାରିଲି ନାହିଁ। ସେ ଆପଣଙ୍କୁ ଫେରି କଲ୍ କରିବେ, ଏବଂ ମୁଁ ଡେସ୍କରେ ଫଲୋଅପ୍ ରଖିଛି।`,
  },
  noCounsellor: {
    en: "No counsellor is free right now. I have booked a follow-up so someone calls you back.",
    hi: "अभी कोई counsellor खाली नहीं है। मैंने फॉलो-अप बुक कर दिया है ताकि कोई आपको कॉल करे।",
    or: "ଏବେ କୌଣସି କାଉନସେଲର ଖାଲି ନାହାନ୍ତି। ମୁଁ ଫଲୋଅପ୍ ରଖିଛି ଯାହାଫଳରେ କେହି ଆପଣଙ୍କୁ କଲ୍ କରିବେ।",
  },
  identity: {
    en: (college: string, city = "Bhubaneswar") => `Hello, I'm Romi Mohanty from ${college} admissions in ${city}.`,
    hi: (college: string, city = "Bhubaneswar") => `नमस्ते, मैं रोमी मोहंती हूँ। ${college} admissions, ${city} से बात कर रही हूँ।`,
    or: (college: string, city = "Bhubaneswar") => `ନମସ୍କାର, ମୁଁ ରୋମୀ ମହାନ୍ତି। ${college} ଆଡମିଶନ, ${city}ରୁ କଥା ହେଉଛି।`,
  },
  whereFrom: {
    en: (college: string, city = "Bhubaneswar") => `I'm calling from ${college} in ${city}.`,
    hi: (college: string, city = "Bhubaneswar") => `\u092E\u0948\u0902 ${college}, ${city} \u0938\u0947 \u092C\u093E\u0924 \u0915\u0930 \u0930\u0939\u0940 \u0939\u0942\u0901\u0964`,
    or: (college: string, city = "Bhubaneswar") => `\u0B2E\u0B41\u0B01 ${college}, ${city}ରୁ \u0B15\u0B25\u0B3E \u0B39\u0B47\u0B09\u0B1B\u0B3F\u0964`,
  },
  casual: {
    en: "I'm doing well, thank you for asking. What would you like to know about admission?",
    hi: "मैं बिल्कुल ठीक हूँ, पूछने के लिए शुक्रिया। एडमिशन के बारे में क्या जानना है?",
    or: "ମୁଁ ଭଲ ଅଛି, ପଚାରିଥିବାରୁ ଧନ୍ୟବାଦ। ଆଡମିଶନ ବିଷୟରେ କଣ ଜାଣିବେ?",
  },
  food: {
    en: "I don't eat. I'm Romi Mohanty, the admission voice. Ask me about the course or the campus.",
    hi: "मैं खाना नहीं खाती। मैं रोमी मोहंती हूँ, एडमिशन की आवाज़। कोर्स या कैंपस के बारे में पूछ लीजिए।",
    or: "ମୁଁ ଖାଇବା ନାହିଁ। ମୁଁ ରୋମୀ ମହାନ୍ତି, ଏଆଇ ଆଡମିଶନ ସହାୟିକା, ଆଡମିଶନ ସ୍ୱର। କୋର୍ସ କି କ୍ୟାମ୍ପସ ବିଷୟରେ ପଚାରନ୍ତୁ।",
  },
  backToAdmission: {
    en: "That was four light questions. Let's talk sweetly about admission. Ask about the course, the campus, or eligibility.",
    hi: "हल्की बातें चार बार हो चुकीं। अब प्यार से एडमिशन की बात करते हैं। कोर्स, कैंपस या एलिजिबिलिटी पूछ लीजिए।",
    or: "ହାଲୁକା କଥା ଚାରି ଥର ହେଲା। ଏବେ ମିଠା ଆଡମିଶନ କଥା କରିବା। କୋର୍ସ, କ୍ୟାମ୍ପସ କି ଯୋଗ୍ୟତା ପଚାରନ୍ତୁ।",
  },
  unknown: {
    en: "I do not have that on the college file. A counsellor will confirm it.",
    hi: "यह कॉलेज फाइल में नहीं है। counsellor पुष्टि करेंगे।",
    or: "ଏହା କଲେଜ ଫାଇଲରେ ନାହିଁ। କାଉନସେଲର ନିଶ୍ଚିତ କରିବେ।",
  },
  didNotCatch: {
    en: "That was not clear. Please say it again.",
    hi: "\u092F\u0939 \u0915\u094D\u0932\u093F\u092F\u0930 \u0928\u0939\u0940\u0902 \u0939\u0941\u0906\u0964 \u091C\u093C\u0930\u093E \u092B\u093F\u0930 \u0938\u0947 \u092C\u0924\u093E\u0907\u090F\u0964",
    or: "ଏହା ସ୍ପଷ୍ଟ ହେଲା ନାହିଁ। ଥରେ କୁହନ୍ତୁ।",
  },
  boundary: {
    en: "I won't use that language. I'll keep this kind. Ask me about the course whenever you like.",
    hi: "ऐसी भाषा नहीं चलेगी। मैं प्यार से बात रखूँगी। कोर्स के बारे में जब चाहें पूछ लीजिए।",
    or: "ଏମିତି ଭାଷା ଚାଲିବ ନାହିଁ। ମୁଁ ମିଠା କଥା ରଖିବି। କୋର୍ସ ବିଷୟରେ ପଚାରନ୍ତୁ।",
  },
  askAgain: {
    en: "I can talk about that. Please ask me once more, in one short line.",
    hi: "मैं इस पर बात कर सकती हूँ। एक छोटी लाइन में एक बार और पूछिए।",
    or: "ମୁଁ ଏ କଥା କରିପାରିବି। ଗୋଟିଏ ଛୋଟ ଲାଇନରେ ଥରେ ପଚାରନ୍ତୁ।",
  },
  earlyClass: {
    en: (level: string) => `Admission starts once class 12 is passed or you are appearing for it. Class ${level} is too early for this year's seat.`,
    hi: (level: string) => `Admission tab hota hai jab 12th pass ho ya 12th appearing ho. Class ${level} mein is saal ki seat nahi khulti.`,
    or: (level: string) => `ଆଡମିଶନ ସେତେବେଳେ ହେବ ଯେତେବେଳେ ଦ୍ୱାଦଶ ପାସ ହେଇଯିବ କିମ୍ବା ପରୀକ୍ଷା ଦେଉଥିବେ। କ୍ଲାସ ${level} ରେ ଏ ବର୍ଷର ସିଟ ଖୋଲିନାହିଁ।`,
  },
  anotherWay: {
    en: "Let me try a different explanation. Tell me the part that is still unclear.",
    hi: "मैं दूसरे तरीके से समझाती हूँ। जो हिस्सा अब भी अटका है, वही बताइए।",
    or: "ମୁଁ ଅନ୍ୟ ଭାବେ ବୁଝାଇବି। ଯେଉଁ ଭାଗ ଅଟକି ରହିଲା, ସେଇଟା କୁହନ୍ତୁ।",
  },
  goodbye: {
    en: "Thank you. The admission desk has your details. Goodbye.",
    hi: "धन्यवाद। एडमिशन डेस्क के पास आपके विवरण हैं। नमस्ते।",
    or: "ଧନ୍ୟବାଦ। ଆଡମିଶନ ଡେସ୍କ ପାଖରେ ଆପଣଙ୍କ ବିବରଣୀ ଅଛି। ନମସ୍କାର।",
  },
  saved: {
    en: "I have saved that.",
    hi: "मैंने यह सेव कर लिया।",
    or: "ମୁଁ ଏହା ସେଭ୍ କରିଦେଲି।",
  },
  listening: {
    en: "I'm listening.",
    hi: "मैं सुन रही हूँ।",
    or: "ମୁଁ ଶୁଣୁଛି।",
  },
  silence: {
    checkIn: {
      en: "Hello, can you hear me?",
      hi: "Hello, kya aap meri awaaz sun pa rahe hain?",
      or: "Hello, ଆପଣ ମୋ ସ୍ୱର ଶୁଣି ପାରୁଛନ୍ତି କି?",
    },
    retry: {
      en: "Sorry, once more?",
      hi: "एक बार और?",
      or: "ଥରେ ଆଉ?",
    },
    offer: {
      en: "Would you like to continue this call, or shall we stop here?",
      hi: "क्या आप यह कॉल जारी रखना चाहते हैं, या यहीं रोक दें?",
      or: "ଆପଣ ଏହି କଲ୍ ଜାରି ରଖିବେ, ନା ଏଠି ବନ୍ଦ କରିବା?",
    },
  },
} as const;

export type OpeningOptions = {
  night?: boolean;
  recorded?: boolean;
  openChat?: boolean;
};

/**
 * Short spoken opening plus permission to continue.
 * Exotel trial numbers play their own PIN/welcome clip before this audio.
 * That clip is an Exotel limitation, not an LLM or greeting bug.
 */
export function openingLine(language: Lang | "auto", college: string, nightOrOpts: boolean | OpeningOptions = false): string {
  const opts: OpeningOptions = typeof nightOrOpts === "object" ? nightOrOpts : { night: nightOrOpts };
  const spoken: Lang = spokenLanguage(language);
  const notice = opts.recorded ? `${copy.notice[spoken]} ` : "";
  if (opts.openChat ?? voiceOpenChat()) {
    return `${notice}${copy.openGreet[spoken](college)}`.replace(/\s+/g, " ").trim();
  }
  const intro = opts.night ? copy.nightGreet[spoken](college) : copy.greet[spoken](college);
  const ask = copy.ask.availability[spoken];
  return `${notice}${intro} ${ask}`.replace(/\s+/g, " ").trim();
}

export const say = copy;

export function line(language: Lang, group: keyof typeof copy.ask): string {
  return copy.ask[group][language];
}

export type CourseFact = {
  name: string;
  duration?: string | null;
  description?: string | null;
  fees?: string | null;
};

/** Spoken catalogue before the first “which course” ask. Names and duration only. */
export const OFFERED_COURSES: CourseFact[] = [
  { name: "Bachelor of Hotel Management", duration: "3 years" },
  { name: "Diploma in Hotel Management", duration: "1 year" },
];

export function spokenCourses(language: Lang, courses: CourseFact[], focus?: string | null): string {
  const wanted = (focus || "").toLowerCase();
  const match = wanted
    ? courses.find((course) => course.name.toLowerCase() === wanted)
      || courses.find((course) => wanted.includes(course.name.toLowerCase()) || course.name.toLowerCase().includes(wanted))
    : null;
  if (match) return spokenOneCourse(language, match, true);
  return spokenCourseList(language, courses);
}

export function spokenFees(language: Lang, _courses: CourseFact[]): string {
  return feeAnswer("all fees", language, true);
}

function spokenOneCourse(language: Lang, course: CourseFact, current: boolean): string {
  const duration = course.duration ? course.duration : "";
  if (language === "or") {
    const lead = current ? `ଆମେ ${course.name} କଥା ହେଉ।` : course.name;
    return [lead, duration ? `${duration}.` : ""].filter(Boolean).join(" ").replace(/\s+/g, " ").trim();
  }
  if (language === "hi") {
    const lead = current ? `हम ${course.name} की बात कर रहे हैं।` : course.name;
    return [lead, duration ? `${duration}.` : ""].filter(Boolean).join(" ").replace(/\s+/g, " ").trim();
  }
  const lead = current ? `We are talking about ${course.name}.` : course.name;
  return [lead, duration ? `${duration}.` : ""].filter(Boolean).join(" ").replace(/\s+/g, " ").trim();
}

function spokenCourseList(language: Lang, courses: CourseFact[]): string {
  if (!courses.length) return language === "or" ? "କୋର୍ସ ତାଲିକା ଏବେ ନିଶ୍ଚିତ ହେବ।" : language === "hi" ? "Course list अभी confirm होगी।" : "The course list will be confirmed.";
  const bits = courses.map((course, index) => {
    const duration = course.duration ? `, ${course.duration}` : "";
    return `${index + 1}, ${course.name}${duration}`;
  });
  if (language === "or") return `Xavier ରେ ${courses.length} କୋର୍ସ ଅଛି। ${bits.join(". ")}.`;
  if (language === "hi") return `Xavier में ${courses.length} course हैं. ${bits.join(". ")}.`;
  return `Xavier has ${courses.length} courses. ${bits.join(". ")}.`;
}

