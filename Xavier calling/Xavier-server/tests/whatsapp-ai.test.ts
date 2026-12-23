import assert from "node:assert/strict";
import test from "node:test";
import type { Desk } from "../packages/agent/src/execute";
import {
  cleanWhatsAppProfileName,
  detectWhatsAppIntent,
  detectWhatsAppLanguage,
  extractWhatsAppEntities,
  guardWhatsAppText,
  isPlaceholderStudentName,
  isProtectedDemoLead,
  isWhatsAppOptOut,
  runWhatsAppTurn,
} from "../packages/agent/src/whatsapp-answer";

function mockDesk(overrides?: Partial<Desk>): Desk {
  return {
    collegeName: "Xavier Hotel Management",
    collegeCity: "Bhubaneswar",
    collegeAddress: "",
    collegeWebsite: "",
    academicYear: "2026-27",
    defaultLanguage: "or",
    voiceOpenChat: "false",
    feeSummary:
      "Bachelor of Hotel Management: Annual tuition ₹85,000. Hostel ₹45,000/yr including food. No online fee payment is taken on this desk; admission fees are accepted solely in-person at the campus accounts counter.",
    hostelSummary: "Separate AC/Non-AC hostels for boys and girls with 24/7 security, hygienic cafeteria, and Wi-Fi.",
    scholarshipNote: "Merit scholarships available for students with >80% in 12th standard.",
    alumniStory: "Our alumni work across Taj, Oberoi, Marriott, and ITC hotels across India and abroad.",
    documentList: "10th Marksheet, 12th Marksheet/Admit card, Transfer Certificate, 4 passport photos, Aadhaar card.",
    brochureUrl: "https://xavier.example.edu/brochure-2026.pdf",
    catalogUrl: "https://xavier.example.edu/catalog-2026.pdf",
    eventsNote: "Open Day & Culinary Workshop this Friday at 11:00 AM on the Bhubaneswar campus.",
    callingStart: 9,
    callingEnd: 20,
    exoPhone: "09513886363",
    callVoice: "priya",
    agentField: "education",
    courses: [
      {
        id: "c_bhm",
        name: "Bachelor of Hotel Management",
        eligibility: "12th in any stream with at least 50%, passed or appearing.",
        fees: "Counsellor shares the current fee sheet on the campus visit.",
        duration: "3 years",
        seats: "120",
        intake: "2026-27",
        description: "Hotel operations, kitchen, and front office on the Bhubaneswar campus. Hotel and cruise careers.",
      },
      {
        id: "c_dip",
        name: "Diploma in Hotel Management",
        eligibility: "12th in any stream with at least 45%, passed or appearing.",
        fees: "Counsellor shares the current fee sheet on the campus visit.",
        duration: "1 year",
        seats: "40",
        intake: "2026-27",
        description: "Shorter hotel-management diploma. Combined seats with the degree programme are 160.",
      },
    ],
    articles: [],
    counsellors: [{ id: "couns_1", name: "Anita", phone: "+919900000001", available: true }],
    ...overrides,
  };
}

const offlineLlm = async () => "";

test("removes mandatory 'This is not a payment' suffix from ordinary messages while blocking payment links & invented fees", () => {
  const ordinary = guardWhatsAppText("Campus visits are free Monday to Friday. This is not a payment.");
  assert.equal(ordinary, "Campus visits are free Monday to Friday.");
  assert.doesNotMatch(ordinary, /not a payment/i);

  const paymentLink = guardWhatsAppText("Pay now on Razorpay using this payment link.");
  assert.doesNotMatch(paymentLink, /Razorpay/i);
  assert.match(paymentLink, /campus accounts counter/i);

  const inventedFee = guardWhatsAppText("Annual tuition is ₹99,000 per year.", {
    allowVerifiedFees: true,
    verifiedNumbers: [85000, 45000],
    paymentContext: true,
  });
  assert.doesNotMatch(inventedFee, /99,000/);

  const verifiedFee = guardWhatsAppText("BHM annual tuition is ₹85,000 and hostel is ₹45,000/year.", {
    allowVerifiedFees: true,
    verifiedNumbers: [85000, 45000],
    paymentContext: true,
  });
  assert.match(verifiedFee, /₹85,000/);
  assert.match(verifiedFee, /₹45,000/);
});

