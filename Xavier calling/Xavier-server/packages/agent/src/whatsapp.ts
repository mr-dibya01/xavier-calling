/** Wauper Account Settings API key is CRM identity only. WhatsApp send needs Channels Access Token plus Phone Number ID. */

export type WhatsAppSendResult = {
  ok: boolean;
  skipped?: boolean;
  retryable?: boolean;
  status?: number;
  error?: string;
  usedFallback?: boolean;
};

export function wauperConfigured(env: NodeJS.ProcessEnv = process.env) {
  return Boolean((env.WAUPER_API_KEY || "").trim());
}

export function whatsappSendConfigured(env: NodeJS.ProcessEnv = process.env) {
  const token = (env.WAUPER_CHANNEL_TOKEN || env.WHATSAPP_TOKEN || "").trim();
  const phoneId = (env.WAUPER_PHONE_ID || env.WHATSAPP_PHONE_ID || "").trim();
  return Boolean(token && phoneId);
}

export function wauperCampaign(template: string, env: NodeJS.ProcessEnv = process.env) {
  const mapped = env[`WAUPER_CAMPAIGN_${template.replace(/-/g, "_").toUpperCase()}`];
  if (mapped && mapped.trim()) return mapped.trim();
  if (template === "fees-scholarship") return (env.WAUPER_CAMPAIGN_FEES || "fees-scholarship").trim();
  return template;
}

export function graphError(payload: unknown, status: number) {
  if (payload && typeof payload === "object") {
    const record = payload as {
      error?:
        | string
        | {
            code?: number | string;
            error_subcode?: number | string;
            message?: string;
            error_user_msg?: string;
            error_data?: { details?: string };
          };
      message?: string;
      success?: boolean;
    };
    if (typeof record.error === "string" && record.error.trim()) return record.error.trim().slice(0, 500);
    const error = typeof record.error === "object" && record.error ? record.error : undefined;
    const parts: string[] = [];
    if (error?.code != null && String(error.code).trim()) parts.push(String(error.code));
    if (error?.error_subcode != null && String(error.error_subcode).trim()) parts.push(String(error.error_subcode));
    if (error?.message) parts.push(error.message);
    if (error?.error_user_msg && error.error_user_msg !== error.message) parts.push(error.error_user_msg);
    if (error?.error_data?.details) parts.push(error.error_data.details);
    if (record.message && !parts.includes(record.message)) parts.push(record.message);
    if (parts.length) return parts.join(": ").slice(0, 500);
    try {
      const raw = JSON.stringify(payload).slice(0, 500);
      if (raw && raw !== "{}") return raw;
    } catch {
      /* ignore */
    }
  }
  return `Graph ${status}`;
}

export function is24hWindowError(error: string, status?: number) {
  return /131047|more than 24 hours|outside the 24/.test(error) || status === 131047;
}

export function isRetryableWhatsAppError(error: string, status?: number) {
  if (status === 401 || status === 402 || status === 408 || status === 429) return true;
  if (status != null && status >= 500) return true;
  return /131042|130429|133016|unauthorized|payment method|business eligibility|wallet|credit line|insufficient (coin|wallet|balance)|number status|not registered|not connected|not active|channel not active|\bpending\b|graph 401|oauth/i.test(
    error,
  );
}

export function whatsappPersistStatus(result: Pick<WhatsAppSendResult, "ok" | "skipped" | "retryable">) {
  if (result.ok) return "SENT" as const;
  if (result.skipped || result.retryable) return "QUEUED" as const;
  return "FAILED" as const;
}

function graphBase(env: NodeJS.ProcessEnv = process.env) {
  const base = (env.WAUPER_META_URL || "https://crmapi.wauper.com/api/meta").replace(/\/$/, "");
  const version = (env.WAUPER_GRAPH_VERSION || "v19.0").trim() || "v19.0";
  return { base, version };
}

async function postGraph(url: string, token: string, payload: Record<string, unknown>) {
  const response = await fetch(url, {
    method: "POST",
    headers: {
      Authorization: `Bearer ${token}`,
      "Content-Type": "application/json",
    },
    body: JSON.stringify(payload),
  });
  const json = await response.json().catch(() => null);
  return {
    ok: response.ok,
    status: response.status,
    json,
    error: graphError(json, response.status),
  };
}

