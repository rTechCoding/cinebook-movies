/**
 * CineBook SPA History Router
 */
import { BASE_PATH, routeUrl } from './api.js';

const routes = [];
let notFoundHandler = null;

export function addRoute(pattern, handler) {
  routes.push({ pattern, handler });
}

export function setNotFound(handler) {
  notFoundHandler = handler;
}

export function getAppPath(fullPathname = window.location.pathname) {
  let p = fullPathname;
  if (BASE_PATH && p.startsWith(BASE_PATH)) {
    p = p.slice(BASE_PATH.length) || '/';
  }
  return p.startsWith('/') ? p : '/' + p;
}

export function navigate(to, replace = false) {
  const target = to.startsWith(BASE_PATH) && BASE_PATH !== '' ? to : routeUrl(to);
  if (replace) {
    window.history.replaceState({}, '', target);
  } else {
    window.history.pushState({}, '', target);
  }
  window.scrollTo({ top: 0, behavior: 'smooth' });
  resolveRoute();
}

export async function resolveRoute() {
  const path = getAppPath();
  const query = new URLSearchParams(window.location.search);

  // Highlight active nav links
  document.querySelectorAll('[data-route]').forEach((el) => {
    const r = el.getAttribute('data-route');
    const active = r === '/' ? path === '/' : path.startsWith(r);
    el.classList.toggle('active', active);
  });

  for (const r of routes) {
    if (typeof r.pattern === 'string') {
      if (r.pattern === path) {
        await r.handler({ params: {}, query, path });
        return;
      }
    } else if (r.pattern instanceof RegExp) {
      const m = path.match(r.pattern);
      if (m) {
        await r.handler({ params: m.slice(1), query, path });
        return;
      }
    }
  }

  if (notFoundHandler) {
    await notFoundHandler({ params: {}, query, path });
  }
}

export function initRouterLinks() {
  document.addEventListener('click', (e) => {
    const link = e.target.closest('a[data-link]');
    if (!link) return;
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || link.target === '_blank') return;
    e.preventDefault();
    const href = link.getAttribute('href');
    if (href) {
      let clean = href;
      if (BASE_PATH && clean.startsWith(BASE_PATH)) {
        clean = clean.slice(BASE_PATH.length) || '/';
      }
      navigate(clean);
    }
  });

  window.addEventListener('popstate', () => resolveRoute());
}
