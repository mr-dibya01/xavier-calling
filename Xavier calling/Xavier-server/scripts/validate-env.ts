import { config } from "dotenv";
import path from "path";
import { missingProductionKeys, publicUrlWarnings } from "../packages/agent/src/runtime-secrets";

config({ path: path.resolve(process.cwd(), ".env") });

const missing = missingProductionKeys();
const warnings = publicUrlWarnings();

if (missing.length) {
  console.log("Missing or default production keys:");
  for (const key of missing) console.log(`- ${key}`);
} else {
  console.log("Required production keys are present.");
}

if (warnings.length) {
  console.log("Public URL warnings:");
  for (const warning of warnings) console.log(`- ${warning}`);
}

if (!process.env.EXOTEL_WEBHOOK_IPS) {
  console.log("Note: EXOTEL_WEBHOOK_IPS is empty, so the webhook IP allowlist is not enforced.");
}