test("detects English, Hindi, Hinglish, Odia, and Roman Odia accurately including typos and slang", () => {
  assert.equal(detectWhatsAppLanguage("Hi"), "hinglish");
  assert.equal(detectWhatsAppLanguage("Hi", "en"), "en");
  assert.equal(detectWhatsAppLanguage("What courses do you offer for hotel management?"), "en");
  assert.equal(detectWhatsAppLanguage("हॉस्टल और फीस कितनी है?"), "hi");
  assert.equal(detectWhatsAppLanguage("bhai bhm ka fees kitna h aur hostel milega kya"), "hinglish");
  assert.equal(detectWhatsAppLanguage("କୋର୍ସ ଏବଂ ଫି ବିଷୟରେ କୁହନ୍ତୁ"), "or");
  assert.equal(detectWhatsAppLanguage("mu bhm padhibaku chahunchi kete tanka lagiba"), "roman_or");
});

test("cleans noisy WhatsApp profile handles like ~Mr and preserves real names", () => {
  assert.equal(isPlaceholderStudentName("~Mr"), true);
  assert.equal(isPlaceholderStudentName("WhatsApp student"), true);
  assert.equal(cleanWhatsAppProfileName("~Mr"), null);
  assert.equal(cleanWhatsAppProfileName("~ Ananya Das ✨"), "Ananya Das");
});

test("avoids repeated greetings, remembers student context, and never marks every message HOT", async () => {
  const desk = mockDesk();

  // Turn 1: Initial greeting -> warm welcome, status CONTACTED, NOT HOT
  const t1 = await runWhatsAppTurn(
    { text: "Hi", profileName: "~Mr", lead: { name: "WhatsApp student", status: "NEW", score: "UNQUALIFIED" } },
    { desk, llm: offlineLlm },
  );
  assert.equal(t1.intent, "greeting");
  assert.equal(t1.langMode, "hinglish");
  assert.match(t1.reply, /Xavier Hotel Management/i);
  assert.match(t1.reply, /Muskan/i);
  assert.match(t1.reply, /aapka swagat|aapki admission assistant/i);
  assert.doesNotMatch(t1.reply, /Bhubaneswar/i);
  assert.doesNotMatch(t1.reply, /AI admission assistant/i);
  assert.doesNotMatch(t1.reply, /This is not a payment/i);
  assert.equal(t1.leadPatch.status, "CONTACTED");
  assert.notEqual(t1.leadPatch.score, "HOT");

  // Turn 2: Student shares name, 12th marks, city, and BHM interest
  const t2 = await runWhatsAppTurn(
    {
      text: "I am Rahul from Cuttack, passed 12th Commerce with 78% and interested in BHM",
      lead: { name: "WhatsApp student", status: "CONTACTED", score: "UNQUALIFIED" },
      state: t1.nextState,
    },
    { desk, llm: offlineLlm },
  );
  assert.equal(t2.leadPatch.name, "Rahul");
  assert.equal(t2.leadPatch.city, "Cuttack");
  assert.equal(t2.leadPatch.courseInterest, "Bachelor of Hotel Management");
  assert.equal(t2.leadPatch.percentage, 78);
  assert.equal(t2.leadPatch.stream, "Commerce");
  // Because course + name + 12th are all known now, reply must NOT re-ask course or 12th or name!
  assert.doesNotMatch(t2.reply, /May I know your name|completed Class 12|3-year BHM degree or the 1-year Diploma/i);

  // Turn 3: Student sends "Hello" mid-conversation -> NO repeated formal self-introduction
  const t3 = await runWhatsAppTurn(
    {
      text: "Hello",
      lead: {
        name: "Rahul",
        city: "Cuttack",
        courseInterest: "Bachelor of Hotel Management",
        studyLevel: "12-pass",
        percentage: 78,
        status: "INTERESTED",
        score: "WARM",
      },
      state: t2.nextState,
    },
    { desk, llm: offlineLlm },
  );
  assert.doesNotMatch(t3.reply, /Welcome to Xavier Hotel Management/i);
  assert.match(t3.reply, /Rahul/);
});

