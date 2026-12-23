import { config } from "dotenv";
import path from "path";
import { PrismaClient } from "@prisma/client";

for (const root of [process.cwd(), path.resolve(process.cwd(), "../.."), path.resolve(process.cwd(), "../../..")]) {
  config({ path: path.join(root, ".env") });
}

export * from "@prisma/client";

const globalForPrisma = globalThis as unknown as { prisma?: PrismaClient };

export const prisma = globalForPrisma.prisma ?? new PrismaClient();

if (process.env.NODE_ENV !== "production") {
  globalForPrisma.prisma = prisma;
}
