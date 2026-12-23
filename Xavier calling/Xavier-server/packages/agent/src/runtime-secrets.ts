const MIN_SECRET = 16;

const FORBIDDEN_SECRETS = new Set([
  "",
  "dev-only-change-me",
  "replace-with-a-long-random-string",
  "replace-with-another-long-random-string",
  "change-me",
  "secret",
  "changeme",
]);

export function isProductionRuntime(env: NodeJS.ProcessEnv = process.env) {
  return env.NODE_ENV === "production";
}

/** Skip the admission questionnaire and only speak answers. Env or desk toggle. */
export function voiceOpenChat(env: NodeJS.ProcessEnv = process.env, deskFlag?: string | boolean | null) {
  if (/^(1|true|yes|on)$/i.test((env.VOICE_OPEN_CHAT || "").trim())) return true;
  if (deskFlag === true) return true;
  if (typeof deskFlag === "string" && /^(1|true|yes|on)$/i.test(deskFlag.trim())) return true;
  return false;
}

export function isForbiddenSecret(value: string | undefined) {
  const secret = (value || "").trim();
  return secret.length < MIN_SECRET || FORBIDDEN_SECRETS.has(secret);
}

export function requireServerSecret(name: string, value: string | undefined) {
  if (isForbiddenSecret(value)) {
    throw new Error(`${name} is missing or using a default value. Set a unique secret of at least ${MIN_SECRET} characters before starting in production.`);
  }
  return (value || "").trim();
}

export function assertProductionSecrets(env: NodeJS.ProcessEnv = process.env) {
  if (!isProductionRuntime(env)) return;
  requireServerSecret("AUTH_SECRET", env.AUTH_SECRET);
  requireServerSecret("VOICE_INTERNAL_SECRET", env.VOICE_INTERNAL_SECRET);
}

export function authSecretValue(env: NodeJS.ProcessEnv = process.env) {
  if (isProductionRuntime(env)) return requireServerSecret("AUTH_SECRET", env.AUTH_SECRET);
  const value = (env.AUTH_SECRET || "").trim();
  return value || "dev-only-change-me";
}

export const REQUIRED_PRODUCTION_KEYS = [
  "DATABASE_URL",
  "AUTH_SECRET",
  "VOICE_INTERNAL_SECRET",
  "EXOTEL_INBOUND_TOKEN",
  "SARVAM_API_KEY",
  "VOICE_PUBLIC_HTTP",
  "VOICE_PUBLIC_WSS",
] as const;

export function missingProductionKeys(env: NodeJS.ProcessEnv = process.env) {
  const missing: string[] = [];
  for (const key of REQUIRED_PRODUCTION_KEYS) {
    const value = (env[key] || "").trim();
    if (!value) missing.push(key);
    else if ((key === "AUTH_SECRET" || key === "VOICE_INTERNAL_SECRET") && isForbiddenSecret(value)) missing.push(key);
  }
  return missing;
}

export function publicUrlWarnings(env: NodeJS.ProcessEnv = process.env) {
  const warnings: string[] = [];
  const http = (env.VOICE_PUBLIC_HTTP || "").trim();
  const wss = (env.VOICE_PUBLIC_WSS || "").trim();
  if (http && !http.startsWith("https://")) warnings.push("VOICE_PUBLIC_HTTP must use https:// on a public host");
  if (wss && !wss.startsWith("wss://")) warnings.push("VOICE_PUBLIC_WSS must use wss:// on a public host");
  if (wss.includes("trycloudflare.com") || http.includes("trycloudflare.com")) {
    warnings.push("trycloudflare.com hostnames change on restart and are not a stable client domain");
  }
  return warnings;
}
