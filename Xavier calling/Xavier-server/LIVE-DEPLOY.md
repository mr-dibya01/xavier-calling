# Xavier live deploy

Two zips:

- `Xavier-server-2026-10-29.zip` — app code (desk + voice + Flutter source)
- `Xavier-database-2026-10-29.zip` — MySQL dump of `aicalling`

Do **not** run `npm run db:push` or `npm run db:seed` after import. That can wipe or overwrite live data.

## Server needs

- Ubuntu 22.04+ (or similar)
- Node.js 20+
- PHP 8.3 with `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `curl`
- Composer
- MySQL 8 (or `docker compose up -d`)
- Nginx (or Caddy) with **HTTPS** and **WSS** on a stable domain — not trycloudflare

## 1. Unpack

```bash
unzip Xavier-server-2026-10-29.zip
cd Xavier-server
```

## 2. Database

```bash
docker compose up -d
# wait until MySQL is healthy, then:
mysql -h 127.0.0.1 -P 3307 -u aicalling -p aicalling < aicalling-2026-10-29.sql
```

If MySQL is already installed on the VPS (port 3306), create database `aicalling` utf8mb4 and import the same SQL. Then set `DATABASE_URL` and desk `DB_*` to that host/port.

Default local compose user/password is `aicalling` / `aicalling` on port **3307**. Change this on a public server.

## 3. Env files (you fill keys)

Copy examples. Do not commit them.

```bash
cp .env.example .env
cp desk/.env.example desk/.env
```

Fill from your current machine (do not paste keys into chat):

- Root `.env`: `DATABASE_URL`, `AUTH_SECRET`, `VOICE_INTERNAL_SECRET`, Sarvam, Gemini, Exotel, Wauper
- `desk/.env`: same DB, `APP_URL=https://your-domain`, `APP_KEY` (see below), `VOICE_INTERNAL_SECRET` **must match** root `.env`
- Set `NODE_ENV=production`
- Set `VOICE_PUBLIC_HTTP=https://voice.your-domain`
- Set `VOICE_PUBLIC_WSS=wss://voice.your-domain`
- Set `APP_DEBUG=false` on desk

```bash
cd desk
php artisan key:generate
php artisan storage:link
cd ..
```

Desk session tables are not in this dump. Keep `SESSION_DRIVER=file` (or `cookie`) unless you create Laravel `sessions` / `cache` / `jobs` tables yourself.

## 4. Install

```bash
npm install
npm run db:generate
```

Vendor for Laravel is already in `desk/vendor`. If PHP errors on missing packages:

```bash
cd desk && composer install --no-dev --optimize-autoloader
```

## 5. Start

```bash
# desk
cd desk
php artisan serve --host=127.0.0.1 --port=8000

# WhatsApp / campaign ticks (second terminal)
php artisan schedule:work

# voice (third terminal, repo root)
cd ..
export NODE_ENV=production
npm run start:voice
```

Put Nginx in front:

- `https://desk.your-domain` → `127.0.0.1:8000`
- `https://voice.your-domain` → `127.0.0.1:4001` with WebSocket upgrade

Exotel Voicebot stream URL:

`wss://voice.your-domain/exotel/stream/<EXOTEL_INBOUND_TOKEN>?sample-rate=8000`

Status callback: `https://voice.your-domain/exotel/status`

After any hostname change, paste the new WSS URL in the Exotel applet.

## 6. Checks

- Desk login: `https://desk.your-domain/login`
- Voice health: `https://voice.your-domain/health`
- `npm run validate:env` from repo root

## Flutter counsellor app

Source is `apps/employee`. It talks to Laravel `/api`. Point `lib/api.dart` `defaultHost()` at `https://desk.your-domain` before you build an APK. This zip is not a prebuilt `.apk`.

## Do not

- Import this dump and then seed
- Kill an unrelated Postgres on 5433
- Use a changing trycloudflare hostname in Exotel
- Put `.env` in git