test("handles casual identity questions as Muskan and quotes approved fees directly while retaining scholarship callbacks", async () => {
  const desk = mockDesk();
  const idTurn = await runWhatsAppTurn(
    { text: "aap kaun bol rahe ho human ya bot?", lead: { status: "CONTACTED", score: "UNQUALIFIED" } },
    { desk, llm: offlineLlm },
  );
  assert.equal(idTurn.langMode, "hinglish");
  assert.match(idTurn.reply, /Muskan/i);
  assert.doesNotMatch(idTurn.reply, /Bhubaneswar/i);
  assert.doesNotMatch(idTurn.reply, /AI admission assistant/i);

  const feeTurn = await runWhatsAppTurn(
    { text: "bhm ka fees aur hostel kharcha kitna hai?", lead: { status: "CONTACTED", score: "UNQUALIFIED" }, state: idTurn.nextState },
    { desk, llm: offlineLlm },
  );
  assert.equal(feeTurn.intent, "fee_enquiry");
  assert.match(feeTurn.reply, /₹2,94,000/);
  assert.match(feeTurn.reply, /₹34,000/);
  assert.doesNotMatch(feeTurn.reply, /85,000|callback/i);
  assert.equal(feeTurn.nextState.awaitingCallbackConsent, false);
  const scholarship = await runWhatsAppTurn({text:"Scholarship details?",state:feeTurn.nextState},{desk,llm:offlineLlm});
  assert.equal(scholarship.nextState.awaitingCallbackConsent, true);
  // Student accepts callback and gives preferred time (exact diagram case)
  const consentTurn = await runWhatsAppTurn(
    { text: "Yes, please. You can call me tomorrow morning.", lead: { status: "CONTACTED", score: "UNQUALIFIED" }, state: scholarship.nextState },
    { desk, llm: offlineLlm },
  );
  assert.equal(consentTurn.requestCallback.requested, true);
  assert.equal(consentTurn.requestCallback.when, "tomorrow morning");
  assert.equal(consentTurn.leadPatch.callbackOk, true);
  assert.equal(consentTurn.leadPatch.bestTime, "tomorrow morning");
  assert.equal(consentTurn.leadPatch.status, "INTERESTED");
  assert.match(consentTurn.reply, /tomorrow morning/i);
  assert.equal(consentTurn.nextState.awaitingCallbackConsent, false);
});

test("direct brochure request sends immediately without interrogation, prevents duplicates, and declining kit is NOT not_interested", async () => {
  const desk = mockDesk();

  // Direct brochure request (even misspelled "brocher")
  const b1 = await runWhatsAppTurn(
    { text: "pls send brocher", lead: { status: "CONTACTED", score: "UNQUALIFIED" } },
    { desk, llm: offlineLlm },
  );
  assert.equal(b1.intent, "brochure_request");
  assert.deepEqual(b1.kitToSend, ["brochure"]);

  // Duplicate brochure request without "again" -> does not duplicate-send
  const b2 = await runWhatsAppTurn(
    { text: "send brochure", lead: { status: "CONTACTED", score: "UNQUALIFIED" }, state: b1.nextState },
    { desk, llm: offlineLlm },
  );
  assert.deepEqual(b2.kitToSend, []);

  // Declining a kit offer with "No" / "nahi" must NEVER mark student as NOT_INTERESTED
  const afterOfferState = { ...b2.nextState, kitOffered: true, kitAnswered: false };
  const declined = await runWhatsAppTurn(
    { text: "nahi", lead: { status: "INTERESTED", score: "WARM" }, state: afterOfferState },
    { desk, llm: offlineLlm },
  );
  assert.equal(declined.markNotInterested, false);
  assert.notEqual(declined.intent, "not_interested");
  assert.equal(declined.kitDeclinedNow, true);

  // Explicit admission rejection DOES mark NOT_INTERESTED
  const rejected = await runWhatsAppTurn(
    { text: "I am not interested in admission anymore", lead: { status: "INTERESTED", score: "WARM" }, state: declined.nextState },
    { desk, llm: offlineLlm },
  );
  assert.equal(rejected.intent, "not_interested");
  assert.equal(rejected.markNotInterested, true);
  assert.equal(rejected.leadPatch.status, "NOT_INTERESTED");
});

