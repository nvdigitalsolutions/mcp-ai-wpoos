// SPDX-License-Identifier: MIT
/**
 * @fileoverview API client. All requests are same-origin; the CSRF token is attached to
 * every mutating call. Errors are normalized to ApiError.
 */

let csrfToken = '';

export function setCsrf(token) {
  csrfToken = token || '';
}

export function getCsrf() {
  return csrfToken;
}

export class ApiError extends Error {
  constructor(status, code, message, details) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.code = code;
    this.details = details;
  }
}

async function request(method, path, body) {
  const headers = {};
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  if (csrfToken && !['GET', 'HEAD'].includes(method)) headers['X-CSRF-Token'] = csrfToken;

  let response;
  try {
    response = await fetch(path, {
      method,
      headers,
      credentials: 'same-origin',
      body: body === undefined ? undefined : JSON.stringify(body),
    });
  } catch {
    throw new ApiError(0, 'network_error', 'Cannot reach the server. Check your connection.');
  }

  const type = response.headers.get('content-type') || '';
  let payload = null;
  if (type.includes('application/json')) {
    payload = await response.json().catch(() => null);
  } else {
    payload = await response.text().catch(() => '');
  }

  if (!response.ok) {
    const error = payload && typeof payload === 'object' ? payload.error || {} : {};
    if (
      response.status === 401 &&
      !path.startsWith('/api/v1/login') &&
      !path.startsWith('/api/v1/setup')
    ) {
      window.dispatchEvent(new CustomEvent('nvoos:session-expired'));
    }
    throw new ApiError(
      response.status,
      error.code || 'request_failed',
      error.message || `Request failed (${response.status}).`,
      error.details,
    );
  }

  return payload && typeof payload === 'object' && 'data' in payload ? payload.data : payload;
}

export const api = {
  get: (path) => request('GET', path),
  post: (path, body = {}) => request('POST', path, body),
  patch: (path, body = {}) => request('PATCH', path, body),
  del: (path, body = {}) => request('DELETE', path, body),
};

/** Download a server-generated file (CSV export). */
export async function download(path) {
  const response = await fetch(path, { credentials: 'same-origin' });
  if (!response.ok) {
    throw new ApiError(response.status, 'download_failed', 'Download failed.');
  }
  const blob = await response.blob();
  const disposition = response.headers.get('content-disposition') || '';
  const match = /filename="([^"]+)"/.exec(disposition);
  const filename = match ? match[1] : 'download.csv';
  const url = URL.createObjectURL(blob);
  const anchor = document.createElement('a');
  anchor.href = url;
  anchor.download = filename;
  document.body.append(anchor);
  anchor.click();
  anchor.remove();
  setTimeout(() => URL.revokeObjectURL(url), 2000);
}
