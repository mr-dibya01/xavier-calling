# Xavier Hotel Management — delivery notes

Staff desk is Laravel (`desk`, port `8000`). Voice (`apps/voice`, port `4001`) handles calls. The Flutter employee app talks to Laravel `/api`. Public enquiry is `/enquire` on Laravel.

## What the public host must expose

- **Voice** (`apps/voice`, port `4001`) must be reachable from Exotel on `https://` and `wss://`. This is the only service Exotel needs.
- **Desk** is Laravel `desk` on port `8000`. Nothing listens on `:3000`.
- **MySQL** stays private. `docker-compose.yml` only runs MySQL 8 on port 3307. Local fallback: `npm run db:up`.

## Production start

```bash
# 1. Private database is already running and backed up.
# 2. Copy .env.example to .env and fill real values. Copy VOICE_* into desk/.env.
#    Never commit .env.
# 3. Confirm secrets without printing them:
npm run validate:env

# 4. Laravel desk
php artisan serve --host=127.0.0.1 --port=8000

# 5. Voice (required for calls)
set NODE_ENV=production
npm run start:voice
```

`NODE_ENV=production` refuses to start when `AUTH_SECRET` or `VOICE_INTERNAL_SECRET` is missing, shorter than 16 characters, or still a documented placeholder.

Public URLs must be `https://` / `wss://` on a **stable** hostname. `trycloudflare.com` tunnels change on restart and will break the Exotel Voicebot URL.

Do **not** run `npm run db:push`, `db:seed`, or any schema reset on the live database.

## HTTPS / WSS

- Exotel Voicebot WebSocket: `wss://<stable-host>/exotel/stream/<EXOTEL_INBOUND_TOKEN>?sample-rate=8000`
- Exotel status callback: `https://<stable-host>/exotel/status`
- After a hostname change, paste the new WSS URL in the Exotel Voicebot applet. Code cannot keep a tunnel hostname alive.

## Backup

```bash
mysqldump --single-transaction --routines --triggers -h 127.0.0.1 -P 3307 -u aicalling -p aicalling > aicalling-YYYYMMDD.sql
```

Keep the dump and the current `.env` (offline, not in git) before any restart or release. The last Postgres JSON copy is in `data/backups/` if you need to roll back before this cutover.

## Restore

```bash
mysql -h 127.0.0.1 -P 3307 -u aicalling -p aicalling < aicalling-YYYYMMDD.sql
```

Restore only onto the same schema. This project has no Prisma migrations folder.

## Rollback

1. Stop voice and the Laravel desk process.
2. Restore the previous application files (git checkout of the last known-good commit, or the folder copy taken before deploy).
3. Restore the dump taken in Backup if data changed.
4. Start with the previous `.env`.
5. Confirm `/health` on voice and login on Laravel `:8000`.
6. Re-paste the Exotel Voicebot WSS URL if the public hostname changed.

## External items code cannot finish

- Exotel KYC and a dedicated paid ExoPhone (trial PIN stays until Exotel removes it).
- A stable public domain and TLS certificate (not a quick tunnel).
- Paid Sarvam / Gemini / Exotel balance.
- Filling `EXOTEL_WEBHOOK_IPS` with current Exotel ranges (empty means the IP allowlist is off).