export async function inspectWauperPhone(env: NodeJS.ProcessEnv = process.env): Promise<{
  ok: boolean;
  connected?: boolean;
  status?: string | number;
  error?: string;
  retryable?: boolean;
}> {
  const token = (env.WAUPER_CHANNEL_TOKEN || env.WHATSAPP_TOKEN || "").trim();
  const phoneId = (env.WAUPER_PHONE_ID || env.WHATSAPP_PHONE_ID || "").trim();
  if (!token || !phoneId) {
    return { ok: false, retryable: true, error: "Wauper Channels Access Token and Phone Number ID are not set" };
  }
  const { base, version } = graphBase(env);
  const response = await fetch(
    `${base}/${version}/${phoneId}?fields=status,display_phone_number,quality_rating,code_verification_status`,
    { headers: { Authorization: `Bearer ${token}` } },
  );
  const json = (await response.json().catch(() => null)) as
    | {
        status?: string;
        code_verification_status?: string;
        error?: { message?: string; code?: number };
      }
    | null;
  const error = graphError(json, response.status);
  if (!response.ok) {
    return {
      ok: false,
      connected: false,
      status: response.status,
      error,
      retryable: isRetryableWhatsAppError(error, response.status),
    };
  }
  const numberStatus = String(json?.status || json?.code_verification_status || "").trim();
  const connected = /^connected$/i.test(numberStatus);
  if (!connected) {
    return {
      ok: false,
      connected: false,
      status: numberStatus || "PENDING",
      error: `Number status ${numberStatus || "PENDING"}`,
      retryable: true,
    };
  }
  return { ok: true, connected: true, status: numberStatus };
}

export async function sendWauperCampaign(input: {
  to: string;
  name?: string | null;
  template: string;
  source?: string;
  body?: string;
}): Promise<WhatsAppSendResult> {
  const token = (process.env.WAUPER_CHANNEL_TOKEN || process.env.WHATSAPP_TOKEN || "").trim();
  const phoneId = (process.env.WAUPER_PHONE_ID || process.env.WHATSAPP_PHONE_ID || "").trim();
  if (!token || !phoneId) {
    return { ok: false, skipped: true, retryable: true, error: "Wauper Channels Access Token and Phone Number ID are not set" };
  }
  const to = String(input.to || "").replace(/[^\d+]/g, "");
  if (!to) return { ok: false, status: 400, retryable: false, error: "Missing destination phone" };
  const envKey = `WHATSAPP_TEMPLATE_${input.template.replace(/-/g, "_").toUpperCase()}`;
  const templateName = (process.env[envKey] || "").trim();
  const payload: Record<string, unknown> = {
    messaging_product: "whatsapp",
    to: to.replace(/^\+/, ""),
  };
  if (templateName) {
    payload.type = "template";
    payload.template = { name: templateName, language: { code: "en" } };
  } else {
    payload.type = "text";
    payload.text = { body: (input.body || wauperCampaign(input.template)).slice(0, 4096) };
  }
  const { base, version } = graphBase();
  const url = `${base}/${version}/${phoneId}/messages`;
  const first = await postGraph(url, token, payload);
  if (first.ok) return { ok: true, status: first.status };
  if (payload.type === "text" && is24hWindowError(first.error, first.status)) {
    const fallback = await postGraph(url, token, {
      messaging_product: "whatsapp",
      to: to.replace(/^\+/, ""),
      type: "template",
      template: { name: "hello_world", language: { code: "en" } },
    });
    if (fallback.ok) return { ok: true, status: fallback.status, usedFallback: true };
    return {
      ok: false,
      status: fallback.status,
      retryable: isRetryableWhatsAppError(fallback.error, fallback.status),
      error: fallback.error,
      usedFallback: true,
    };
  }
  return {
    ok: false,
    status: first.status,
    retryable: isRetryableWhatsAppError(first.error, first.status),
    error: first.error,
  };
}
