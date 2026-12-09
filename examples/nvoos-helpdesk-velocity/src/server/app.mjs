// SPDX-License-Identifier: MIT
/**
 * @fileoverview HTTP shell: routing, security headers, CSRF/origin enforcement, static
 * serving with ETag revalidation, and stable JSON error envelopes.
 *
 * Same-origin only. There is deliberately no CORS surface: the app is
 * designed to be served by one Velocity app on one origin.
 */

import { access, readFile, stat } from 'node:fs/promises';
import { constants as fsConstants } from 'node:fs';
import { randomUUID } from 'node:crypto';
import { extname, join, resolve, sep } from 'node:path';
import { gzipSync } from 'node:zlib';
import { coreRoutes } from './routes.mjs';
import { settingsRoutes } from './routes-settings.mjs';
import { evaluateSla } from './sla.mjs';
import { policyForTicket } from './domain.mjs';
import {
  ApiError,
  parseCookies,
  RateLimiter,
  readJson,
  safeEqual,
  sendJson,
  serializeCookie,
} from './util.mjs';
import {
  checkCsrf,
  pruneSessions,
  readSession,
  touchSession,
} from './auth.mjs';

const ROUTES = [...coreRoutes, ...settingsRoutes];

const MIME = {
  '.html': 'text/html; charset=utf-8',
  '.js': 'text/javascript; charset=utf-8',
  '.mjs': 'text/javascript; charset=utf-8',
  '.css': 'text/css; charset=utf-8',
  '.json': 'application/json; charset=utf-8',
  '.svg': 'image/svg+xml',
  '.png': 'image/png',
  '.jpg': 'image/jpeg',
  '.jpeg': 'image/jpeg',
  '.gif': 'image/gif',
  '.webp': 'image/webp',
  '.ico': 'image/x-icon',
  '.woff': 'font/woff',
  '.woff2': 'font/woff2',
  '.txt': 'text/plain; charset=utf-8',
  '.map': 'application/json; charset=utf-8',
};

const COMPRESSIBLE = new Set(['.html', '.js', '.mjs', '.css', '.json', '.svg', '.txt', '.map']);
const MIN_GZIP = 1024;

const CSP = [
  "default-src 'self'",
  "base-uri 'none'",
  "connect-src 'self'",
  "font-src 'self'",
  "form-action 'self'",
  "frame-ancestors 'none'",
  "img-src 'self' data:",
  "media-src 'self'",
  "object-src 'none'",
  "script-src 'self'",
  "style-src 'self'",
  "worker-src 'none'",
].join('; ');

const staticCache = new Map();

function log(level, event, fields = {}) {
  const line = JSON.stringify({ level, event, at: new Date().toISOString(), ...fields });
  if (level === 'error') console.error(line);
  else console.log(line);
}

function clientIp(req, config) {
  if (config.trustProxy) {
    const forwarded = String(req.headers['x-forwarded-for'] || '').split(',')[0].trim();
    if (forwarded) return forwarded.replace(/^::ffff:/, '');
  }
  return String(req.socket.remoteAddress || '').replace(/^::ffff:/, '') || 'unknown';
}

function isSecure(req, config) {
  if (config.secureCookies) return true;
  if (config.baseUrl.startsWith('https://')) return true;
  if (config.trustProxy) {
    return String(req.headers['x-forwarded-proto'] || '').split(',')[0].trim() === 'https';
  }
  return Boolean(req.socket.encrypted);
}

function expectedOrigin(req, config, secure) {
  const host = config.trustProxy
    ? String(req.headers['x-forwarded-host'] || req.headers.host || '')
    : String(req.headers.host || '');
  return `${secure ? 'https' : 'http'}://${host}`;
}

function originAllowed(req, config, secure) {
  const origin = req.headers.origin;
  if (!origin) return true; // non-browser client (curl, tests)
  if (origin === expectedOrigin(req, config, secure)) return true;
  if (config.baseUrl && origin === config.baseUrl) return true;
  return false;
}

