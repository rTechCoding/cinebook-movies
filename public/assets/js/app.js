/**
 * CineBook Application Entrypoint
 */

import { Api, routeUrl, setCsrfToken } from './api.js';
import { State, applyTheme, bootstrapApp, hydrateLibraryIndex, notifyStateChange, subscribe } from './state.js';
import { init5DBackground, initSpotlightCursor } from './effects.js';
import { addRoute, setNotFound, initRouterLinks, navigate, resolveRoute } from './router.js';
import { esc, showToast, closeModal } from './components.js';
import {
  renderHomePage,
  renderMoviesPage,
  renderMovieDetailsPage,
  renderBooksPage,
  renderBookDetailsPage,
  renderSearchPage,
  renderExplorePage,
  renderTrendingPage,
} from './pages.js';
import {
  renderLibraryPage,
  renderSingleListPage,
  renderProfilePage,
  renderSettingsPage,
  renderAuthPage,
  renderStaticPage,
} from './pages_user.js';
import { renderAdminPage } from './pages_admin.js';

function registerAllRoutes() {
  addRoute('/', renderHomePage);
  addRoute('/movies', renderMoviesPage);
  addRoute(/^\/movie\/([^/]+)$/, renderMovieDetailsPage);
  addRoute('/books', renderBooksPage);
  addRoute(/^\/book\/([^/]+)$/, renderBookDetailsPage);
  addRoute('/search', renderSearchPage);
  addRoute('/explore', renderExplorePage);
  addRoute('/trending', renderTrendingPage);
  addRoute('/library', renderLibraryPage);
  addRoute('/favorites', () => renderSingleListPage('favorites'));
  addRoute('/watchlist', () => renderSingleListPage('watchlist'));
  addRoute('/reading-list', () => renderSingleListPage('reading-list'));
  addRoute('/profile', renderProfilePage);
  addRoute('/settings', renderSettingsPage);
  addRoute('/login', (ctx) => renderAuthPage('login', ctx));
  addRoute('/signup', (ctx) => renderAuthPage('signup', ctx));
  addRoute('/forgot-password', (ctx) => renderAuthPage('forgot-password', ctx));
  addRoute('/reset-password', (ctx) => renderAuthPage('reset-password', ctx));
  addRoute('/verify-email', (ctx) => renderAuthPage('verify-email', ctx));
  addRoute('/about', () => renderStaticPage('about'));
  addRoute('/contact', () => renderStaticPage('contact'));
  addRoute('/privacy', () => renderStaticPage('privacy'));
  addRoute('/terms', () => renderStaticPage('terms'));
  addRoute('/admin', renderAdminPage);
  setNotFound(() => renderStaticPage('404'));
}

