export type AccessActor = {
  role: string;
  counsellorId: string | null;
};

export const inboundLeadDefaults = { consent: false, isTest: false, source: "inbound" } as const;
export const labLeadDefaults = { consent: false, isTest: true, source: "browser-lab" } as const;

export function canAccessLead(actor: AccessActor, lead: { ownerId: string | null }) {
  if (actor.role === "ADMIN") return true;
  return Boolean(actor.counsellorId) && actor.counsellorId === lead.ownerId;
}