function baseHeaders(secure) {
  const headers = {
    'X-Content-Type-Options': 'nosniff',
    'X-Frame-Options': 'DENY',
    'Referrer-Policy': 'strict-origin-when-cross-origin',
    'Permissions-Policy': 'camera=(), microphone=(), geolocation=(), payment=()',
    'Cross-Origin-Opener-Policy': 'same-origin',
    'Cross-Origin-Resource-Policy': 'same-origin',
  };
  if (secure) headers['Strict-Transport-Security'] = 'max-age=86400';
  return headers;
}

function applyHeaders(res, headers) {
  for (const [name, value] of Object.entries(headers)) res.setHeader(name, value);
}

function addSetCookies(res, cookies) {
  if (!cookies || !cookies.length) return;
  const existing = res.getHeader('Set-Cookie');
  const list = existing ? (Array.isArray(existing) ? existing.slice() : [String(existing)]) : [];
  res.setHeader('Set-Cookie', [...list, ...cookies]);
}

function matchRoute(method, pathname) {
  for (const route of ROUTES) {
    if (route.method !== method) continue;
    const match = route.pattern.exec(pathname);
    if (match) {
      return {
        route,
        params: match.slice(1).map((value) => {
          try {
            return decodeURIComponent(value);
          } catch {
            return value;
          }
        }),
      };
    }
  }
  return null;
}