function renderHeaderUserUI() {
  const authWrap = document.getElementById('auth-header-actions');
  const notifWrap = document.getElementById('notifications-wrapper');
  const notifBadge = document.getElementById('notif-badge');
  const notifPanel = document.getElementById('notif-panel');

  if (!authWrap) return;

  if (!State.user) {
    notifWrap?.classList.add('hidden');
    authWrap.innerHTML = `
      <div style="display:flex;align-items:center;gap:0.45rem;">
        <a href="${routeUrl('/login')}" class="btn btn-outline btn-sm" data-link>Login</a>
        <a href="${routeUrl('/signup')}" class="btn btn-primary btn-sm desktop-only" data-link>Sign Up</a>
      </div>
    `;
    return;
  }

  const u = State.user;
  notifWrap?.classList.remove('hidden');
  const unreadCount = (State.notifications || []).filter((n) => !Number(n.is_read)).length;
  notifBadge?.classList.toggle('hidden', unreadCount === 0);

  if (notifPanel) {
    notifPanel.innerHTML = `
      <div style="display:flex;justify-content:space-between;align-items:center;padding:0.4rem 0.6rem;border-bottom:1px solid var(--border-subtle);margin-bottom:0.4rem;">
        <strong style="font-size:0.86rem;">Notifications</strong>
        <button type="button" id="mark-notif-read" style="background:none;border:none;color:var(--accent-blue);font-size:0.78rem;cursor:pointer;">Mark all read</button>
      </div>
      ${(State.notifications || []).length
        ? State.notifications.map((n) => `
            <a href="${routeUrl(n.link || '/library')}" data-link class="dropdown-item" style="flex-direction:column;align-items:flex-start;gap:0.15rem;opacity:${Number(n.is_read) ? 0.7 : 1};">
              <strong style="font-size:0.84rem;color:var(--text-primary);">${esc(n.title)}</strong>
              <span style="font-size:0.78rem;">${esc(n.message)}</span>
            </a>
          `).join('')
        : `<p style="padding:0.8rem;margin:0;font-size:0.84rem;color:var(--text-muted);">No notifications.</p>`}
    `;

    notifPanel.querySelector('#mark-notif-read')?.addEventListener('click', async () => {
      await Api.post('/notifications/read').catch(() => {});
      State.notifications = State.notifications.map((n) => ({ ...n, is_read: 1 }));
      notifyStateChange();
    });
  }

  const initial = esc((u.full_name || u.username || 'U').slice(0, 1).toUpperCase());
  const isAdmin = ['admin', 'moderator'].includes(u.role);

  authWrap.innerHTML = `
    <div class="dropdown-wrap">
      <button type="button" id="user-menu-btn" class="avatar-pill" aria-expanded="false">
        <span class="avatar-circle">${u.avatar_url ? `<img src="${esc(u.avatar_url)}" alt="">` : initial}</span>
        <span class="desktop-only">${esc(u.username)}</span>
      </button>
      <div id="user-menu-dropdown" class="glass-dropdown hidden">
        <a href="${routeUrl('/library')}" data-link class="dropdown-item">My Library</a>
        <a href="${routeUrl('/favorites')}" data-link class="dropdown-item">Favorites</a>
        <a href="${routeUrl('/watchlist')}" data-link class="dropdown-item">Watchlist</a>
        <a href="${routeUrl('/reading-list')}" data-link class="dropdown-item">Reading List</a>
        <a href="${routeUrl('/profile')}" data-link class="dropdown-item">Profile</a>
        <a href="${routeUrl('/settings')}" data-link class="dropdown-item">Settings</a>
        ${isAdmin ? `<a href="${routeUrl('/admin')}" data-link class="dropdown-item dropdown-item-admin">Admin Panel</a>` : ''}
        <button type="button" id="logout-btn" class="dropdown-item dropdown-item-danger">Logout</button>
      </div>
    </div>
  `;
 
  const menuBtn = document.getElementById('user-menu-btn');
  const menuDrop = document.getElementById('user-menu-dropdown');
  menuBtn?.addEventListener('click', (e) => {
    e.stopPropagation();
    menuDrop.classList.toggle('hidden');
    notifPanel?.classList.add('hidden');
  }); 

  menuDrop?.querySelectorAll('a').forEach((a) => a.addEventListener('click', () => menuDrop.classList.add('hidden')));

  document.getElementById('logout-btn')?.addEventListener('click', async () => {
    const outRes = await Api.post('/auth/logout').catch(() => null);
    if (outRes?.data?.csrf_token) setCsrfToken(outRes.data.csrf_token);
    State.user = null;
    State.notifications = [];
    hydrateLibraryIndex(null);
    notifyStateChange();
    showToast('Logged out successfully.');
    navigate('/');
  });
}

