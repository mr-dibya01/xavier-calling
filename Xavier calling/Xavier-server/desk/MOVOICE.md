# Movoice test calls in Xavier Desk

In desk/.env, set MOVOICE_BASE=https://testing.movoice.ai/api/v1, MOVOICE_API_KEY and MOVOICE_AGENT_ID. Keep keys on the server. Set MOVOICE_WEBHOOK_SECRET only after Movoice registers the callback. Restart the local server if it has cached configuration.

Run from desk on a new installation. The shared database must already contain the Xavier Lead table. The migration is already installed on this local copy.

```powershell
php artisan migrate --path=database/migrations/2026_12_16_000001_create_movoice_calls_table.php
php artisan serve --host=127.0.0.1 --port=8146
```

## Test without a public webhook

In a separate PowerShell terminal in desk, run `./scripts/movoice-poll.ps1` to sync every 90 seconds. Stop with Ctrl+C. For a one-time sync run `php artisan movoice:poll`. A deployment already running Laravel schedule:work includes the polling task. Use only one worker. The general scheduler also runs existing Xavier messaging tasks.

The poller reads completed calls for the configured Movoice agent. Calls without a matching CRM lead ID will not appear on a student page. The poller never starts calls.

1. Log into the Desk and open Leads. Use an existing consented lead with your own number. Adding a new lead may trigger other Xavier automations.
2. Choose **Call with AI** and confirm once. **Call phone** still uses the existing voice provider.
3. After hanging up, allow one sync interval and refresh Movoice AI calls. Expand the entry to check the agent, time, duration, summary and transcript when supplied.
4. If a request times out, check provider history before initiating another call.

## Signed callback

Have Movoice register POST https://YOUR-PUBLIC-DESK-HOST/movoice/webhook. Route only this path to the local Desk during testing. Keep the local debug application private. The voice server is separate. Preserve the body bytes and X-Movoice headers. Until the signing secret is installed, callbacks return 401 and polling can be used.

## Isolated tests

Run the tests in tests/Feature/MovoiceTest.php with PHPUnit. They use in-memory SQLite and fake HTTP responses. They never dial a phone.