function etagMatches(header, etag) {
  if (!header) return false;
  const wanted = etag.replace(/^W\//, '').trim();
  return header
    .split(',')
    .some((candidate) => candidate.trim().replace(/^W\//, '') === wanted);
}

async function loadStatic(file) {
  const info = await stat(file);
  const cached = staticCache.get(file);
  if (cached && cached.size === info.size && cached.mtimeMs === info.mtimeMs) return cached;
  const body = await readFile(file);
  const entry = {
    body,
    size: body.length,
    mtimeMs: info.mtimeMs,
    etag: `W/"${body.length.toString(16)}-${Math.floor(info.mtimeMs).toString(16)}"`,
    gzip: null,
  };
  if (body.length <= 4 * 1024 * 1024) staticCache.set(file, entry);
  return entry;
}

function within(root, candidate) {
  const rootPath = resolve(root) + sep;
  return resolve(candidate).startsWith(rootPath);
}

async function serveStatic(req, res, url, config, secure) {
  if (!['GET', 'HEAD'].includes(req.method)) {
    res.writeHead(405, { Allow: 'GET, HEAD', ...baseHeaders(secure) });
    res.end();
    return;
  }

  let pathname;
  try {
    pathname = decodeURIComponent(url.pathname);
  } catch {
    res.writeHead(400, baseHeaders(secure));
    res.end('Bad request');
    return;
  }

  if (pathname === '/robots.txt') {
    const body = Buffer.from('User-agent: *\nDisallow: /\n');
    res.writeHead(200, {
      ...baseHeaders(secure),
      'Content-Type': 'text/plain; charset=utf-8',
      'Content-Length': body.length,
      'Cache-Control': 'public, max-age=300',
    });
    res.end(req.method === 'HEAD' ? undefined : body);
    return;
  }

  const relative = pathname === '/' ? 'index.html' : pathname.replace(/^\/+/, '');
  let file = join(config.clientDir, relative);
  if (!within(config.clientDir, file)) {
    res.writeHead(404, baseHeaders(secure));
    res.end('Not found');
    return;
  }

  try {
    const info = await stat(file);
    if (info.isDirectory()) file = join(file, 'index.html');
  } catch {
    // Hash routing means only extensionless navigation paths fall back to
    // the shell; a missing .js/.css must 404 loudly instead of returning HTML.
    if (extname(pathname)) {
      res.writeHead(404, { ...baseHeaders(secure), 'Content-Type': 'text/plain; charset=utf-8' });
      res.end('Not found');
      return;
    }
    file = join(config.clientDir, 'index.html');
  }

  let entry;
  try {
    entry = await loadStatic(file);
  } catch {
    res.writeHead(404, { ...baseHeaders(secure), 'Content-Type': 'text/plain; charset=utf-8' });
    res.end('Not found');
    return;
  }

  const ext = extname(file).toLowerCase();
  const isHtml = ext === '.html';
  const headers = {
    ...baseHeaders(secure),
    'Content-Type': MIME[ext] || 'application/octet-stream',
    'Cache-Control': 'no-cache',
    ETag: entry.etag,
    Vary: 'Accept-Encoding',
  };
  if (isHtml) headers['Content-Security-Policy'] = CSP;

  if (etagMatches(req.headers['if-none-match'], entry.etag)) {
    res.writeHead(304, headers);
    res.end();
    return;
  }

  let body = entry.body;
  if (COMPRESSIBLE.has(ext) && entry.size >= MIN_GZIP) {
    const accept = String(req.headers['accept-encoding'] || '').toLowerCase();
    if (accept.includes('gzip') || accept.includes('br')) {
      if (!entry.gzip) entry.gzip = gzipSync(entry.body);
      body = entry.gzip;
      headers['Content-Encoding'] = 'gzip';
    }
  }

  headers['Content-Length'] = body.length;
  res.writeHead(200, headers);
  res.end(req.method === 'HEAD' ? undefined : body);
}

function apiError(res, error, requestId, secure) {
  const status = error instanceof ApiError ? error.status : 500;
  const payload =
    error instanceof ApiError
      ? { error: { code: error.code, message: error.message, details: error.details || undefined, requestId } }
      : { error: { code: 'internal_error', message: 'Something went wrong. Try again.', requestId } };
  if (!error.status || status >= 500) {
    log('error', 'request.failed', {
      requestId,
      message: error instanceof Error ? error.message : String(error),
      stack: error instanceof Error ? error.stack : undefined,
    });
  }
  if (res.headersSent) {
    res.destroy();
    return;
  }
  applyHeaders(res, baseHeaders(secure));
  sendJson(res, status, payload);
}

/**
 * Build the request handler.
 *
 * @param {{ config: object, store: object }} options
 */
export function createApp({ config, store }) {
  const limiter = new RateLimiter();
  const startedAt = Date.now();

  return async function handle(req, res) {
    const requestId = randomUUID();
    const started = Date.now();
    const secure = isSecure(req, config);
    let url;
    try {
      url = new URL(req.url || '/', `${secure ? 'https' : 'http'}://${req.headers.host || 'localhost'}`);
    } catch {
      res.writeHead(400, baseHeaders(secure));
      res.end();
      return;
    }
    res.setHeader('X-Request-Id', requestId);

    try {
      if (req.method === 'OPTIONS') {
        res.writeHead(405, { ...baseHeaders(secure), Allow: 'GET, POST, PATCH, DELETE' });
        res.end();
        return;
      }

      if (url.pathname === '/api/health' || url.pathname === '/api/v1/health') {
        applyHeaders(res, baseHeaders(secure));
        sendJson(res, 200, {
          status: 'ok',
          version: config.version,
          mode: config.mode,
          uptimeSeconds: Math.round((Date.now() - startedAt) / 1000),
        });
        return;
      }

      if (url.pathname === '/api/ready' || url.pathname === '/api/v1/ready') {
        applyHeaders(res, baseHeaders(secure));
        try {
          await access(config.dataDir, fsConstants.W_OK);
          sendJson(res, 200, { status: 'ready' });
        } catch {
          sendJson(res, 503, { status: 'unavailable', reason: 'data_dir_not_writable' });
        }
        return;
      }

      if (!url.pathname.startsWith('/api/')) {
        await serveStatic(req, res, url, config, secure);
        log('info', 'http.static', {
          requestId,
          method: req.method,
          path: url.pathname,
          status: res.statusCode,
          durationMs: Date.now() - started,
        });
        return;
      }

      const matched = matchRoute(req.method, url.pathname);
      if (!matched) {
        applyHeaders(res, baseHeaders(secure));
        sendJson(res, 404, { error: { code: 'not_found', message: 'Endpoint not found.', requestId } });
        return;
      }

      const { route, params } = matched;
      const mutating = !['GET', 'HEAD'].includes(req.method);

      if (mutating && !originAllowed(req, config, secure)) {
        throw new ApiError(403, 'origin_rejected', 'Cross-origin requests are not allowed.');
      }

      const resolved = readSession(store.state, req, config);
      if (resolved && touchSession(resolved.session)) store.mutate(() => {});

      if (mutating) {
        const cookies = parseCookies(req.headers.cookie);
        if (route.csrf === 'preauth') {
          const header = String(req.headers['x-csrf-token'] || '');
          const cookie = cookies[config.session.csrfCookie] || '';
          if (!header || !cookie || !safeEqual(header, cookie)) {
            throw new ApiError(403, 'csrf_failed', 'Security token missing or expired. Reload and try again.');
          }
        } else if (route.csrf) {
          if (!resolved) throw new ApiError(401, 'unauthorized', 'Authentication required.');
          if (!checkCsrf(req, resolved.session)) {
            throw new ApiError(403, 'csrf_failed', 'Security token missing or expired. Reload and try again.');
          }
        }
      }

      let body = {};
      if (mutating) {
        const type = String(req.headers['content-type'] || '').toLowerCase();
        const hasBody =
          Number(req.headers['content-length'] || 0) > 0 || Boolean(req.headers['transfer-encoding']);
        if (hasBody) {
          if (!type.startsWith('application/json')) {
            throw new ApiError(415, 'unsupported_media_type', 'Expected application/json.');
          }
          body = await readJson(req, config.limits.jsonBytes);
        }
      }

      const pendingCookies = [];
      const ctx = {
        req,
        res,
        url,
        config,
        store,
        requestId,
        ip: clientIp(req, config),
        requestSecure: secure,
        user: resolved?.user || null,
        session: resolved?.session || null,
        resolved,
        body,
        params,
        now: () => new Date(),
        cookies: () => parseCookies(req.headers.cookie),
        rate: (key, max, windowMs) => limiter.hit(key, max, windowMs),
        evaluateSla: (ticket) => {
          const policy = policyForTicket(store.state, ticket);
          if (!ticket.sla || !policy) return null;
          return evaluateSla(ticket.sla, ticket, policy, new Date());
        },
        pruneSessions: () => {
          const removed = pruneSessions(store.state, config);
          if (removed) store.mutate(() => {});
          return removed;
        },
        setPreauthCsrf: (token) => {
          pendingCookies.push(
            serializeCookie(config.session.csrfCookie, token, {
              httpOnly: false,
              sameSite: 'Lax',
              secure,
              path: '/',
              maxAge: Math.floor(config.session.absoluteMs / 1000),
            }),
          );
        },
        pendingCookies,
      };

      let result;
      try {
        result = await route.handler(ctx);
      } finally {
        addSetCookies(res, pendingCookies);
      }

      if (result && result.raw !== undefined) {
        const payload = Buffer.isBuffer(result.raw) ? result.raw : Buffer.from(String(result.raw));
        applyHeaders(res, baseHeaders(secure));
        res.writeHead(result.status || 200, {
          'Content-Type': result.contentType || 'application/octet-stream',
          'Content-Length': payload.length,
          'Cache-Control': 'no-store',
          ...(result.headers || {}),
        });
        res.end(payload);
      } else {
        const status = result?.status || 200;
        addSetCookies(res, result?.cookies || []);
        applyHeaders(res, baseHeaders(secure));
        sendJson(res, status, { data: result?.data });
      }

      log('info', 'http.api', {
        requestId,
        method: req.method,
        path: url.pathname,
        status: res.statusCode,
        durationMs: Date.now() - started,
        userId: resolved?.user?.id || null,
        ip: ctx.ip,
      });
    } catch (error) {
      apiError(res, error, requestId, secure);
      log('warn', 'http.api_error', {
        requestId,
        method: req.method,
        path: url.pathname,
        status: error instanceof ApiError ? error.status : 500,
        code: error instanceof ApiError ? error.code : 'internal_error',
        durationMs: Date.now() - started,
      });
    }
  };
}