test("handles missing brochure link gracefully without fabricating URLs", async () => {
  const desk = mockDesk({ brochureUrl: "", catalogUrl: "", eventsNote: "" });
  const res = await runWhatsAppTurn(
    { text: "brochure bhej do", lead: { status: "CONTACTED", score: "UNQUALIFIED" } },
    { desk, llm: offlineLlm },
  );
  assert.deepEqual(res.kitToSend, []);
  assert.deepEqual(res.missingKitItems, ["brochure"]);
  assert.doesNotMatch(res.reply, /https?:\/\//i);
  assert.doesNotMatch(res.reply, /not on the desk yet/i);
});

test("supports human counsellor handover and pauses AI replies once handover is active", async () => {
  const desk = mockDesk();
  const h1 = await runWhatsAppTurn(
    { text: "mujhe counsellor se baat karni hai", lead: { status: "INTERESTED", score: "WARM" } },
    { desk, llm: offlineLlm },
  );
  assert.equal(h1.intent, "human_counsellor");
  assert.equal(h1.handover.requested, true);
  assert.equal(h1.leadPatch.status, "TRANSFERRED");
  assert.equal(h1.nextState.humanHandover, true);
  assert.ok(h1.reply.length > 0);

  // Subsequent student message while handover is active -> AI pauses (reply is empty) and logs to summaryNote
  const h2 = await runWhatsAppTurn(
    { text: "kab tak call aayega?", lead: { status: "TRANSFERRED", score: "WARM" }, state: h1.nextState },
    { desk, llm: offlineLlm },
  );
  assert.equal(h2.paused, true);
  assert.equal(h2.reply, "");
  assert.match(h2.summaryNote, /kab tak call aayega/);
});

test("protects Priyanka and Ritesh demo leads and handles STOP opt-out", async () => {
  const desk = mockDesk();
  assert.equal(isProtectedDemoLead({ id: "lead_priyanka", name: "Priyanka Sahoo", phone: "+919800000005" }), true);
  assert.equal(isProtectedDemoLead({ id: "cmvc3gcw60004fvyol1g1bryz", name: "Ritesh", phone: "+919348148310" }), true);
  assert.equal(isProtectedDemoLead({ id: "test_1", name: "Rahul", phone: "+917788860049" }), false);

  const demoTurn = await runWhatsAppTurn(
    { text: "Hi", lead: { id: "lead_priyanka", name: "Priyanka Sahoo", phone: "+919800000005" } },
    { desk, llm: offlineLlm },
  );
  assert.equal(demoTurn.protectedLead, true);
  assert.equal(demoTurn.reply, "");
  assert.deepEqual(demoTurn.leadPatch, {});

  assert.equal(isWhatsAppOptOut("STOP"), true);
  assert.equal(detectWhatsAppIntent("no brochure thanks"), "casual");
  assert.deepEqual(extractWhatsAppEntities("mu Rourkela ru 12th appearing Science").city, "Rourkela");
});

test("four approved fees bypass AI generation, with one admission amount and no inferred balance", async () => {
  const cases = [
    ["MHM ka fee kitna hai?", "₹1,64,000"],
    ["बी एच एम की फीस कितनी है?", "₹2,94,000"],
    ["PG Diploma fees?", "₹94,000"],
    ["ଡିପ୍ଲୋମା ଫି କେତେ?", "₹84,000"],
    ["admission ke time kitna dena hoga?", ""],
  ];
  for (const [text, fee] of cases) {
    const turn = await runWhatsAppTurn({text}, {desk:mockDesk(),llm:async () => { throw Error("fee answers must be local"); }});
    assert.deepEqual(turn.reply.match(/₹[\d,]+/g), [fee, "₹34,000"].filter(Boolean));
    assert.equal(turn.intent, "fee_enquiry");
    assert.equal(turn.requestCallback.requested, false);
  }
  const all = await runWhatsAppTurn({text:"sab courses ki fees?",lead:{courseInterest:"Diploma"}},{desk:mockDesk(),llm:offlineLlm});
  assert.deepEqual(all.reply.match(/₹[\d,]+/g),["₹2,94,000","₹1,64,000","₹84,000","₹94,000","₹34,000"]);
});

test("updated course data reflects seats, eligibility, durations, and scholarships", async () => {
  const { scholarshipAnswer, scholarshipSummary } = await import("../packages/agent/src/fees");
  const { answerHotel } = await import("../packages/agent/src/hotel-knowledge");

  assert.match(scholarshipSummary, /Bachelor of Hotel Management: 60% or above — ₹30,000/);
  assert.match(scholarshipSummary, /Master of Hotel Management: 70% or above — ₹30,000/);
  assert.match(scholarshipSummary, /Diploma in Hotel Management: 60% or above — ₹10,000/);
  assert.match(scholarshipSummary, /PG in Hotel Management: ₹10,000/);

  assert.match(scholarshipAnswer("BHM scholarship for 65%", "en", false), /₹30,000/);
  assert.match(scholarshipAnswer("Master of Hotel Management scholarship for 72%", "en", false), /₹30,000/);
  assert.match(scholarshipAnswer("Diploma scholarship for 60%", "en", false), /₹10,000/);
  assert.match(scholarshipAnswer("PG in Hotel Management scholarship", "en", false), /₹10,000/);
  assert.doesNotMatch(scholarshipAnswer("PG in Hotel Management scholarship", "en", false), /null%|0%/);

  const seatsReply = answerHotel("how many seats?", "en", []);
  assert.match(seatsReply, /60 seats.*30 seats.*60 seats.*60 seats.*210/i);
  const eligReply = answerHotel("eligibility criteria?", "en", []);
  assert.match(eligReply, /\+2 with minimum 50%/);
  assert.match(eligReply, /Graduation with minimum 45%/);
  assert.match(eligReply, /after 10th or \+2/i);
  assert.match(answerHotel("PG in Hotel Management duration?", "en", []), /1\.5 years/);

  assert.equal(extractWhatsAppEntities("I want PG in Hotel Management").courseInterest, "PG in Hotel Management");
  assert.equal(extractWhatsAppEntities("I want Master of Hotel Management").courseInterest, "Master of Hotel Management");

  const desk = mockDesk({
    courses: [
      { id: "c1", name: "Bachelor of Hotel Management", duration: "3 years", eligibility: "+2 with minimum 50%", seats: "60", fees: "₹2,94,000", intake: "2026-27", description: "" },
      { id: "c2", name: "Master of Hotel Management", duration: "2 years", eligibility: "Graduation with minimum 45%", seats: "30", fees: "₹1,64,000", intake: "2026-27", description: "" },
      { id: "c3", name: "Diploma in Hotel Management", duration: "1 year", eligibility: "Can be pursued after 10th or +2", seats: "60", fees: "₹84,000", intake: "2026-27", description: "" },
      { id: "c4", name: "PG in Hotel Management", duration: "1.5 years", eligibility: "Graduation", seats: "60", fees: "₹94,000", intake: "2026-27", description: "" },
    ],
  });
  const courseTurn = await runWhatsAppTurn({ text: "what courses do you offer?" }, { desk, llm: offlineLlm });
  assert.match(courseTurn.reply, /60 seats/);
  assert.match(courseTurn.reply, /30 seats/);
  assert.match(courseTurn.reply, /210 seats/);
  assert.match(courseTurn.reply, /1\.5 years/);
});
