import { PrismaClient } from "@prisma/client";
import { config } from "dotenv";
import path from "path";

config({ path: path.resolve(process.cwd(), ".env") });
const prisma = new PrismaClient();
const result = await prisma.whatsAppMessage.updateMany({
  where: {
    status: "FAILED",
    lastError: { contains: "401" },
    lead: { name: "Divya" },
  },
  data: { status: "QUEUED" },
});
console.log(JSON.stringify({ requeued: result.count, lead: "Divya" }));
await prisma.$disconnect();
