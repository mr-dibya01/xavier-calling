# Scheduled follow-ups

The desk runs a dedicated MoVoice callback and WhatsApp reminder for each new follow-up saved with **AI call + WhatsApp reminder** selected. Use that option only with consent for both channels. Clear the checkbox for a staff task.

Dates use India time. With the default calling hours, a date-only booking on 20 December schedules WhatsApp at 8:45 AM and MoVoice at 9 AM. A 3 PM booking schedules WhatsApp at 2:45 PM. Outside calling hours the form moves the call to the next opening. A late booking sends the reminder at the next check unless the call is less than a minute away. The worker skips expired reminders. After a missed day the call stays available for staff review.

## Deployment

Run the following migration from the desk directory once per database.

```powershell
php artisan migrate --path=database/migrations/2026_12_17_000001_schedule_follow_up_channels.php
```

Use the existing MoVoice and WhatsApp channel credentials. Configure an approved WhatsApp template with one body parameter for the date and time. For example, a template could read “Xavier Hotel Management admissions will call you on {{1}}. If another time works better, please reply with your preferred date and time.”

Set WHATSAPP_TEMPLATE_FOLLOW_UP_REMINDER to the approved template name in desk/.env and WHATSAPP_FOLLOW_UP_LANGUAGE to its approved language code. Without a template the app sends a text reminder, which may fail outside an active conversation. The WhatsApp inbox records the provider error. The worker never substitutes a greeting message.

## Live operation

Only start live operation when authorized to contact scheduled students. Use one of these options.

* A dedicated worker runs with `php artisan xavier:follow-ups --work` and checks every ten seconds. Keep the machine awake with the database and network available. Restart the worker after reboot or configuration changes.
* An existing Laravel scheduler runs `xavier:follow-ups` every minute. The full scheduler also runs unrelated queues.

The form warns if it has not seen the worker in three minutes. Check MoVoice history before rescheduling an uncertain or unanswered call. A provider timeout does not cause a second scheduled call. A completed provider call closes the follow-up. The worker leaves existing Exotel jobs and older staff tasks alone. Editing the schedule of an older automatic task replaces its pending Exotel job with the new schedule.

## Offline tests

```powershell
php vendor/bin/phpunit --no-configuration tests/Feature/FollowUpScheduleTest.php
```

The tests use an in-memory database and fake HTTP responses.
