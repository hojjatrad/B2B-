// سرور MVP: HTTP + API دامنه + سرویس فرانت‌اند استاتیک (SPA).
// بدون هیچ وابستگی خارجی — فقط Node >= 22.
import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { Store, seedDemo } from './src/store.js';
import { createApi } from './src/api.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PUBLIC_DIR = path.join(__dirname, 'public');

const MIME = {
    '.html': 'text/html; charset=utf-8',
    '.js': 'text/javascript; charset=utf-8',
    '.css': 'text/css; charset=utf-8',
    '.json': 'application/json; charset=utf-8',
    '.svg': 'image/svg+xml',
    '.png': 'image/png',
    '.ico': 'image/x-icon',
};

const jsonReplacer = (_key, value) => (typeof value === 'bigint' ? Number(value) : value);

function readBody(req) {
    return new Promise((resolve, reject) => {
        const chunks = [];
        let size = 0;
        req.on('data', (chunk) => {
            size += chunk.length;
            if (size > 1024 * 1024) { reject(new Error('request body too large')); req.destroy(); return; }
            chunks.push(chunk);
        });
        req.on('end', () => {
            const raw = Buffer.concat(chunks).toString('utf8');
            if (!raw) return resolve({});
            try { resolve(JSON.parse(raw)); } catch { resolve({}); }
        });
        req.on('error', reject);
    });
}

export function createAppServer(dbPath = ':memory:') {
    const store = new Store(dbPath);
    seedDemo(store);
    const api = createApi(store);

    const server = http.createServer(async (req, res) => {
        const url = new URL(req.url || '/', 'http://localhost');
        const sendJson = (status, data) => {
            res.writeHead(status, { 'Content-Type': 'application/json; charset=utf-8' });
            res.end(JSON.stringify(data, jsonReplacer));
        };

        try {
            if (url.pathname.startsWith('/api/')) {
                // احراز هویت با Bearer token
                let user = null;
                const auth = req.headers.authorization || '';
                if (auth.startsWith('Bearer ')) {
                    const row = store.get(
                        `SELECT u.* FROM sessions s JOIN users u ON u.id=s.user_id WHERE s.token=?`,
                        auth.slice(7),
                    );
                    if (row) user = row;
                }
                const body = req.method === 'GET' ? {} : await readBody(req);
                const result = await api.handle({
                    method: req.method,
                    path: url.pathname,
                    query: Object.fromEntries(url.searchParams),
                    body,
                    user,
                    ip: req.socket.remoteAddress,
                });
                return sendJson(result.status, result.body);
            }

            // فایل‌های استاتیک فرانت‌اند (+ fallback به index برای SPA)
            const safePath = path.normalize(path.join(PUBLIC_DIR, url.pathname === '/' ? 'index.html' : url.pathname));
            if (!safePath.startsWith(PUBLIC_DIR)) {
                res.writeHead(403); res.end('Forbidden'); return;
            }
            fs.stat(safePath, (err, stat) => {
                const filePath = !err && stat.isFile() ? safePath : path.join(PUBLIC_DIR, 'index.html');
                fs.readFile(filePath, (readErr, data) => {
                    if (readErr) { res.writeHead(404); res.end('Not found'); return; }
                    const type = MIME[path.extname(filePath)] || 'application/octet-stream';
                    res.writeHead(200, { 'Content-Type': type, 'Cache-Control': 'no-cache' });
                    res.end(data);
                });
            });
            return undefined;
        } catch (err) {
            console.error('[server] error:', err);
            return sendJson(500, { error: 'خطای داخلی سرور', detail: String(err && err.message || err) });
        }
    });

    server.store = store;
    return server;
}

const isMain = process.argv[1] && import.meta.url === pathToFileURL(path.resolve(process.argv[1])).href;
if (isMain) {
    const port = Number(process.env.PORT || 4173);
    const dbPath = process.env.MVP_DB_PATH || path.join(__dirname, 'data', 'mvp.db');
    fs.mkdirSync(path.dirname(dbPath), { recursive: true });
    const server = createAppServer(dbPath);
    server.listen(port, '0.0.0.0', () => {
        console.log(`B2B Trade MVP running at http://0.0.0.0:${port} (db: ${dbPath})`);
    });
}
