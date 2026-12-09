/**
 * CineBook Central Reactive State & Library Helpers
 */
import { Api, setCsrfToken } from './api.js';

export const State = {
  user: null,
  settings: {
    site_name: 'CineBook',
    tmdb_configured: false,
    hero_autoplay_ms: 7000,
    enable_registration: true,
    google_oauth_enabled: false,
    google_client_id: '',
  },
  libraryIndex: {
    favorites: new Set(),
    watchlist: new Set(),
    reading_list: {},
    watched_movies: new Set(),
    completed_books: new Set(),
  },
  notifications: [],
  theme: localStorage.getItem('cb_theme') || 'light',
  reducedMotion: localStorage.getItem('cb_reduced_motion') === 'true',
};

const listeners = new Set();

export function subscribe(fn) {
  listeners.add(fn);
  return () => listeners.delete(fn);
}

export function notifyStateChange() {
  listeners.forEach((fn) => {
    try { fn(State); } catch (e) { console.error(e); }
  });
}

export function applyTheme(theme, persist = false) {
  State.theme = theme === 'dark' ? 'dark' : 'light';
  document.documentElement.setAttribute('data-theme', State.theme);
  if (persist) {
    localStorage.setItem('cb_theme', State.theme);
  }
}

export function applyReducedMotion(flag) {
  State.reducedMotion = Boolean(flag);
  document.documentElement.setAttribute('data-reduced-motion', State.reducedMotion ? 'true' : 'false');
  localStorage.setItem('cb_reduced_motion', State.reducedMotion ? 'true' : 'false');
}

export function hydrateLibraryIndex(idx) {
  if (!idx) {
    State.libraryIndex = {
      favorites: new Set(),
      watchlist: new Set(),
      reading_list: {},
      watched_movies: new Set(),
      completed_books: new Set(),
    };
    return;
  }
  State.libraryIndex = {
    favorites: new Set(idx.favorites || []),
    watchlist: new Set(idx.watchlist || []),
    reading_list: idx.reading_list || {},
    watched_movies: new Set(idx.watched_movies || []),
    completed_books: new Set(idx.completed_books || []),
  };
}

export async function bootstrapApp() {
  applyTheme(State.theme);
  applyReducedMotion(State.reducedMotion || window.matchMedia('(prefers-reduced-motion: reduce)').matches);

  try {
    const res = await Api.get('/bootstrap');
    const data = res.data;
    setCsrfToken(data.csrf_token);
    State.user = data.user || null;
    State.settings = { ...State.settings, ...(data.settings || {}) };
    State.notifications = data.notifications || [];
    hydrateLibraryIndex(data.library_index);

    if (State.user) {
      if (localStorage.getItem('cb_theme')) {
        applyTheme(localStorage.getItem('cb_theme'));
      } else if (State.user.theme) {
        applyTheme(State.user.theme);
      }
      if (State.user.reduced_motion !== undefined) applyReducedMotion(State.user.reduced_motion);
    }
    notifyStateChange();
  } catch (err) {
    console.error('Bootstrap error:', err);
  }
}

export function isFavorite(type, id) {
  return State.libraryIndex.favorites.has(`${type}:${id}`);
}

export function isWatchlisted(id) {
  return State.libraryIndex.watchlist.has(String(id));
}

export function isInReadingList(id) {
  return Boolean(State.libraryIndex.reading_list[String(id)]);
}

export function isWatched(id) {
  return State.libraryIndex.watched_movies.has(String(id));
}

export function isCompletedBook(id) {
  return State.libraryIndex.completed_books.has(String(id));
}
