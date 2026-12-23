# Xavier Connect | Counsellor workflow

Open [Connect](http://127.0.0.1:8010/counsellor) on the local CRM computer. Sign in with an approved counsellor account linked to a counsellor record. The existing CRM also has a Xavier Connect shortcut. Admin sessions and staff previews cannot use this app.

## Daily workflow

1. Start with Due by today. It includes earlier pending tasks. Read the scheduled time before calling. Upcoming covers later dates. Counts represent students, so several reminders for one person count once.
2. Use Call queue for active enquiries with consent. Dated work through today comes first, followed by unscheduled enquiries and then future work. Hot leads take priority within the same time group. Search by name, phone or course.
3. Check the student's number, course, preferred language, best time and recent history. Use Student file for corrections and Manage leads for intake in the shared CRM.
4. Call student opens the device dialer. WhatsApp opens the external chat. AI call requires confirmation and uses the configured provider. Opening a dialer does not create a completed call.
5. Save the manual outcome and notes after the call. Complete any fulfilled reminder separately. Use Next student to advance. On mobile, the back link returns to the filtered list.
6. End the shift by checking Due by today and Called today. Called today counts distinct assigned students with a counsellor call record today in IST. It does not measure talk time or calls connected.

## Suggested call script

- “Namaste, main Xavier admissions team se bol rahi hoon. Kya abhi do minute baat karna convenient hai?”
- “Main aapka poora naam aur uski spelling confirm kar sakti hoon?”
- “Aap kis course ke baare mein jaanna chahte hain?”
- “Aapki last qualification kya hai?”
- “Aapke liye abhi sabse important sawaal kya hai?”
- “Kya aap campus visit karna chahenge?”
- “Main kis date aur time par dobara call karun?”
- “Kya main details isi number par WhatsApp kar sakti hoon?”

Ask one question at a time. Skip information the student has already confirmed.

## Outcome handling

| Outcome | Result |
|---|---|
| Interested | Updates interest and keeps hot priority if already hot |
| Callback | Saves a future personal reminder and call together in IST |
| Busy, no answer or incomplete | Records the attempt. Add a retry reminder when appropriate |
| Not interested | Uses the CRM opt-out workflow and removes the lead from the active queue |
| Wrong number | Revokes consent, cancels pending dial jobs and skips queued messages to that number |
| Campus visit | Books or moves a visit. The CRM may mark the lead hot and alert staff |

## Rollout

- The app is a responsive web interface on the existing Laravel server. A phone needs a reachable HTTPS deployment. The local loopback address only works on the host.
- Permissions govern calls, follow-ups, messaging and visits. No student data is added by the screenshots or tests.
- A manual log uses save time. Recordings appear only when an original HTTPS recording is available. Device calls and external chat content are not automatically recorded.
- Personal reminders do not send messages. Existing automated tasks can be rescheduled. Date-only automatic calls start at 9 AM IST or the configured opening time if later. A worker and approved WhatsApp template are needed for automatic delivery.
- Before a live pilot, verify the provider voice, contact permissions, reminder delivery and recording availability with an authorized test number. Review missed follow-ups and duplicate contacts after the first shift.
