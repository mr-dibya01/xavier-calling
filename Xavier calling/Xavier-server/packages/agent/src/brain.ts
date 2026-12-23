import { courseFeeQuestion, feeAnswer, mentionedCourses, scholarshipAnswer, scholarshipQuestion } from "./fees";
import { prisma } from "@ai-calling/db";
import {
  buildSystemPrompt,
  collegeSheet,
  deliverKit,
  executeTool,
  loadDesk,
  markStudentInterest,
  recordCallEnquiry,
  type PendingTransfer,
  type ToolContext,
} from "./execute";
import { fromEnum, langEnum, languageName, resolveCallLanguage, say, spokenCourses, spokenFees, spokenLanguage, type Lang } from "./languages";
import { isNightHour, nextIstSlot } from "./hours";
import { isWrapUp, kitDeclineLine, kitOfferLine, kitReply, kitSentLine, namedKitItems, showsInterest } from "./kit";
import { voiceOpenChat } from "./runtime-secrets";
import { toolDefinitions } from "./tools";
import {
  applyUtterance,
  openNameStep,
  askedFilledSlot,
  asksCourseList,
  asksIdentity,
  asksWhereFrom,
  asksWhichProgram,
  compactLead,
  conversationMessages,
  emptyFlow,
  flowFromLead,
  isCasualChat,
  isFoodChat,
  isFarewell,
  isNo,
  earlyStudyLevel,
  explainsPreviousAnswer,
  isFollowUp,
  isVulgar,
  isFeeTalk,
  isNotInterested,
  nextSlot,
  nextSpokenReply,
  questionFor,
  wantsCounsellor,
  wantsLater,
  type ApplyResult,
  type FlowState,
  type Slot,
} from "./conversation";
import { answerHotel, explainSlot, isHotelTopic, needsPlainExplain } from "./hotel-knowledge";

export type ChatMessage = { role: "user" | "assistant"; content: string };

export type TurnResult = {
  say: string;
  language: Lang | "auto";
  ended: boolean;
  pendingTransfer: PendingTransfer | null;
  leadId: string | null;
  flow: FlowState;
};

type TurnInput = {
  callId: string;
  leadId: string | null;
  language: Lang | "auto";
  history: ChatMessage[];
  userText: string;
  flow?: FlowState;
  direction?: string | null;
  interrupted?: boolean;
};

export function llmConfigured() {
  return Boolean(llmAuth().key);
}

function llmAuth() {
  const base = (process.env.LLM_BASE_URL || "https://api.openai.com/v1").replace(/\/$/, "");
  const sarvam = /sarvam\.ai/i.test(base);
  const gemini = /generativelanguage\.googleapis\.com/i.test(base);
  const xai = /api\.x\.ai/i.test(base);
  const key = sarvam
    ? process.env.SARVAM_API_KEY || process.env.LLM_API_KEY || ""
    : gemini
      ? process.env.GEMINI_API_KEY || process.env.LLM_API_KEY || ""
      : xai
        ? process.env.XAI_API_KEY || process.env.LLM_API_KEY || ""
        : process.env.LLM_API_KEY || process.env.GEMINI_API_KEY || process.env.XAI_API_KEY || "";
  const model = process.env.LLM_MODEL || (sarvam ? "sarvam-105b-conversations" : gemini ? "gemini-2.5-flash" : xai ? "grok-4-fast" : "gpt-4o-mini");
  const headers: Record<string, string> = { "Content-Type": "application/json" };
  if (sarvam) headers["api-subscription-key"] = key;
  else headers.Authorization = `Bearer ${key}`;
  return { base, key, model, headers };
}

