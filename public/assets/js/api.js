/**
 * CineBook REST API Client
 */

const cfg = window.__CINEBOOK_CONFIG__ || { basePath: '', csrfToken: '' };
 
export const BASE_PATH = cfg.basePath || '';
let csrfToken = cfg.csrfToken || '';
const getCache = new Map();
const GET_CACHE_TTL_MS = 120000;

export function setCsrfToken(token) {
  if (token) csrfToken = token;
}

export function clearApiCache() {
  getCache.clear();
}

export function routeUrl(path) {
  const clean = path.startsWith('/') ? path : '/' + path;
  return `${BASE_PATH}${clean}`;
}

export async function apiFetch(endpoint, options = {}) {
  const method = (options.method || 'GET').toUpperCase();
  const headers = {
    Accept: 'application/json',
    ...(options.headers || {}),
  };

  if (method !== 'GET' && method !== 'HEAD') {
    headers['Content-Type'] = 'application/json';
    headers['X-CSRF-Token'] = csrfToken;
    getCache.clear();
  }

  let url = `${BASE_PATH}/api${endpoint.startsWith('/') ? endpoint : '/' + endpoint}`;
  if (options.params) {
    const qs = new URLSearchParams();
    Object.entries(options.params).forEach(([k, v]) => {
      if (v !== undefined && v !== null && String(v).trim() !== '') {
        qs.set(k, String(v));
      }
    });
    const str = qs.toString();
    if (str) url += (url.includes('?') ? '&' : '?') + str;
  }
 
  const cacheable = method === 'GET' && !endpoint.startsWith('/bootstrap') && !endpoint.startsWith('/library') && !endpoint.startsWith('/admin');
  if (cacheable && getCache.has(url)) {
    const hit = getCache.get(url);
    if (Date.now() - hit.ts < GET_CACHE_TTL_MS) {
      return hit.payload;
    }
    getCache.delete(url);
  }

  const res = await fetch(url, {
    method,
    headers,
    credentials: 'same-origin',
    body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
  });

  const payload = await res.json().catch(() => ({
    success: false,
    error: { message: 'Invalid response from server.' },
  }));

  if (!res.ok || !payload.success) {
    const err = new Error(payload?.error?.message || `Request failed (${res.status})`);
    err.status = res.status;
    err.code = payload?.error?.code || 'API_ERROR';
    throw err;
  }

  if (cacheable) {
    getCache.set(url, { ts: Date.now(), payload });
  }

  return payload;
}

export const Api = {
  get: (ep, params) => apiFetch(ep, { method: 'GET', params }),
  post: (ep, body = {}) => apiFetch(ep, { method: 'POST', body }),
  put: (ep, body = {}) => apiFetch(ep, { method: 'PUT', body }),
  del: (ep, body = {}) => apiFetch(ep, { method: 'DELETE', body }),
};
