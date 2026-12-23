import { inboundLeadDefaults } from "@ai-calling/agent";

export const TERMINAL_CALL_STATUSES = ["COMPLETED", "NO_ANSWER", "BUSY", "FAILED"] as const;

export function shouldReuseCall(call: { status: string } | null | undefined) {
  return Boolean(call && !TERMINAL_CALL_STATUSES.includes(call.status as (typeof TERMINAL_CALL_STATUSES)[number]));
}

export function inboundLeadCreateData(phone: string) {
  return {
    name: "Inbound caller",
    phone,
    source: inboundLeadDefaults.source,
    consent: inboundLeadDefaults.consent,
    callbackOk: true,
    isTest: inboundLeadDefaults.isTest,
    language: "AUTO" as const,
    status: "NEW" as const,
  };
}

export function isUniqueConstraint(error: unknown) {
  return Boolean(error && typeof error === "object" && "code" in error && (error as { code: string }).code === "P2002");
}
