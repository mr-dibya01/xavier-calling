const ODIA_IND: Record<string, string> = {
  "\u0B05": "a", "\u0B06": "a", "\u0B07": "i", "\u0B08": "i", "\u0B09": "u", "\u0B0A": "u",
  "\u0B0B": "ri", "\u0B0F": "e", "\u0B10": "ai", "\u0B13": "o", "\u0B14": "au",
};
const ODIA_CONS: Record<string, string> = {
  "\u0B15": "k", "\u0B16": "kh", "\u0B17": "g", "\u0B18": "gh", "\u0B19": "ng",
  "\u0B1A": "ch", "\u0B1B": "chh", "\u0B1C": "j", "\u0B1D": "jh", "\u0B1E": "ny",
  "\u0B1F": "t", "\u0B20": "th", "\u0B21": "d", "\u0B22": "dh", "\u0B23": "n",
  "\u0B24": "t", "\u0B25": "th", "\u0B26": "d", "\u0B27": "dh", "\u0B28": "n",
  "\u0B2A": "p", "\u0B2B": "ph", "\u0B2C": "b", "\u0B2D": "bh", "\u0B2E": "m",
  "\u0B2F": "y", "\u0B5F": "y", "\u0B30": "r", "\u0B32": "l", "\u0B33": "l", "\u0B71": "w",
  "\u0B36": "sh", "\u0B37": "sh", "\u0B38": "s", "\u0B39": "h",
};
const ODIA_MATRA: Record<string, string> = {
  "\u0B3E": "a", "\u0B3F": "i", "\u0B40": "i", "\u0B41": "u", "\u0B42": "u", "\u0B43": "ri",
  "\u0B47": "e", "\u0B48": "ai", "\u0B4B": "o", "\u0B4C": "au",
};
const DEV_IND: Record<string, string> = {
  "\u0905": "a", "\u0906": "a", "\u0907": "i", "\u0908": "i", "\u0909": "u", "\u090A": "u",
  "\u090B": "ri", "\u090F": "e", "\u0910": "ai", "\u0913": "o", "\u0914": "au",
};
const DEV_CONS: Record<string, string> = {
  "\u0915": "k", "\u0916": "kh", "\u0917": "g", "\u0918": "gh", "\u0919": "ng",
  "\u091A": "ch", "\u091B": "chh", "\u091C": "j", "\u091D": "jh", "\u091E": "ny",
  "\u091F": "t", "\u0920": "th", "\u0921": "d", "\u0922": "dh", "\u0923": "n",
  "\u0924": "t", "\u0925": "th", "\u0926": "d", "\u0927": "dh", "\u0928": "n",
  "\u092A": "p", "\u092B": "ph", "\u092C": "b", "\u092D": "bh", "\u092E": "m",
  "\u092F": "y", "\u0930": "r", "\u0932": "l", "\u0935": "v",
  "\u0936": "sh", "\u0937": "sh", "\u0938": "s", "\u0939": "h",
};
const DEV_MATRA: Record<string, string> = {
  "\u093E": "a", "\u093F": "i", "\u0940": "i", "\u0941": "u", "\u0942": "u", "\u0943": "ri",
  "\u0947": "e", "\u0948": "ai", "\u094B": "o", "\u094C": "au",
};
const ODIA_VIRAMA = "\u0B4D";
const DEV_VIRAMA = "\u094D";

export function hasIndicScript(text: string) {
  return /[\u0900-\u097F\u0B00-\u0B7F]/.test(text);
}

