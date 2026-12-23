import { config } from "dotenv";
import { prisma } from "@ai-calling/db";
import { runTurn, type ChatMessage, type FlowState } from "@ai-calling/agent";
import { resampleLinear16 } from "../apps/voice/src/audio";

config();

async function main() {
  const pcm = Buffer.alloc(8);
  pcm.writeInt16LE(0, 0);
  pcm.writeInt16LE(16000, 2);
  pcm.writeInt16LE(-16000, 4);
  pcm.writeInt16LE(0, 6);
  const doubled = resampleLinear16(pcm, 8000, 16000);
  if (doubled.length !== 16) throw new Error(`Expected 16 resampled bytes, got ${doubled.length}`);

  const lead = await prisma.lead.create({
    data: {
      name: "New student",
      phone: `+917${Date.now().toString().slice(-9)}`,
      source: "check",
      consent: true,
      isTest: true,
      language: "EN",
      status: "NEW",
    },
  });
  const call = await prisma.call.create({
    data: { leadId: lead.id, direction: "BROWSER", status: "IN_PROGRESS", language: "EN" },
  });

  let flow: FlowState | undefined;
  const history: ChatMessage[] = [];
  const speak = async (userText: string) => {
    history.push({ role: "user", content: userText });
    const result = await runTurn({
      callId: call.id,
      leadId: lead.id,
      language: "en",
      history,
      userText,
      flow,
      direction: "BROWSER",
    });
    flow = result.flow;
    history.push({ role: "assistant", content: result.say });
    return result;
  };

  const first = await speak(
    "My name is Test Student. I am from Cuttack. I scored 90 percent in PCM. I want Bachelor of Hotel Management for 2026-27.",
  );
  const afterFacts = await prisma.lead.findUnique({ where: { id: lead.id } });
  if (afterFacts?.name !== "Test Student") throw new Error(`Name was not saved: ${afterFacts?.name}`);
  if (afterFacts?.parentDecision) throw new Error("Parent agreement must not be assumed from a volunteered profile.");
  if (first.flow.current === "interest") {
    const keen = await speak("yes");
    flow = keen.flow;
    if (keen.flow.current !== "parentDiscussed") throw new Error(`Expected parent discussion after interest, got ${keen.flow.current} say=${keen.say}`);
  } else if (first.flow.current !== "parentDiscussed") {
    throw new Error(`Expected interest or parent discussion, got ${first.flow.current} say=${first.say}`);
  }

  const discussed = await speak("haan");
  const afterDiscussed = await prisma.lead.findUnique({ where: { id: lead.id } });
  if (afterDiscussed?.parentDecision === "yes") throw new Error("haan on discussion must not save parent agreement");
  if (discussed.flow.current !== "parentAgree") throw new Error(`Expected parent agreement follow-up, got ${discussed.flow.current}`);

  const agreed = await speak("haan");
  const afterAgree = await prisma.lead.findUnique({ where: { id: lead.id } });
  if (afterAgree?.parentDecision !== "yes") throw new Error(`Expected parentDecision yes, got ${afterAgree?.parentDecision}`);
  if (agreed.say === discussed.say) throw new Error("Must not repeat the parent question after a clear haan");

  const transfer = await speak("Please connect me to a counsellor.");
  if (!transfer.pendingTransfer && !transfer.say.toLowerCase().includes("counsellor")) {
    throw new Error(`Expected counsellor handoff, say=${transfer.say}`);
  }

  await prisma.transcriptTurn.deleteMany({ where: { callId: call.id } });
  await prisma.note.deleteMany({ where: { leadId: lead.id } });
  await prisma.dialJob.deleteMany({ where: { leadId: lead.id } });
  await prisma.followUp.deleteMany({ where: { leadId: lead.id } });
  await prisma.campusVisit.deleteMany({ where: { leadId: lead.id } });
  await prisma.call.deleteMany({ where: { leadId: lead.id } });
  await prisma.lead.delete({ where: { id: lead.id } });
  console.log("Agent flow ok:", transfer.say.slice(0, 180));
}

main()
  .catch((error) => {
    console.error(error);
    process.exit(1);
  })
  .finally(async () => {
    await prisma.$disconnect();
  });
