export function istParts(date = new Date()) {
  const parts = new Intl.DateTimeFormat("en-US", {
    timeZone: "Asia/Kolkata",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    hourCycle: "h23",
  }).formatToParts(date);
  const get = (type: string) => Number(parts.find((part) => part.type === type)?.value);
  return {
    year: get("year"),
    month: get("month"),
    day: get("day"),
    hour: get("hour"),
    minute: get("minute"),
  };
}

export function istWallToUtc(year: number, month: number, day: number, hour: number, minute: number) {
  return new Date(Date.UTC(year, month - 1, day, hour - 5, minute - 30, 0));
}

export function withinCallingWindow(startHour: number, endHour: number, date = new Date()) {
  const { hour } = istParts(date);
  return hour >= startHour && hour < endHour;
}

export function isNightHour(startHour = 9, endHour = 20, date = new Date()) {
  return !withinCallingWindow(startHour, endHour, date);
}

export function slotWithinWindow(from: Date, startHour: number, endHour: number) {
  const parts = istParts(from);
  if (parts.hour < startHour) {
    return istWallToUtc(parts.year, parts.month, parts.day, startHour, 0);
  }
  if (parts.hour >= endHour) {
    const next = istWallToUtc(parts.year, parts.month, parts.day, startHour, 0);
    next.setUTCDate(next.getUTCDate() + 1);
    return next;
  }
  return from;
}

export function nextIstSlot(daysAhead: number, hour: number, minute: number, from = new Date()) {
  const parts = istParts(from);
  const date = istWallToUtc(parts.year, parts.month, parts.day, hour, minute);
  date.setUTCDate(date.getUTCDate() + daysAhead);
  return date;
}

export function normalizePhone(input: string): string | null {
  const digits = input.replace(/\D/g, "");
  if (digits.length === 10) return `+91${digits}`;
  if (digits.length === 11 && digits.startsWith("0")) return `+91${digits.slice(1)}`;
  if (digits.length === 12 && digits.startsWith("91")) return `+${digits}`;
  if (input.trim().startsWith("+") && digits.length >= 11 && digits.length <= 15) return `+${digits}`;
  return null;
}
