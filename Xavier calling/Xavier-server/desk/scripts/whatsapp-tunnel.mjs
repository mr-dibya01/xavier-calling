// Run with Node 22+ while Desk is running on port 8146. Each run creates
// a new private callback URL. Replace the callback in Wauper after restart.
import { createServer } from 'node:http';
import { randomBytes } from 'node:crypto';
import { readFileSync, writeFileSync } from 'node:fs';
import { parseEnv } from 'node:util';
import { spawn } from 'node:child_process';
import { join } from 'node:path';

const { WHATSAPP_WEBHOOK_VERIFY_TOKEN: token } = parseEnv(readFileSync(new URL('../.env', import.meta.url), 'utf8'));
if (!token) throw Error('Missing WhatsApp verification token');
const target = 'http://127.0.0.1:8146/hooks/whatsapp';
const headers = { 'X-Hook-Token': token, 'Content-Type': 'application/json' };
const probe = await fetch(target + '?challenge=desk-ready', { headers, redirect: 'error' });
if (!probe.ok || await probe.text() !== 'desk-ready') throw Error('Desk webhook verification failed');

const path = '/hooks/whatsapp/' + randomBytes(32).toString('hex');
const port = Number(process.env.WA_RELAY_PORT || 18146);
if (!Number.isInteger(port) || port < 1024 || port > 65535) throw Error('Invalid relay port');
const output = new URL('../storage/app/whatsapp-callback'+(port === 18146 ? '' : '-'+port)+'.txt', import.meta.url);
const server = createServer(async (req, res) => {
    const finish = (status, body = '') => res.writeHead(status, {
        'Content-Type': 'text/plain', 'Cache-Control': 'no-store',
    }).end(body);
    try {
        const url = new URL(req.url, 'http://localhost');
        if (url.pathname !== path) return finish(404);
        if (req.method === 'GET') {
            return finish(200, url.searchParams.get('hub.challenge') ?? url.searchParams.get('challenge') ?? url.searchParams.get('challange') ?? '');
        }
        if (req.method !== 'POST') return finish(405);
        const chunks = [];
        let size = 0;
        for await (const chunk of req) {
            size += chunk.length;
            if (size > 1048576) return finish(413);
            chunks.push(chunk);
        }
        const body = Buffer.concat(chunks);
        if (!/^application\/json\b/i.test(req.headers['content-type'] || '')) return finish(415);
        try { JSON.parse(body.toString()); } catch { return finish(400); }
        const upstream = await fetch(target, { method: 'POST', headers, body, redirect: 'error', signal: AbortSignal.timeout(90000) });
        const result = await upstream.json().catch(() => null);
        const outcome = ['ignored', 'duplicate', 'protected', 'paused', 'optOut', 'intent'].find(k => result?.[k]);
        console.log(new Date().toISOString(), upstream.status, outcome || 'unknown');
        // Never expose debug responses, cookies or private lead data.
        return upstream.ok && result?.ok ? finish(200, 'OK') : finish(502);
    } catch {
        return finish(502);
    }
});
server.listen(port, '127.0.0.1', () => {
    const exe = join(process.env.LOCALAPPDATA, 'Programs', 'cloudflared', 'cloudflared.exe');
    const tunnel = spawn(exe, ['tunnel', '--no-autoupdate', '--protocol', 'http2', '--url', 'http://127.0.0.1:'+port], {windowsHide: true});
    let base;
    tunnel.stderr.on('data', chunk => {
        const line = chunk.toString();
        base ||= line.match(/https:\/\/[a-z0-9-]+\.trycloudflare\.com/)?.[0];
        if (base && line.includes('Registered tunnel connection')) {
            writeFileSync(output, base + path, { mode: 0o600 });
            console.log(new Date().toISOString(), 'Ready', output.pathname.split('/').at(-1));
        }
        if (line.includes(' ERR ')) console.error(new Date().toISOString(), 'Cloudflare connection error');
    });
    tunnel.on('exit', () => process.exit(1));
    process.on('exit', () => {
        tunnel.kill();
        writeFileSync(output, '');
    });
});
