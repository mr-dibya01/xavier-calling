import { config } from "dotenv";
import { hashSync } from "bcryptjs";
import { PrismaClient } from "@prisma/client";
import { HOTEL_ARTICLES } from "../../agent/src/hotel-knowledge";

config();

const prisma = new PrismaClient();

function requireStaffPassword(name: string) {
  const value = process.env[name] || "";
  if (value.length < 12 || value.toLowerCase() === "college@123") {
    throw new Error(`${name} must be at least 12 characters. Set it in the environment, then run npm run db:seed again to create or reset the login.`);
  }
  return value;
}

function requireStaffEmail(name: string) {
  const value = (process.env[name] || "").trim().toLowerCase();
  if (!value.includes("@")) throw new Error(`${name} must be an email address before seeding.`);
  return value;
}

async function main() {
  const adminEmail = requireStaffEmail("ADMIN_EMAIL");
  const adminPassword = requireStaffPassword("ADMIN_PASSWORD");
  const adminHash = hashSync(adminPassword, 10);

  await prisma.setting.upsert({ where: { key: "collegeName" }, update: { value: "Xavier Hotel Management" }, create: { key: "collegeName", value: "Xavier Hotel Management" } });
  await prisma.setting.upsert({ where: { key: "admissionTarget" }, update: { value: "210" }, create: { key: "admissionTarget", value: "210" } });
  await prisma.setting.upsert({ where: { key: "callingStart" }, update: {}, create: { key: "callingStart", value: "9" } });
  await prisma.setting.upsert({ where: { key: "callingEnd" }, update: { value: "20" }, create: { key: "callingEnd", value: "20" } });
  await prisma.setting.upsert({ where: { key: "exoPhone" }, update: {}, create: { key: "exoPhone", value: "" } });
  await prisma.setting.upsert({ where: { key: "collegeCity" }, update: {}, create: { key: "collegeCity", value: "Bhubaneswar" } });
  await prisma.setting.upsert({ where: { key: "collegePhone" }, update: {}, create: { key: "collegePhone", value: "" } });
  await prisma.setting.upsert({ where: { key: "collegeEmail" }, update: {}, create: { key: "collegeEmail", value: "" } });
  await prisma.setting.upsert({ where: { key: "collegeWebsite" }, update: {}, create: { key: "collegeWebsite", value: "" } });
  await prisma.setting.upsert({ where: { key: "collegeAddress" }, update: {}, create: { key: "collegeAddress", value: "" } });
  await prisma.setting.upsert({ where: { key: "academicYear" }, update: {}, create: { key: "academicYear", value: "2026-27" } });
  await prisma.setting.upsert({ where: { key: "defaultLanguage" }, update: {}, create: { key: "defaultLanguage", value: "or" } });
  await prisma.setting.upsert({ where: { key: "voiceOpenChat" }, update: {}, create: { key: "voiceOpenChat", value: "false" } });

  const existingAdmin = await prisma.user.findFirst({ where: { OR: [{ email: adminEmail }, { role: "ADMIN" }] } });
  if (existingAdmin) {
    await prisma.user.update({
      where: { id: existingAdmin.id },
      data: { email: adminEmail, name: "Admission Admin", role: "ADMIN", passwordHash: adminHash },
    });
  } else {
    await prisma.user.create({
      data: { email: adminEmail, name: "Admission Admin", role: "ADMIN", passwordHash: adminHash },
    });
  }
  const courses = [
    {
      name: "Bachelor of Hotel Management",
      eligibility: "+2 with minimum 50%",
      fees: "₹2,94,000 course fee. At admission: ₹34,000. Scholarship: 60% or above → ₹30,000.",
      duration: "3 years",
      seats: "60",
      intake: "2026-27",
      description: "Hotel operations, kitchen, and front office on the Bhubaneswar campus. Hotel and cruise careers. Scholarship: 60% or above → ₹30,000.",
    },
    {
      name: "Master of Hotel Management",
      eligibility: "Graduation with minimum 45%",
      fees: "₹1,64,000 course fee. At admission: ₹34,000. Scholarship: 70% or above → ₹30,000.",
      duration: "2 years",
      seats: "30",
      intake: "2026-27",
      description: "Two-year postgraduate programme in hotel operations, management, and hospitality leadership. Scholarship: 70% or above → ₹30,000.",
    },
    {
      name: "Diploma in Hotel Management",
      eligibility: "Can be pursued after 10th or +2",
      fees: "₹84,000 course fee. At admission: ₹34,000. Scholarship: 60% → ₹10,000.",
      duration: "1 year",
      seats: "60",
      intake: "2026-27",
      description: "Hands-on hotel management diploma covering kitchen, service, front office, and housekeeping. Scholarship: 60% → ₹10,000.",
    },
    {
      name: "PG in Hotel Management",
      eligibility: "Graduation",
      fees: "₹94,000 course fee. At admission: ₹34,000. Scholarship: ₹10,000.",
      duration: "1.5 years",
      seats: "60",
      intake: "2026-27",
      description: "1.5-year postgraduate programme in hotel management after graduation. Scholarship: ₹10,000.",
    },
  ];
  for (const course of courses) {
    await prisma.course.upsert({ where: { name: course.name }, update: course, create: course });
  }

  for (const article of HOTEL_ARTICLES) {
    await prisma.knowledgeArticle.upsert({ where: { title: article.title }, update: article, create: article });
  }

  console.log(`Seeded admission desk. Admin login: ${adminEmail}. Password was taken from ADMIN_PASSWORD and is not printed.`);
}

main()
  .catch((error) => {
    console.error(error);
    process.exit(1);
  })
  .finally(async () => {
    await prisma.$disconnect();
  });