function transliterateWord(word: string) {
  const chars = Array.from(word.normalize("NFC"));
  let out = "";
  for (let i = 0; i < chars.length; i += 1) {
    const ch = chars[i];
    if (ch === "\u200c" || ch === "\u200d" || ch === "\u0B3C" || ch === "\u093C") continue;
    const independent = ODIA_IND[ch] || DEV_IND[ch];
    if (independent) {
      out += independent;
      continue;
    }
    const cons = ODIA_CONS[ch] || DEV_CONS[ch];
    if (cons) {
      const next = chars[i + 1];
      const matra = next ? ODIA_MATRA[next] || DEV_MATRA[next] : undefined;
      if (matra) {
        out += cons + matra;
        i += 1;
        continue;
      }
      if (next === ODIA_VIRAMA || next === DEV_VIRAMA) {
        out += cons;
        i += 1;
        continue;
      }
      const atEnd = i === chars.length - 1;
      out += cons + (atEnd && cons !== "y" ? "" : "a");
      continue;
    }
    if (ch === "\u0B02" || ch === "\u0B01" || ch === "\u0902" || ch === "\u0901") {
      out += "n";
      continue;
    }
    if (ch === "\u0B03" || ch === "\u0903") {
      out += "h";
      continue;
    }
    if (ODIA_MATRA[ch] || DEV_MATRA[ch] || ch === ODIA_VIRAMA || ch === DEV_VIRAMA) continue;
    out += ch;
  }
  return out;
}

function titleWord(word: string) {
  if (!word) return word;
  return word.charAt(0).toUpperCase() + word.slice(1).toLowerCase();
}

export function toEnglishName(raw: string) {
  const text = raw.trim().replace(/\s+/g, " ");
  if (!text || !hasIndicScript(text)) return text;
  return text
    .split(" ")
    .map((word) => titleWord(transliterateWord(word)))
    .filter(Boolean)
    .join(" ");
}

const CITY_ALIASES: Array<[RegExp, string]> = [
  [/bhubaneswar|bhubaneshwar|bhubneshwar|bhubenswer|bbsr|ଭୁବନେଶ୍ୱର|ଭୁବନେଶ୍ଵର|भुवनेश्वर/iu, "Bhubaneswar"],
  [/cuttack|କଟକ|कटक/iu, "Cuttack"],
  [/puri|ପୁରୀ|पुरी/iu, "Puri"],
  [/rourkela|ରାଉରକେଲା|राउरकेला/iu, "Rourkela"],
  [/sambalpur|ସମ୍ବଲପୁର|संबलपुर/iu, "Sambalpur"],
  [/berhampur|brahmapur|ବ୍ରହ୍ମପୁର|बरहमपुर/iu, "Berhampur"],
  [/balasore|baleswar|ବାଲେଶ୍ୱର|ବାଲେଶ୍ଵର|बालासोर/iu, "Balasore"],
  [/bhadrak|ଭଦ୍ରକ|भद्रक/iu, "Bhadrak"],
  [/jajpur|ଯାଜପୁର|जाजपुर/iu, "Jajpur"],
  [/angul|ଅନୁଗୁଳ|ଅନୁଗୋଳ|अंगुल/iu, "Angul"],
  [/dhenkanal|ଢେଙ୍କାନାଳ|ढेंकानाल/iu, "Dhenkanal"],
  [/khordha|khurda|ଖୋର୍ଦ୍ଧା|ଖୋର୍ଧା|खोर्धा/iu, "Khordha"],
  [/kendrapara|କେନ୍ଦ୍ରାପଡ଼ା|କେନ୍ଦ୍ରାପଡା|केंद्रापड़ा/iu, "Kendrapara"],
  [/jagatsinghpur|ଜଗତସିଂହପୁର|जगतसिंहपुर/iu, "Jagatsinghpur"],
  [/koraput|କୋରାପୁଟ|कोरापुट/iu, "Koraput"],
  [/jharsuguda|ଝାରସୁଗୁଡ଼ା|ଝାରସୁଗୁଡା|झारसुगुड़ा/iu, "Jharsuguda"],
  [/baripada|ବାରିପଦା|बारीपदा/iu, "Baripada"],
  [/rayagada|ରାୟଗଡ଼ା|ରାୟଗଡା|रायगड़ा/iu, "Rayagada"],
  [/balangir|bolangir|ବଲାଙ୍ଗୀର|ବଲାଙ୍ଗିର|बलांगीर/iu, "Balangir"],
  [/kolkata|calcutta|କଲିକତା|କୋଲକାତା|कोलकाता/iu, "Kolkata"],
  [/delhi|new delhi|ଦିଲ୍ଲୀ|ନୂଆଦିଲ୍ଲୀ|दिल्ली/iu, "Delhi"],
  [/mumbai|ମୁମ୍ବାଇ|मुंबई/iu, "Mumbai"],
  [/hyderabad|ହାଇଦ୍ରାବାଦ|हैदराबाद/iu, "Hyderabad"],
  [/bengaluru|bangalore|ବେଙ୍ଗାଲୁରୁ|ବ୍ୟାଙ୍ଗାଲୋର|बेंगलुरु/iu, "Bengaluru"],
];