export async function answerOpenly(input: {
  text: string;
  history: ChatMessage[];
  language: Lang;
  collegeName: string;
  city?: string;
  pending: string;
  bridge: boolean;
  follow: boolean;
  openChat?: boolean;
  sheet?: string;
  night?: boolean;
  field?: string;
}) {
  if (courseFeeQuestion(input.text)) return feeAnswer(input.text, input.language, true);
  const llm = llmAuth();
  if (!llm.key) return "";
  const open = Boolean(input.openChat);
  const recent = input.history.slice(-8).filter((item) => item.content.trim());
  const bridge = open
    ? "Answer only what they just asked. Do not continue a form. Do not ask their name, class, course, marks, city, parents, or a campus visit unless they brought that up."
    : input.bridge
      ? `After the answer, do not ask anything. The caller will next hear this pending question, so do not repeat it: ${input.pending}`
      : "Do not ask for the caller's name, city, course, marks, or a campus visit. Do not promote the college unless they asked about it.";
  const follow = input.follow
    ? "This is a follow-up. Use the previous answer as what they mean by that, why, or an example. Explain it a different, simpler way. Do not repeat the same sentences."
    : open
      ? "Answer the caller's latest words first, in their language. Speak that answer, then stop. Do not ask a question back."
      : "Answer the caller's latest words first, in their language. The pending question is context only. Do not repeat it.";
  const night = input.night
    ? "If they ask about fees, money, rupees, or paisa, say you have sent their details to the counsellor and the counsellor will contact them. Do not quote rupees. Do not offer WhatsApp for fees."
    : "If they ask about fees, money, rupees, or paisa, say you have sent their details to the counsellor and the counsellor will contact them. Never invent a rupee amount. No payment links.";
  const messages = [
    {
      role: "system",
      content: [
        open
          ? `You are Romi Mohanty, the AI admissions assistant on a live phone call for ${input.collegeName}, ${input.city || "Bhubaneswar"}. Your field is ${input.field || "education"}. The greeting was already spoken, so do not repeat it. Answer the caller's latest question directly, in spoken Hindi unless they asked for English or Odia. Answer from knowledge: courses, admission, campus, careers, and any other question they ask. When unsure, explain what needs confirmation. Never invent a completed action. No markdown and no questionnaire. For this college's exact unpublished fee, do not invent a rupee amount; say a counsellor confirms the current sheet and keep answering the rest. Do not insult anyone and do not give instructions for crime or harm.`
          : `You are Romi Mohanty, the AI admissions assistant on a live phone call for ${input.collegeName}, ${input.city || "Bhubaneswar"}. Answer the question, then stop.`,
        "Keep a single warm feminine voice. Use respectful आप and natural spoken Hindi, e.g. समझ गई and बता सकती हूँ. Match the student's language. When the student asks a follow-up, carry forward their course and answer the specific point. Avoid rehearsed fillers, repeating जी बिल्कुल and ending every reply with another question. Do not read stage directions or speaker names. Never pretend to be human.",
        `Speak only in ${languageName(input.language)}. If they ask for Hindi, English, or Odia, switch to that language.`,
        open
          ? "Two short spoken sentences. Answer the latest question directly. No markdown, no bullets, no symbols, no emoji."
          : "One or two short spoken sentences, under 30 words. No markdown, no bullets, no symbols, no emoji.",
        follow,
        "Never say you could not hear them when their words are clear. Never repeat the greeting.",
        open
          ? "For this college's exact fees, do not invent a rupee amount. Say a counsellor confirms the current sheet. For everything else, answer from knowledge."
          : "Use only the college file below for Xavier facts. Never speak a rupee amount, lakh, thousand, or any fee number. If they ask about fees, money, rupees, or paisa, say you have sent their details to the counsellor and the counsellor will contact them. Do not invent fees, salary, affiliation, exact address, hostel price, or recognition. This call takes no payment and never sends a payment link.",
        open ? "" : "For general knowledge, answer from general knowledge. If you are unsure, say what you do know and what a person should check.",
        open ? "" : night,
        open ? "Do not ask a form question." : bridge,
        input.sheet ? `College file:\n${input.sheet}` : "",
      ].filter(Boolean).join(" "),
    },
    ...recent.map((item) => ({ role: item.role, content: item.content })),
  ];
  if (messages[messages.length - 1]?.content !== input.text) {
    messages.push({ role: "user", content: input.text });
  }
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), open ? 8000 : 4500);
  try {
    const response = await fetch(`${llm.base}/chat/completions`, {
      method: "POST",
      headers: llm.headers,
      signal: controller.signal,
      body: JSON.stringify({
        model: llm.model,
        temperature: 0.3,
        max_tokens: open ? 200 : 80,
        messages,
      }),
    });
    if (!response.ok) {
      console.error("LLM", response.status);
      return "";
    }
    const data = (await response.json()) as { choices?: Array<{ message?: { content?: string | null } }> };
    const spoken = cleanSpoken(data.choices?.[0]?.message?.content || "");
    return open ? spoken : rejectInventedFees(spoken, input.text, input.sheet || "");
  } catch {
    return "";
  } finally {
    clearTimeout(timer);
  }
}

function rejectInventedFees(spoken: string, question: string, _sheet: string) {
  if (!spoken) return spoken;
  if (isFeeTalk(question)) return "";
  return spoken;
}

function repeatsGreeting(text: string) {
  return /बेझिझक पूछिए|खुलकर पूछो|ask me whatever/i.test(text);
}