function initGlobalSearchOverlay() {
  const overlay = document.getElementById('search-overlay');
  const trigger = document.getElementById('global-search-trigger');
  const backdrop = document.getElementById('search-overlay-backdrop');
  const input = document.getElementById('global-search-input');
  const form = document.getElementById('global-search-form');
  const clearBtn = document.getElementById('clear-search-btn');
  const voiceBtn = document.getElementById('voice-search-btn');
  const body = document.getElementById('search-suggestions-body');

  let activeCat = 'all';
  let debounceTimer = null;

  const openSearch = () => {
    overlay?.classList.remove('hidden');
    setTimeout(() => input?.focus(), 40);
    fetchSuggestions(input?.value.trim() || '');
  };

  const closeSearch = () => {
    overlay?.classList.add('hidden');
  };

  const fetchSuggestions = async (q) => {
    if (!body) return;
    try {
      const res = await Api.get('/search/suggest', { q });
      const { suggestions, recent, trending } = res.data;

      let html = '';
      if (suggestions?.length) {
        html += `<div><small style="color:var(--text-muted);text-transform:uppercase;font-weight:600;">Instant Suggestions</small>`;
        html += suggestions.map((s) => `
          <a href="${routeUrl(s.url)}" data-link class="suggest-item" data-close-search>
            ${s.image
              ? `<img src="${esc(s.image)}" alt="" class="suggest-thumb" onerror="this.replaceWith(Object.assign(document.createElement('div'),{className:'suggest-thumb',style:'display:grid;place-items:center;font-size:0.7rem;font-weight:700;text-transform:uppercase;',textContent:'${esc(s.type)}'}))" onload="if(this.naturalWidth<=2){this.onerror()}">`
              : `<div class="suggest-thumb" style="display:grid;place-items:center;font-size:0.7rem;font-weight:700;text-transform:uppercase;">${esc(s.type)}</div>`}
            <div>
              <strong style="display:block;font-size:0.92rem;">${esc(s.title)}</strong>
              <small style="color:var(--text-muted);">${esc(s.type.toUpperCase())} &middot; ${esc(s.subtitle)}</small>
            </div>
          </a>
        `).join('');
        html += `</div>`;
      }

      if (recent?.length) {
        html += `<div><small style="color:var(--text-muted);text-transform:uppercase;font-weight:600;">Recent Searches</small><div style="display:flex;flex-wrap:wrap;gap:0.45rem;margin-top:0.45rem;">` +
          recent.map((r) => `<a href="${routeUrl('/search?q=' + encodeURIComponent(r.query))}" data-link data-close-search class="chip">${esc(r.query)}</a>`).join('') +
          `</div></div>`;
      }

      if (trending?.length) {
        html += `<div><small style="color:var(--text-muted);text-transform:uppercase;font-weight:600;">Trending Searches</small><div style="display:flex;flex-wrap:wrap;gap:0.45rem;margin-top:0.45rem;">` +
          trending.map((t) => `<a href="${routeUrl('/search?q=' + encodeURIComponent(t.query))}" data-link data-close-search class="chip">${esc(t.query)}</a>`).join('') +
          `</div></div>`;
      }

      body.innerHTML = html || `<p style="color:var(--text-muted);">Type at least 2 characters to search movies, books, actors, directors, and authors.</p>`;
      body.querySelectorAll('[data-close-search]').forEach((el) => el.addEventListener('click', closeSearch));
    } catch (err) {
      body.innerHTML = `<p style="color:var(--text-muted);">${esc(err.message)}</p>`;
    }
  };

  trigger?.addEventListener('click', openSearch);
  backdrop?.addEventListener('click', closeSearch);

  document.addEventListener('keydown', (e) => {
    if (e.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)) {
      e.preventDefault();
      openSearch();
    } else if (e.key === 'Escape') {
      closeSearch();
      closeModal();
    }
  });

  input?.addEventListener('input', () => {
    const val = input.value.trim();
    clearBtn?.classList.toggle('hidden', val === '');
    clearTimeout(debounceTimer);
    if (val.length >= 2 && body) {
      body.innerHTML = `<p style="color:var(--text-muted);font-size:0.9rem;">Searching across movies, books, and people...</p>`;
    }
    debounceTimer = setTimeout(() => fetchSuggestions(val), 250);
  });

  clearBtn?.addEventListener('click', () => {
    if (input) input.value = '';
    clearBtn.classList.add('hidden');
    fetchSuggestions('');
    input?.focus();
  });

  document.querySelectorAll('[data-scat]').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('[data-scat]').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      activeCat = btn.dataset.scat;
    });
  });

  form?.addEventListener('submit', (e) => {
    e.preventDefault();
    const q = input?.value.trim() || '';
    closeSearch();
    navigate(`/search?q=${encodeURIComponent(q)}&category=${encodeURIComponent(activeCat)}`);
  });

  // Voice Search via Web Speech API
  const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
  if (!SpeechRec && voiceBtn) {
    voiceBtn.style.opacity = '0.45';
    voiceBtn.title = 'Voice search is not supported in this browser';
  }
  voiceBtn?.addEventListener('click', () => {
    if (!SpeechRec) {
      showToast('Voice search is not supported in this browser.', true);
      return;
    }
    const rec = new SpeechRec();
    rec.lang = 'en-US';
    rec.interimResults = false;
    rec.onstart = () => showToast('Listening... speak your search query');
    rec.onresult = (ev) => {
      const spoken = ev.results?.[0]?.[0]?.transcript || '';
      if (input && spoken) {
        input.value = spoken;
        clearBtn?.classList.remove('hidden');
        fetchSuggestions(spoken);
      }
    };
    rec.onerror = () => showToast('Voice capture cancelled or unavailable.', true);
    rec.start();
  });
}

