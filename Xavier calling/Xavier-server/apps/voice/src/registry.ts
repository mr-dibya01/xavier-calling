/** Phone and lab sockets are dropped after this long with no audio or text. */
export const PHONE_SESSION_IDLE_MS = 2 * 60 * 1000;

export type TrackedSession = {
  abandon(): void;
};

export function idleExpired(lastActivity: number, now: number, idleMs = PHONE_SESSION_IDLE_MS) {
  return now - lastActivity >= idleMs;
}

export class SessionRegistry<T extends TrackedSession> {
  private current = new Map<string, T>();

  replace(id: string, next: T) {
    const previous = this.current.get(id);
    if (previous && previous !== next) previous.abandon();
    this.current.set(id, next);
    return previous;
  }

  get(id: string) {
    return this.current.get(id);
  }

  liveIds() {
    return new Set(this.current.keys());
  }

  /** Remove the socket only if it is still the owner. A replaced socket returns false. */
  drop(id: string, session: T) {
    if (this.current.get(id) !== session) return false;
    this.current.delete(id);
    return true;
  }
}