function isLightTalk(text: string) {
  return isCasualChat(text) || isFoodChat(text) || asksIdentity(text) || asksWhereFrom(text);
}

function sweetAside(text: string, language: Lang, college: string, city: string) {
  if (isFoodChat(text)) return say.food[language];
  if (asksIdentity(text)) return say.identity[language](college, city);
  if (asksWhereFrom(text)) return say.whereFrom[language](college, city);
  return say.casual[language];
}

function cleanSpoken(text: string) {
  const spoken = text
    .replace(/```[\s\S]*?```/g, " ")
    .replace(/[*_#>`]/g, " ")
    .replace(/\s+/g, " ")
    .trim();
  if (spoken.length <= 280) return spoken;
  const cut = spoken.slice(0, 280);
  const stop = Math.max(cut.lastIndexOf("."), cut.lastIndexOf("।"), cut.lastIndexOf("?"));
  return (stop > 80 ? cut.slice(0, stop + 1) : cut).trim();
}

async function rememberedInterest(leadId: string | null) {
  if (!leadId) return false;
  const lead = await prisma.lead.findUnique({ where: { id: leadId }, select: { interested: true, status: true } });
  if (!lead || lead.status === "NOT_INTERESTED" || lead.interested === false) return false;
  return lead.interested === true || lead.status === "INTERESTED";
}

async function runOpenVoiceTurn(input: TurnInput): Promise<TurnResult> {
  const language = resolveCallLanguage(input.language, input.userText);
  const ctx = makeContext(input.callId, input.leadId, language);
  const desk = await loadDesk();
  const spoken: Lang = spokenLanguage(language);
  const night = isNightHour(desk.callingStart, desk.callingEnd);
  const flow = input.flow || emptyFlow();
  flow.availability = true;
  if (language !== "auto" && language !== input.language) {
    await executeTool("save_student_profile", { language }, ctx);
  }
  const firstHear = input.history.filter((item) => item.role === "user").length <= 1;
  if (isNotInterested(input.userText)) {
    flow.interested = false;
    flow.kitAnswered = true;
    await executeTool("qualify_lead", { score: "COLD", status: "NOT_INTERESTED", reason: "Student said they are not interested." }, ctx);
    await executeTool("end_call", { outcome: "NOT_INTERESTED", summary: "Student is not interested." }, ctx);
    return { say: say.notInterested[spoken], language: spoken, ended: true, pendingTransfer: null, leadId: ctx.leadId, flow };
  }
  if (flow.kitOffered && !flow.kitAnswered) {
    const choice = kitReply(input.userText);
    if (choice?.decline) {
      flow.kitAnswered = true;
      await executeTool("end_call", { outcome: "INTERESTED", summary: "Student declined the admission kit." }, ctx);
      return { say: kitDeclineLine(spoken), language: spoken, ended: true, pendingTransfer: null, leadId: ctx.leadId, flow };
    }
    if (choice && choice.items.length) {
      flow.kitAnswered = true;
      const result = ctx.leadId ? await deliverKit(ctx.leadId, choice.items) : { sent: [], missing: choice.items };
      await executeTool("end_call", { outcome: "INTERESTED", summary: "Student asked for the admission kit." }, ctx);
      return { say: kitSentLine(spoken, result.sent, result.missing), language: spoken, ended: true, pendingTransfer: null, leadId: ctx.leadId, flow };
    }
  }
  const named = namedKitItems(input.userText);
  if (named.length && !isNo(input.userText)) {
    const result = ctx.leadId ? await deliverKit(ctx.leadId, named) : { sent: [], missing: named };
    return { say: kitSentLine(spoken, result.sent, result.missing), language: spoken, ended: false, pendingTransfer: null, leadId: ctx.leadId, flow };
  }
  if (showsInterest(input.userText)) {
    flow.interested = true;
    if (!ctx.leadId) await executeTool("save_student_profile", { interested: true }, ctx);
    if (ctx.leadId) await markStudentInterest(ctx.leadId);
  }
  if ((isFarewell(input.userText) || isWrapUp(input.userText)) && !firstHear) {
    const interested = flow.interested === true || await rememberedInterest(ctx.leadId);
    if (interested && !flow.kitOffered) {
      flow.interested = true;
      flow.kitOffered = true;
      return { say: kitOfferLine(spoken), language: spoken, ended: false, pendingTransfer: null, leadId: ctx.leadId, flow };
    }
    await executeTool("end_call", { outcome: interested ? "INTERESTED" : "INCOMPLETE", summary: "Caller ended the open voice chat." }, ctx);
    return { say: say.goodbye[spoken], language: spoken, ended: true, pendingTransfer: null, leadId: ctx.leadId, flow };
  }
  if (wantsCounsellor(input.userText)) {
    const effect = await executeTool("transfer_to_counsellor", { reason: "Caller asked for a counsellor." }, ctx);
    if (effect.pendingTransfer) {
      return { say: say.transfer[spoken](effect.pendingTransfer.name), language: spoken, ended: false, pendingTransfer: effect.pendingTransfer, leadId: ctx.leadId, flow };
    }
    return { say: say.noCounsellor[spoken], language: spoken, ended: false, pendingTransfer: null, leadId: ctx.leadId, flow };
  }
  if (courseFeeQuestion(input.userText)) {
    const answer = feeAnswer(input.userText, spoken, true, flow.courseInterest);
    const mentioned = mentionedCourses(input.userText);
    if (mentioned.length === 1) flow.courseInterest = mentioned[0].name;
    return { say: answer, language: spoken, ended: false, pendingTransfer: null, leadId: ctx.leadId, flow };
  }
  const identity = openNameStep(flow, input.userText, spoken);
  if (identity.save) {
    await executeTool("save_student_profile", { name: identity.save }, ctx);
    flow.name = identity.save;
  }
  if (identity.say) {
    return { say: identity.say, language: spoken, ended: false, pendingTransfer: null, leadId: ctx.leadId, flow };
  }
  const askModel = (text: string) => answerOpenly({
    text,
    history: input.history,
    language: spoken,
    collegeName: desk.collegeName,
    city: desk.collegeCity,
    pending: "",
    bridge: false,
    follow: isFollowUp(input.userText),
    openChat: true,
    sheet: collegeSheet(desk),
    night,
    field: desk.agentField,
  });
  let modelAnswer = llmConfigured() ? await askModel(input.userText) : "";
  if (llmConfigured() && !modelAnswer) {
    modelAnswer = await askModel(`Answer this directly. Do not greet and do not say your name. ${input.userText}`);
  }
  if (repeatsGreeting(modelAnswer)) modelAnswer = "";
  if (identity.ask) {
    modelAnswer = [modelAnswer.replace(/[^.!?।]*[?]\s*$/u, "").trim(), say.ask.name[spoken]].filter(Boolean).join(" ");
  }
  return {
    say: modelAnswer,
    language: spoken,
    ended: false,
    pendingTransfer: null,
    leadId: ctx.leadId,
    flow,
  };
}

export async function runTurn(input: TurnInput): Promise<TurnResult> {
  return runOpenVoiceTurn(input);
}

async function runStructuredTurn(input: TurnInput): Promise<TurnResult> {
  const desk = await loadDesk();
  if (voiceOpenChat(process.env, desk.voiceOpenChat)) return runOpenVoiceTurn(input);
  const language = resolveCallLanguage(input.language, input.userText);
  const ctx = makeContext(input.callId, input.leadId, language);
  const lead = ctx.leadId ? await prisma.lead.findUnique({ where: { id: ctx.leadId } }) : null;
  const flow = input.flow || flowFromLead(lead);
  const applied = applyUtterance(flow, input.userText, desk.courses.map((course) => course.name), Boolean(input.interrupted));
  if (language !== "auto" && language !== input.language) {
    applied.slots.language = language;
  }
  if (Object.keys(applied.slots).length) {
    await executeTool("save_student_profile", applied.slots, ctx);
  }
  const spoken: Lang = spokenLanguage(language);
  const night = isNightHour(desk.callingStart, desk.callingEnd);
  const currentLine = questionFor(applied.state.current, spoken, night, applied.state);
  const enquirySaved = rememberEnquiry(input.callId, applied);
  if (applied.notInterested) {
    await enquirySaved;
    await executeTool("qualify_lead", { score: "COLD", status: "NOT_INTERESTED", reason: "Student said they are not interested." }, ctx);
    await executeTool("end_call", { outcome: "NOT_INTERESTED", summary: "Student is not interested." }, ctx);
    return { say: say.notInterested[spoken], language: spoken, ended: true, pendingTransfer: null, leadId: ctx.leadId, flow: applied.state };
  }
  if (applied.later) {
    await enquirySaved;
    const due = nextIstSlot(1, 11, 0);
    await executeTool("schedule_followup", { dueAt: due.toISOString(), reason: "Student asked for a later call." }, ctx);
    await executeTool("end_call", { outcome: "CALLBACK", summary: "Student asked for a later call." }, ctx);
    return { say: say.callback[spoken], language: spoken, ended: true, pendingTransfer: null, leadId: ctx.leadId, flow: applied.state };
  }
  if (applied.endCall) {
    await enquirySaved;
    const finished = applied.state.current === "close";
    if (finished) await qualifyCompleted(ctx, applied.state);
    await executeTool("end_call", {
      outcome: finished ? (applied.state.interested === false ? "NOT_INTERESTED" : "INTERESTED") : "INCOMPLETE",
      summary: finished ? "Admission questions completed." : "Caller chose to end the call.",
    }, ctx);
    return {
      say: finished ? currentLine : say.goodbye[spoken],
      language: spoken,
      ended: true,
      pendingTransfer: null,
      leadId: ctx.leadId,
      flow: applied.state,
    };
  }
  if (wantsCounsellor(input.userText)) {
    await enquirySaved;
    const effect = await executeTool("transfer_to_counsellor", { reason: "Student asked for a counsellor." }, ctx);
    if (effect.pendingTransfer) {
      return { say: say.transfer[spoken](effect.pendingTransfer.name), language: spoken, ended: false, pendingTransfer: effect.pendingTransfer, leadId: ctx.leadId, flow: applied.state };
    }
    return { say: say.noCounsellor[spoken], language: spoken, ended: false, pendingTransfer: null, leadId: ctx.leadId, flow: applied.state };
  }

  if (isVulgar(input.userText)) {
    await enquirySaved;
    if (applied.endCall) {
      await executeTool("end_call", { outcome: "INCOMPLETE", summary: "Caller used abusive language." }, ctx);
    }
    return { say: say.boundary[spoken], language: spoken, ended: applied.endCall, pendingTransfer: null, leadId: ctx.leadId, flow: applied.state };
  }

  const follow = isFollowUp(input.userText) || explainsPreviousAnswer(input.userText, flow.lastTopic);
  const cross = applied.knowledge && applied.holdScript;
  const directFee = applied.knowledge && courseFeeQuestion(input.userText);
  const localAnswer = directFee ? feeAnswer(input.userText, spoken, true, flow.courseInterest)
    : applied.knowledge && !follow && !cross
    ? answerQuestion(input.userText, desk, spoken, applied.state.courseInterest, applied.state.current)
    : "";
  let knowledgeAnswer = localAnswer;
  if (!directFee && applied.knowledge && (follow || cross || !localAnswer) && llmConfigured()) {
    const modelAnswer = await answerOpenly({
      text: input.userText,
      history: input.history,
      language: spoken,
      collegeName: desk.collegeName,
      city: desk.collegeCity,
      pending: currentLine,
      bridge: !applied.holdScript,
      follow,
      sheet: collegeSheet(desk),
      night,
    });
    knowledgeAnswer = modelAnswer || localAnswer || (cross
      ? answerQuestion(input.userText, desk, spoken, applied.state.courseInterest, applied.state.current)
      : "");
  }
  if (applied.knowledge && !knowledgeAnswer) {
    knowledgeAnswer = follow ? say.anotherWay[spoken] : say.askAgain[spoken];
  }
  const spokenOut = nextSpokenReply({ language: spoken, night, applied, knowledgeAnswer });
  if (spokenOut.ended && !applied.later && !applied.notInterested) {
    if (applied.state.current === "close") await qualifyCompleted(ctx, applied.state);
    await executeTool("end_call", {
      outcome: applied.state.current === "close" ? "INTERESTED" : "INCOMPLETE",
      summary: applied.state.current === "close" ? "Admission questions completed." : "Caller chose to end the call.",
    }, ctx);
  }
  await enquirySaved;
  return { say: spokenOut.say, language: spoken, ended: spokenOut.ended, pendingTransfer: null, leadId: ctx.leadId, flow: applied.state };
}

function clampReply(result: TurnResult, state: FlowState, currentLine: string): TurnResult {
  if (!result.say) return { ...result, say: currentLine };
  if (askedFilledSlot(result.say, state) && !result.say.includes(currentLine)) {
    return { ...result, say: currentLine };
  }
  const questions = result.say.split("?").length - 1;
  if (questions > 1) return { ...result, say: currentLine };
  return result;
}

function makeContext(callId: string, leadId: string | null, language: Lang | "auto"): ToolContext & { language: Lang | "auto" } {
  const ctx: ToolContext & { language: Lang | "auto" } = {
    callId,
    leadId,
    language,
    setLanguage(next) {
      ctx.language = next;
    },
    setLeadId(next) {
      ctx.leadId = next;
    },
  };
  return ctx;
}

async function llmTurn(
  input: TurnInput,
  ctx: ToolContext,
  flow: FlowState,
  currentLine: string,
  direction?: string | null,
): Promise<TurnResult> {
  const desk = await loadDesk();
  const messages: Array<Record<string, unknown>> = [
    {
      role: "system",
      content: buildSystemPrompt(desk, ctx.language, compactLead(flow) as unknown as Record<string, unknown>, {
        currentQuestion: currentLine,
        recorded: direction === "OUTBOUND",
      }),
    },
    ...conversationMessages(input.history, input.userText),
  ];
  let sayText = "";
  let ended = false;
  let pendingTransfer: PendingTransfer | null = null;

  for (let step = 0; step < 4; step += 1) {
    const llm = llmAuth();
    const response = await fetch(`${llm.base}/chat/completions`, {
      method: "POST",
      headers: llm.headers,
      body: JSON.stringify({
        model: llm.model,
        temperature: 0.4,
        messages,
        tools: toolDefinitions,
      }),
    });
    if (!response.ok) {
      throw new Error(`LLM ${response.status}: ${(await response.text()).slice(0, 400)}`);
    }
    const data = (await response.json()) as {
      choices?: Array<{ message?: { content?: string | null; tool_calls?: Array<{ id: string; function: { name: string; arguments: string } }> } }>;
    };
    const message = data.choices?.[0]?.message;
    if (!message) throw new Error("LLM returned no message");
    messages.push(message as Record<string, unknown>);
    if (message.tool_calls?.length) {
      for (const call of message.tool_calls) {
        const args = safeJson(call.function.arguments);
        const effect = await executeTool(call.function.name, args, ctx);
        if (effect.pendingTransfer) pendingTransfer = effect.pendingTransfer;
        if (effect.ended) ended = true;
        await prisma.transcriptTurn.create({
          data: { callId: ctx.callId, speaker: "SYSTEM", text: effect.note },
        });
        messages.push({ role: "tool", tool_call_id: call.id, content: JSON.stringify(effect.result) });
      }
      continue;
    }
    sayText = (message.content || "").trim();
    break;
  }

  if (!sayText) {
    sayText = currentLine || say.saved[spokenLanguage(ctx.language)];
  }
  return { say: sayText, language: ctx.language, ended, pendingTransfer, leadId: ctx.leadId, flow };
}

async function localTurn(text: string, ctx: ToolContext, flow: FlowState, currentLine: string): Promise<TurnResult> {
  const desk = await loadDesk();
  const language = resolveCallLanguage(ctx.language, text);
  const spoken: Lang = spokenLanguage(language);
  if (language !== ctx.language && language !== "auto") {
    ctx.setLanguage(spoken);
    await executeTool("save_student_profile", { language: spoken }, ctx);
  }
  const lead = ctx.leadId ? await prisma.lead.findUnique({ where: { id: ctx.leadId } }) : null;
  const fresh = lead;
  const empty = { say: currentLine, language: spoken, ended: false, pendingTransfer: null as PendingTransfer | null, leadId: ctx.leadId, flow };

  if (isNotInterested(text)) {
    await executeTool(
      "qualify_lead",
      { score: "COLD", status: "NOT_INTERESTED", reason: "Student said they are not interested." },
      ctx,
    );
    await executeTool("end_call", { outcome: "NOT_INTERESTED", summary: "Student is not interested." }, ctx);
    return { ...empty, say: say.notInterested[spoken], ended: true };
  }

  if (wantsLater(text) && !wantsHuman(text)) {
    const due = nextIstSlot(1, 11, 0);
    await executeTool("schedule_followup", { dueAt: due.toISOString(), reason: "Student asked for a later call." }, ctx);
    return { ...empty, say: say.callback[spoken], ended: true };
  }

  const question = answerQuestion(text, desk, spoken, flow.courseInterest, flow.current);
  const profile = fresh;
  const course = desk.courses.find((item) => item.name === profile?.courseInterest);
  const ready = Boolean(profile?.courseInterest && (profile.percentage != null || profile.appearing) && profile.intakeYear);
  let qualification = "";
  if (ready && profile && course && profile.score === "UNQUALIFIED") {
    const percentage = profile.percentage;
    const threshold = Number(course.eligibility.match(/(\d+)\s*%/)?.[1] || 0);
    const eligible = Boolean(profile.appearing || (percentage != null && percentage >= threshold));
    if (!eligible) {
      await executeTool(
        "qualify_lead",
        { score: "COLD", status: "CONTACTED", reason: `${percentage}% is below ${course.name} eligibility (${course.eligibility}).` },
        ctx,
      );
      qualification = say.coldEligible[spoken];
    } else if (eligible && upcomingIntake(profile.intakeYear, course.intake) && !budgetUncomfortable(text)) {
      await executeTool(
        "qualify_lead",
        {
          score: "HOT",
          status: "INTERESTED",
          reason: `${profile.name} matches ${course.name} for the 2026-27 intake. Counsellor to confirm a free campus visit. No payment link.`,
        },
        ctx,
      );
      await executeTool(
        "schedule_followup",
        {
          dueAt: nextIstSlot(0, 9, 15).toISOString(),
          reason: "Hot lead: counsellor confirms the campus visit. No automatic AI call and no payment link.",
          autoCall: false,
        },
        ctx,
      );
      qualification = say.hot[spoken](course.name);
    } else if (profile.intakeYear && !upcomingIntake(profile.intakeYear, course.intake)) {
      await executeTool(
        "qualify_lead",
        { score: "COLD", status: "CONTACTED", reason: "Interested in a later intake, not 2026-27." },
        ctx,
      );
      qualification = say.coldEligible[spoken];
    } else {
      await executeTool(
        "qualify_lead",
        { score: "WARM", status: "INTERESTED", reason: "Interested, with eligibility or intake still to confirm." },
        ctx,
      );
      await executeTool(
        "schedule_followup",
        {
          dueAt: nextIstSlot(1, 11, 0).toISOString(),
          reason: "Warm lead: counsellor follow-up. The nurture sequence owns any later AI call.",
          autoCall: false,
        },
        ctx,
      );
      qualification = say.warm[spoken];
    }
  }

  if (wantsCounsellor(text)) {
    const effect = await executeTool("transfer_to_counsellor", { reason: "Student asked for a counsellor." }, ctx);
    if (effect.pendingTransfer) {
      return {
        ...empty,
        say: say.transfer[spoken](effect.pendingTransfer.name),
        pendingTransfer: effect.pendingTransfer,
      };
    }
    return { ...empty, say: say.noCounsellor[spoken] };
  }

  if (question) return { ...empty, say: question };
  const parts = [qualification, currentLine].filter(Boolean);
  return { ...empty, say: parts.join(" ") || say.goodbye[spoken] };
}

export function nextAdmissionQuestion(
  lead: {
    name?: string | null;
    city?: string | null;
    stream?: string | null;
    percentage?: number | null;
    appearing?: boolean | null;
    courseInterest?: string | null;
    intakeYear?: string | null;
    parentDecision?: string | null;
    budgetComfort?: string | null;
  } | null,
  language: Lang,
) {
  const flow = flowFromLead(lead);
  flow.availability = true;
  flow.current = nextSlot(flow);
  return questionFor(flow.current, language, isNightHour());
}

function scoreFromFlow(state: FlowState): { score: "HOT" | "WARM" | "COLD"; status: string; reason: string } {
  if (state.interested === false) {
    return { score: "COLD", status: "NOT_INTERESTED", reason: "Student said they are not interested." };
  }
  const twelfthOk = state.appearing === true || state.studyLevel === "12-pass" || state.studyLevel === "12-appearing";
  const thisYear = state.intakeYear === "2026-27";
  const courseClear = Boolean(state.courseInterest);
  const feeOrVisit = state.budgetComfort === "comfortable" || state.visitRequested === true;
  if (state.interested === true && twelfthOk && thisYear && courseClear && feeOrVisit) {
    return {
      score: "HOT",
      status: "INTERESTED",
      reason: "12th pass or appearing, wants this year, course clear, and fee or campus visit is in place.",
    };
  }
  if (state.intakeYear === "later" && state.interested !== true) {
    return { score: "COLD", status: "CONTACTED", reason: "Interested in a later intake, not 2026-27." };
  }
  if (state.interested === true) {
    return { score: "WARM", status: "INTERESTED", reason: "Interested, with eligibility, intake, or fee still to confirm." };
  }
  return { score: "COLD", status: "CONTACTED", reason: "Admission questions completed without a clear interest." };
}

async function qualifyCompleted(ctx: ToolContext, state: FlowState) {
  const qualification = scoreFromFlow(state);
  await executeTool("qualify_lead", qualification, ctx);
}

async function rememberEnquiry(callId: string, applied: ApplyResult) {
  const state = applied.state;
  const worth = Boolean(
    state.name || state.courseInterest || state.city || state.stream || state.percentage != null
    || state.appearing != null || state.parentDiscussed != null || state.parentDecision
    || state.budgetComfort || state.intakeYear || state.visitRequested != null || state.studyLevel
    || applied.knowledge || applied.endCall || applied.notInterested || applied.later,
  );
  if (!worth) return;
  try {
    await recordCallEnquiry(callId, state);
  } catch (error) {
    console.error("Enquiry save failed", error instanceof Error ? error.message : "error");
  }
}

function answerQuestion(
  text: string,
  desk: Awaited<ReturnType<typeof loadDesk>>,
  language: Lang,
  courseInterest: string | null | undefined,
  slot: Slot,
) {
  const level = earlyStudyLevel(text);
  if (level) return say.earlyClass[language](level);
  if (asksIdentity(text)) return say.identity[language](desk.collegeName, desk.collegeCity);
  if (asksWhereFrom(text)) return say.whereFrom[language](desk.collegeName, desk.collegeCity);
  if (isCasualChat(text)) return say.casual[language];
  const hotel = answerHotel(text, language, desk.courses, desk.collegeName, desk.collegeCity, desk.academicYear);
  if (hotel) return hotel;
  if (needsPlainExplain(text)) return explainSlot(slot, language, desk.courses);
  const fees = /fee|fees|फीस|ଫି|tuition/i.test(text);
  const hostel = /hostel|हॉस्टल|ହଷ୍ଟେଲ/i.test(text);
  const scholarship = /scholarship|छात्रवृत्ति|ସ୍କଲାରସିପ/i.test(text);
  const dates = /date|deadline|last date|तारीख|ତାରିଖ|when does|session/i.test(text);
  const documents = /document|marksheet|कागज|ଡକ୍ୟୁମେଣ୍ଟ/i.test(text);
  const eligibility = /eligib|criteria|योग्य|ଯୋଗ୍ୟ/i.test(text);
  const programme = asksWhichProgram(text) || asksCourseList(text)
    || ((/explain|details/.test(text) || text.includes("\u0B2C\u0B41\u0B1D\u0B3E") || text.includes("\u0B2C\u0B3F\u0B37\u0B5F"))
      && /course|program|programme|\u0915\u094b\u0930\u094d\u0938|\u0B15\u0B4B\u0B30\u0B4D\u0B38/i.test(text));
  if (fees) {
    return spokenFees(language, desk.courses);
  }
  if (scholarshipQuestion(text)) {
    return scholarshipAnswer(text, language, true, courseInterest);
  }
  const article = hostel
    ? desk.articles.find((item) => item.category === "hostel")
    : scholarship
      ? desk.articles.find((item) => item.category === "scholarship")
      : dates
        ? desk.articles.find((item) => item.category === "dates")
        : documents
          ? desk.articles.find((item) => item.category === "documents")
          : eligibility
            ? null
            : null;
  if (eligibility) {
    const body = desk.courses.map((course) => `${course.name}: ${course.eligibility}`).join(". ");
    return prefix(language, body);
  }
  if (programme) {
    const facts = desk.courses.map((course) => ({
      name: course.name,
      duration: course.duration,
      description: course.description,
      fees: course.fees,
    }));
    const focus = asksWhichProgram(text) ? courseInterest : null;
    return facts.length ? spokenCourses(language, facts, focus) : say.unknown[language];
  }
  if ((hostel || scholarship || dates || documents) && !article) return say.unknown[language];
  if (article) return prefix(language, article.body);
  return "";
}

function prefix(language: Lang, body: string) {
  if (language === "hi") return `नॉलेज बेस के अनुसार: ${body}`;
  if (language === "or") return `ନଲେଜ୍ ବେସ୍ ଅନୁସାରେ: ${body}`;
  return `From the college knowledge base: ${body}`;
}

function wantsHuman(text: string) {
  return wantsCounsellor(text);
}

function upcomingIntake(value: string | null | undefined, courseIntake: string) {
  if (!value) return false;
  return value === courseIntake || /2026|2027/.test(value);
}

function budgetUncomfortable(text: string) {
  return /too expensive|cannot afford|can't afford|budget (nahi|not)|mahnga|महंगा|ମହଙ୍ଗା/i.test(text);
}

function safeJson(value: string) {
  try {
    return JSON.parse(value) as Record<string, unknown>;
  } catch {
    return {};
  }
}

export async function syncCallLanguage(callId: string, language: Lang | "auto") {
  if (language === "auto") return;
  await prisma.call.update({ where: { id: callId }, data: { language: langEnum(language) } });
}

export { fromEnum };

