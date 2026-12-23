import { mkdirSync, writeFileSync } from "fs";
import path from "path";
import { config } from "dotenv";
import { PrismaClient } from "@prisma/client";

config();
const prisma = new PrismaClient();
const stamp = new Date().toISOString().replace(/[:.]/g, "-");
const dir = path.resolve("data/backups");
mkdirSync(dir, { recursive: true });

const data = {
  counsellor: await prisma.counsellor.findMany(),
  user: await prisma.user.findMany(),
  lead: await prisma.lead.findMany(),
  setting: await prisma.setting.findMany(),
  course: await prisma.course.findMany(),
  knowledgeArticle: await prisma.knowledgeArticle.findMany(),
  loginThrottle: await prisma.loginThrottle.findMany(),
  campaign: await prisma.campaign.findMany(),
  followUp: await prisma.followUp.findMany(),
  dialJob: await prisma.dialJob.findMany(),
  call: await prisma.call.findMany(),
  transcriptTurn: await prisma.transcriptTurn.findMany(),
  note: await prisma.note.findMany(),
  campusVisit: await prisma.campusVisit.findMany(),
  whatsAppMessage: await prisma.whatsAppMessage.findMany(),
};

const file = path.join(dir, `pg-${stamp}.json`);
writeFileSync(file, JSON.stringify(data));
const counts = Object.fromEntries(Object.entries(data).map(([key, rows]) => [key, rows.length]));
console.log("BACKUP=" + path.basename(file));
console.log(JSON.stringify(counts));
await prisma.$disconnect();
