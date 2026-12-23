import { config } from "dotenv";
import { PrismaClient } from "@prisma/client";

config();
const prisma = new PrismaClient();
const tables = [
  ["User", () => prisma.user.count()],
  ["Counsellor", () => prisma.counsellor.count()],
  ["Lead", () => prisma.lead.count()],
  ["Call", () => prisma.call.count()],
  ["TranscriptTurn", () => prisma.transcriptTurn.count()],
  ["FollowUp", () => prisma.followUp.count()],
  ["Campaign", () => prisma.campaign.count()],
  ["DialJob", () => prisma.dialJob.count()],
  ["Course", () => prisma.course.count()],
  ["KnowledgeArticle", () => prisma.knowledgeArticle.count()],
  ["Note", () => prisma.note.count()],
  ["Setting", () => prisma.setting.count()],
  ["CampusVisit", () => prisma.campusVisit.count()],
  ["WhatsAppMessage", () => prisma.whatsAppMessage.count()],
  ["LoginThrottle", () => prisma.loginThrottle.count()],
];
for (const [name, count] of tables) {
  console.log(name + "=" + (await count()));
}
await prisma.$disconnect();