export function normalizeCityName(raw: string): string {
  const cleaned = raw
    .trim()
    .replace(/^[.।,!?]+|[.।,!?]+$/gu, "")
    .replace(/\s+/g, " ")
    .trim();
  if (!cleaned) return "";
  for (const [pattern, canonical] of CITY_ALIASES) {
    if (pattern.test(cleaned)) return canonical;
  }
  return toEnglishName(cleaned);
}

/**
 * Extract a city name from English, Hindi, or Odia speech/text and normalize it
 * to clean English (e.g. "ମୁଁ ଭୁବନେଶ୍ୱରରୁ କହୁଛି।" -> "Bhubaneswar").
 */
export function extractCity(text: string, allowBare = false): string | null {
  const raw = text.trim().replace(/[.।,!?]+$/gu, "").replace(/\s+/g, " ").trim();
  if (!raw) return null;

  for (const [pattern, canonical] of CITY_ALIASES) {
    if (pattern.test(raw)) return canonical;
  }

  // English: "from Cuttack", "I am from Puri", "live in Rourkela"
  const enMatch = raw.match(/\b(?:i\s+am\s+from|i'm\s+from|calling\s+from|speaking\s+from|coming\s+from|live\s+in|from)\s+([\p{L}\p{M}]+(?:\s+[\p{L}\p{M}]+)?)/iu)?.[1];
  if (enMatch) return normalizeCityName(enMatch) || null;

  // Odia: "ମୁଁ <city>ରୁ କହୁଛି" / "<city>ରୁ କହୁଛି" / "<city>ରୁ"
  const orMatch = raw.match(/^(?:ମୁଁ\s+|ମୋ\s+ଘର\s+|ମୋ\s+ସହର\s+)?([\p{L}\p{M}]+?)(?:ରୁ|ଠାରୁ)(?:\s+(?:କହୁଛି|କହୁଚି|ଆସୁଛି))?$/u)?.[1];
  if (orMatch && orMatch.length >= 2) return normalizeCityName(orMatch) || null;

  // Hindi: "मैं <city> से बोल रहा हूँ" / "<city> से"
  const hiMatch = raw.match(/^(?:मैं\s+|मेरा\s+शहर\s+|मेरा\s+घर\s+)?([\p{L}\p{M}]+?)\s+से(?:\s+(?:बोल\s+रहा\s+हूँ|बोल\s+रही\s+हूँ|हूँ|हूं))?$/u)?.[1];
  if (hiMatch && hiMatch.length >= 2) return normalizeCityName(hiMatch) || null;

  if (allowBare) {
    const words = raw.split(/\s+/).filter(Boolean);
    if (words.length >= 1 && words.length <= 2 && raw.length >= 3 && raw.length <= 40) {
      if (/^(yes|no|haan|han|nahi|na|nain|ok|okay|hello|hi|namaste|namaskar|ହଁ|ନା|ନାଇଁ|हाँ|नहीं)$/iu.test(raw)) {
        return null;
      }
      return normalizeCityName(raw) || null;
    }
  }

  return null;
}