function initHeaderAndDrawerControls() {
  // Theme toggle
  document.getElementById('theme-toggle-btn')?.addEventListener('click', async () => {
    const next = State.theme === 'dark' ? 'light' : 'dark';
    applyTheme(next, true);
    if (State.user) {
      Api.put('/preferences', {
        theme: next,
        preferred_language: State.user.preferred_language || 'en',
        favorite_movie_genres: State.user.favorite_movie_genres || [],
        favorite_book_categories: State.user.favorite_book_categories || [],
        favorite_authors: State.user.favorite_authors || [],
        reduced_motion: State.reducedMotion,
      }).catch(() => {});
    }
  });

  // Notifications dropdown
  const notifBtn = document.getElementById('notif-btn');
  const notifPanel = document.getElementById('notif-panel');
  notifBtn?.addEventListener('click', (e) => {
    e.stopPropagation();
    notifPanel?.classList.toggle('hidden');
    document.getElementById('user-menu-dropdown')?.classList.add('hidden');
  });

  document.addEventListener('click', () => {
    notifPanel?.classList.add('hidden');
    document.getElementById('user-menu-dropdown')?.classList.add('hidden');
  });

  // Mobile Drawer
  const drawer = document.getElementById('mobile-drawer');
  const closeDrawer = () => drawer?.classList.add('hidden');
  document.getElementById('mobile-menu-btn')?.addEventListener('click', () => drawer?.classList.remove('hidden'));
  document.getElementById('mobile-drawer-close')?.addEventListener('click', closeDrawer);
  document.getElementById('mobile-drawer-backdrop')?.addEventListener('click', closeDrawer);
  drawer?.querySelectorAll('a').forEach((a) => a.addEventListener('click', closeDrawer));

  // Modal close
  document.getElementById('cb-modal-close')?.addEventListener('click', closeModal);
  document.getElementById('cb-modal-backdrop')?.addEventListener('click', closeModal);
}

async function boot() {
  subscribe(renderHeaderUserUI);
  initHeaderAndDrawerControls();
  initGlobalSearchOverlay();
  initRouterLinks();
  registerAllRoutes();

  const loader = document.getElementById('cine-loader');
  if (loader) {
    loader.classList.add('is-done');
  }

  init5DBackground();
  initSpotlightCursor();

  await bootstrapApp();
  renderHeaderUserUI();
  await resolveRoute();
}

boot();
