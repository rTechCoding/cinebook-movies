/**
 * CineBook User Library, Profile, Settings, Auth & Static Pages
 */

import { Api, routeUrl } from './api.js';
import { State, applyTheme, applyReducedMotion, hydrateLibraryIndex, notifyStateChange } from './state.js';
import { esc, showToast, renderMovieCard, renderBookCard, bindCardInteractions, renderSkeletonGrid } from './components.js';
import { runSectionReveals } from './effects.js';
import { navigate } from './router.js';

const mainEl = () => document.getElementById('app-main');

function requireLoginGate(title = 'Sign in to access your Personal Library') {
  return `
    <div class="cb-container page-enter" style="padding:4rem 1.25rem;">
      <div class="glass-panel" style="max-width:540px;margin:0 auto;padding:2.2rem;text-align:center;">
        <span class="badge-pill badge-purple" style="margin-bottom:0.75rem;">Personal Dashboard</span>
        <h2 style="margin-bottom:0.65rem;">${esc(title)}</h2>
        <p style="color:var(--text-secondary);margin-bottom:1.5rem;">Save favorites, track watchlists &amp; reading progress, build custom collections, and get tailored recommendations.</p>
        <div style="display:flex;justify-content:center;gap:0.75rem;">
          <a href="${routeUrl('/login')}" class="btn btn-primary" data-link>Sign In</a>
          <a href="${routeUrl('/signup')}" class="btn btn-glass" data-link>Create Account</a>
        </div>
      </div>
    </div>
  `;
}

export async function renderLibraryPage({ query }) {
  const root = mainEl();
  if (!State.user) {
    root.innerHTML = requireLoginGate();
    return;
  }

  root.innerHTML = `<div class="cb-container" style="padding-top:2rem;">${renderSkeletonGrid(8)}</div>`;
  const activeTab = query.get('tab') || 'overview';

  try {
    const res = await Api.get('/library');
    const d = res.data;
    const stats = d.stats || {};

    const renderSavedMedia = (items, type) => {
      if (!items?.length) return `<p style="color:var(--text-muted);">No items saved here yet.</p>`;
      return `<div class="media-grid">${items.map((item) => {
        const media = type === 'movie'
          ? {
              id: item.external_id,
              title: item.title,
              poster_url: item.poster_url,
              release_year: item.release_year || '',
              rating: item.rating,
              genres: item.genres ? String(item.genres).split(',').map((s) => s.trim()) : [],
              overview: item.notes || item.personal_notes || '',
            }
          : {
              id: item.external_id,
              title: item.title,
              cover_url: item.cover_url || item.poster_url,
              authors: item.author ? [item.author] : (item.subtitle ? [item.subtitle] : []),
              published_year: item.published_year || item.release_year || '',
              rating: item.rating,
              categories: item.category ? [item.category] : [],
              description: item.notes || item.personal_notes || '',
            };
        return type === 'movie' ? renderMovieCard(media) : renderBookCard(media);
      }).join('')}</div>`;
    };

    root.innerHTML = `
      <div class="cb-container page-enter" style="padding-top:2rem;">
        <div class="section-header">
          <div>
            <span class="badge-pill badge-purple">My Library</span>
            <h1 class="section-title" style="margin-top:0.4rem;">Welcome, ${esc(State.user.full_name || State.user.username)}</h1>
            <p class="section-subtitle">Your unified command center for films, books, reading progress, and collections</p>
          </div>
          <a href="${routeUrl('/profile')}" class="btn btn-outline btn-sm" data-link>Edit Profile</a>
        </div>

        <div class="dashboard-stats">
          <div class="glass-card dash-stat-card"><span class="dash-stat-value">${stats.favorites_count || 0}</span><small style="color:var(--text-secondary);">Favorites</small></div>
          <div class="glass-card dash-stat-card"><span class="dash-stat-value">${stats.watchlist_count || 0}</span><small style="color:var(--text-secondary);">Watchlist</small></div>
          <div class="glass-card dash-stat-card"><span class="dash-stat-value">${stats.reading_list_count || 0}</span><small style="color:var(--text-secondary);">Reading List</small></div>
          <div class="glass-card dash-stat-card"><span class="dash-stat-value">${stats.watched_count || 0}</span><small style="color:var(--text-secondary);">Watched Movies</small></div>
          <div class="glass-card dash-stat-card"><span class="dash-stat-value">${stats.completed_books_count || 0}</span><small style="color:var(--text-secondary);">Completed Books</small></div>
          <div class="glass-card dash-stat-card"><span class="dash-stat-value">${stats.collections_count || 0}</span><small style="color:var(--text-secondary);">Collections</small></div>
        </div>

        <div class="category-strip" id="lib-tabs">
          ${[
            ['overview', 'All Sections'],
            ['currently_reading', 'Currently Reading'],
            ['favorites', 'My Favorites'],
            ['watchlist', 'My Watchlist'],
            ['reading_list', 'My Reading List'],
            ['collections', 'Custom Collections'],
            ['history', 'Recently Viewed & Searches'],
          ].map(([k, lbl]) => `<button type="button" class="chip ${activeTab === k ? 'active' : ''}" data-ltab="${k}">${esc(lbl)}</button>`).join('')}
        </div>

        <div id="lib-tab-body"></div>
      </div>
    `;

    const bodyEl = document.getElementById('lib-tab-body');

    const renderTabContent = (tab) => {
      let html = '';
      if (tab === 'overview' || tab === 'currently_reading') {
        html += `
          <section class="cb-section">
            <h2 class="section-title" style="margin-bottom:1rem;">Currently Reading &amp; Progress Tracker</h2>
            ${(d.reading_list || []).length ? `
              <div class="reading-cards-grid">
                ${d.reading_list.map((b) => `
                  <div class="glass-card" style="padding:1.1rem;display:flex;flex-direction:column;gap:0.75rem;">
                    <div style="display:flex;gap:0.85rem;">
                      <a href="${routeUrl('/book/' + encodeURIComponent(b.external_id))}" data-link style="width:68px;flex-shrink:0;">
                        ${b.cover_url ? `<img src="${esc(b.cover_url)}" alt="${esc(b.title)}" style="border-radius:8px;">` : `<div class="media-poster-fallback" style="height:98px;border-radius:8px;">Book</div>`}
                      </a>
                      <div style="flex:1;min-width:0;">
                        <a href="${routeUrl('/book/' + encodeURIComponent(b.external_id))}" data-link style="font-weight:700;display:block;">${esc(b.title)}</a>
                        <small style="color:var(--text-muted);">${esc(b.author || 'Unknown Author')}</small>
                        <div style="margin-top:0.5rem;">
                          <div style="display:flex;justify-content:space-between;font-size:0.78rem;margin-bottom:0.25rem;">
                            <span>${esc(b.status.replace(/_/g, ' '))}</span>
                            <strong>${esc(b.progress_percent)}%</strong>
                          </div>
                          <div class="progress-track"><div class="progress-fill" style="width:${Number(b.progress_percent)}%;"></div></div>
                        </div>
                      </div>
                    </div>
                    <form class="reading-progress-form" data-book-id="${esc(b.external_id)}" data-title="${esc(b.title)}">
                      <div class="form-field"><label>Status</label>
                        <select name="status" class="cb-select" style="padding:0.4rem;">
                          <option value="want_to_read" ${b.status === 'want_to_read' ? 'selected' : ''}>Want to Read</option>
                          <option value="currently_reading" ${b.status === 'currently_reading' ? 'selected' : ''}>Reading</option>
                          <option value="paused" ${b.status === 'paused' ? 'selected' : ''}>Paused</option>
                        </select>
                      </div>
                      <div class="form-field"><label>Page</label><input type="number" name="current_page" class="cb-input" style="padding:0.4rem;" min="0" value="${esc(b.current_page)}"></div>
                      <div class="form-field"><label>Total</label><input type="number" name="total_pages" class="cb-input" style="padding:0.4rem;" min="0" value="${esc(b.total_pages)}"></div>
                      <button type="submit" class="btn btn-primary btn-sm">Save</button>
                    </form>
                    <input type="text" class="cb-input reading-note-input" data-book-id="${esc(b.external_id)}" data-title="${esc(b.title)}" placeholder="Personal reading note..." value="${esc(b.notes || '')}" style="font-size:0.82rem;">
                  </div>
                `).join('')}
              </div>
            ` : `<div class="glass-panel" style="padding:1.5rem;">Add books from the <a href="${routeUrl('/books')}" data-link style="color:var(--accent-blue);text-decoration:underline;">Books Library</a> to track your pages and notes!</div>`}
          </section>
        `;
      }

      if (tab === 'overview' || tab === 'favorites') {
        const favMovies = (d.favorites || []).filter((f) => f.media_type === 'movie');
        const favBooks = (d.favorites || []).filter((f) => f.media_type === 'book');
        html += `
          <section class="cb-section">
            <h2 class="section-title" style="margin-bottom:1rem;">My Favorites</h2>
            ${favMovies.length ? `<h3 style="margin-bottom:0.8rem;font-size:1rem;color:var(--text-secondary);">Favorite Movies</h3>${renderSavedMedia(favMovies, 'movie')}` : ''}
            ${favBooks.length ? `<h3 style="margin:1.25rem 0 0.8rem;font-size:1rem;color:var(--text-secondary);">Favorite Books</h3>${renderSavedMedia(favBooks, 'book')}` : ''}
            ${!favMovies.length && !favBooks.length ? `<p style="color:var(--text-muted);">Tap the heart icon on any movie or book to add it to Favorites.</p>` : ''}
          </section>
        `;
      }

      if (tab === 'overview' || tab === 'watchlist') {
        html += `<section class="cb-section"><h2 class="section-title" style="margin-bottom:1rem;">My Watchlist</h2>${renderSavedMedia(d.watchlist, 'movie')}</section>`;
        html += `<section class="cb-section"><h2 class="section-title" style="margin-bottom:1rem;">Watched Movies</h2>${renderSavedMedia(d.watched_movies, 'movie')}</section>`;
      }

      if (tab === 'overview' || tab === 'reading_list') {
        html += `<section class="cb-section"><h2 class="section-title" style="margin-bottom:1rem;">Completed Books</h2>${renderSavedMedia(d.completed_books, 'book')}</section>`;
      }

      if (tab === 'overview' || tab === 'collections') {
        html += `
          <section class="cb-section">
            <div class="section-header">
              <h2 class="section-title">Custom Collections</h2>
              <form id="create-collection-form" class="collection-create-form">
                <input type="text" name="name" class="cb-input" placeholder="New collection name..." required>
                <button type="submit" class="btn btn-primary btn-sm">+ Create</button>
              </form>
            </div>
            <div class="collection-grid">
              ${(d.collections || []).map((c) => `
                <div class="glass-card" style="padding:1.15rem;">
                  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.65rem;">
                    <h4>${esc(c.name)}</h4>
                    <button type="button" class="btn btn-danger btn-sm" data-del-col="${c.id}">Delete</button>
                  </div>
                  <div style="display:flex;flex-direction:column;gap:0.45rem;">
                    ${(c.items || []).length
                      ? c.items.map((it) => `
                          <div style="display:flex;justify-content:space-between;align-items:center;font-size:0.86rem;padding:0.35rem 0.5rem;border-radius:8px;background:rgba(255,255,255,0.04);">
                            <a href="${routeUrl(it.media_type === 'movie' ? '/movie/' + it.external_id : '/book/' + it.external_id)}" data-link>${esc(it.title)}</a>
                            <button type="button" class="icon-btn" style="width:24px;height:24px;font-size:0.8rem;" data-del-col-item="${it.id}" data-col-id="${c.id}">&times;</button>
                          </div>
                        `).join('')
                      : `<small style="color:var(--text-muted);">Empty collection — add items from any Movie or Book details page.</small>`}
                  </div>
                </div>
              `).join('')}
            </div>
          </section>
        `;
      }

      if (tab === 'overview' || tab === 'history') {
        html += `
          <section class="cb-section">
            <h2 class="section-title" style="margin-bottom:1rem;">Recently Viewed</h2>
            <div style="display:flex;flex-wrap:wrap;gap:0.75rem;margin-bottom:2rem;">
              ${(d.recently_viewed || []).length
                ? d.recently_viewed.map((rv) => `
                    <a href="${routeUrl(rv.media_type === 'movie' ? '/movie/' + rv.external_id : '/book/' + rv.external_id)}" data-link class="glass-card" style="padding:0.6rem 0.9rem;display:flex;align-items:center;gap:0.65rem;">
                      ${rv.poster_url ? `<img src="${esc(rv.poster_url)}" alt="" style="width:36px;height:52px;object-fit:cover;border-radius:6px;">` : ''}
                      <div>
                        <strong style="font-size:0.88rem;display:block;">${esc(rv.title)}</strong>
                        <small style="color:var(--text-muted);text-transform:uppercase;">${esc(rv.media_type)}</small>
                      </div>
                    </a>
                  `).join('')
                : `<p style="color:var(--text-muted);">No recently viewed items yet.</p>`}
            </div>

            <div class="section-header">
              <h2 class="section-title">Search History</h2>
              ${(d.search_history || []).length ? `<button type="button" id="clear-search-history-btn" class="btn btn-outline btn-sm">Clear History</button>` : ''}
            </div>
            <div style="display:flex;flex-wrap:wrap;gap:0.5rem;">
              ${(d.search_history || []).length
                ? d.search_history.map((s) => `<a href="${routeUrl('/search?q=' + encodeURIComponent(s.query))}" data-link class="chip">${esc(s.query)}</a>`).join('')
                : `<p style="color:var(--text-muted);">Your recent searches will appear here.</p>`}
            </div>
          </section>
        `;
      }

      if (tab === 'overview' && d.recommendations) {
        html += `
          <section class="cb-section">
            <h2 class="section-title" style="margin-bottom:0.4rem;">Personal Recommendations</h2>
            <p class="section-subtitle" style="margin-bottom:1rem;">${esc(d.recommendations.reasons?.movies || d.recommendations.reasons?.books || '')}</p>
            <div class="media-grid">
              ${(d.recommendations.movies || []).slice(0, 5).map(renderMovieCard).join('')}
              ${(d.recommendations.books || []).slice(0, 5).map(renderBookCard).join('')}
            </div>
          </section>
        `;
      }

      bodyEl.innerHTML = html;
      bindCardInteractions(bodyEl, navigate);
      runSectionReveals(bodyEl);

      // Reading progress & notes bindings
      bodyEl.querySelectorAll('.reading-progress-form').forEach((f) => {
        f.addEventListener('submit', async (e) => {
          e.preventDefault();
          try {
            const noteEl = f.parentElement.querySelector('.reading-note-input');
            await Api.post('/library/reading-list', {
              external_id: f.dataset.bookId,
              title: f.dataset.title,
              status: f.status.value,
              current_page: Number(f.current_page.value || 0),
              total_pages: Number(f.total_pages.value || 0),
              notes: noteEl ? noteEl.value : '',
              force_update: true,
            });
            showToast('Reading progress updated!');
            renderLibraryPage({ query: new URLSearchParams({ tab }) });
          } catch (err) { showToast(err.message, true); }
        });
      });

      bodyEl.querySelector('#create-collection-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
          await Api.post('/library/collections', { name: e.target.name.value.trim() });
          showToast('Collection created!');
          renderLibraryPage({ query: new URLSearchParams({ tab: 'collections' }) });
        } catch (err) { showToast(err.message, true); }
      });

      bodyEl.querySelectorAll('[data-del-col]').forEach((btn) => {
        btn.addEventListener('click', async () => {
          await Api.del(`/library/collections/${btn.dataset.delCol}`);
          showToast('Collection deleted.');
          renderLibraryPage({ query: new URLSearchParams({ tab: 'collections' }) });
        });
      });

      bodyEl.querySelectorAll('[data-del-col-item]').forEach((btn) => {
        btn.addEventListener('click', async () => {
          await Api.del(`/library/collections/${btn.dataset.colId}/items/${btn.dataset.delColItem}`);
          renderLibraryPage({ query: new URLSearchParams({ tab: 'collections' }) });
        });
      });

      bodyEl.querySelector('#clear-search-history-btn')?.addEventListener('click', async () => {
        await Api.del('/search/history');
        showToast('Search history cleared.');
        renderLibraryPage({ query: new URLSearchParams({ tab: 'history' }) });
      });
    };

    renderTabContent(activeTab);

    document.querySelectorAll('[data-ltab]').forEach((btn) => {
      btn.addEventListener('click', () => {
        document.querySelectorAll('[data-ltab]').forEach((b) => b.classList.remove('active'));
        btn.classList.add('active');
        renderTabContent(btn.dataset.ltab);
      });
    });
  } catch (err) {
    root.innerHTML = `<div class="cb-container" style="padding-top:2rem;"><div class="glass-panel" style="padding:2rem;">${esc(err.message)}</div></div>`;
  }
}

export async function renderSingleListPage(mode) {
  const root = mainEl();
  if (!State.user) {
    root.innerHTML = requireLoginGate();
    return;
  }
  root.innerHTML = `<div class="cb-container" style="padding-top:2rem;">${renderSkeletonGrid(8)}</div>`;
  try {
    const res = await Api.get('/library');
    const d = res.data;
    let title = 'Favorites';
    let content = '';

    if (mode === 'favorites') {
      title = 'My Favorites';
      const movies = (d.favorites || []).filter((f) => f.media_type === 'movie').map((f) => ({
        id: f.external_id, title: f.title, poster_url: f.poster_url, release_year: f.release_year, rating: f.rating, genres: f.genres ? f.genres.split(',') : [],
      }));
      const books = (d.favorites || []).filter((f) => f.media_type === 'book').map((f) => ({
        id: f.external_id, title: f.title, cover_url: f.poster_url, authors: f.subtitle ? [f.subtitle] : [], published_year: f.release_year, rating: f.rating, categories: f.genres ? [f.genres] : [],
      }));
      content = movies.length || books.length
        ? `<div class="media-grid">${movies.map(renderMovieCard).join('')}${books.map(renderBookCard).join('')}</div>`
        : `<div class="glass-panel" style="padding:2rem;">You haven't favorited any movies or books yet.</div>`;
    } else if (mode === 'watchlist') {
      title = 'My Watchlist';
      const movies = (d.watchlist || []).map((w) => ({
        id: w.external_id, title: w.title, poster_url: w.poster_url, release_year: w.release_year, rating: w.rating, genres: w.genres ? w.genres.split(',') : [],
      }));
      content = movies.length
        ? `<div class="media-grid">${movies.map(renderMovieCard).join('')}</div>`
        : `<div class="glass-panel" style="padding:2rem;">Your watchlist is empty. <a href="${routeUrl('/movies')}" data-link style="color:var(--accent-blue);">Discover movies</a></div>`;
    } else {
      title = 'My Reading List';
      const books = (d.reading_list || []).map((b) => ({
        id: b.external_id, title: b.title, cover_url: b.cover_url, authors: b.author ? [b.author] : [], published_year: b.published_year, rating: b.rating, categories: b.category ? [b.category] : [],
      }));
      content = books.length
        ? `<div class="media-grid">${books.map(renderBookCard).join('')}</div>`
        : `<div class="glass-panel" style="padding:2rem;">Your reading list is empty. <a href="${routeUrl('/books')}" data-link style="color:var(--accent-blue);">Explore books</a></div>`;
    }

    root.innerHTML = `
      <div class="cb-container page-enter" style="padding-top:2rem;">
        <div class="section-header">
          <div><span class="badge-pill">Personal Library</span><h1 class="section-title" style="margin-top:0.4rem;">${esc(title)}</h1></div>
          <a href="${routeUrl('/library')}" class="btn btn-outline btn-sm" data-link>Full Dashboard</a>
        </div>
        ${content}
      </div>
    `;
    bindCardInteractions(root, navigate);
    runSectionReveals(root);
  } catch (err) {
    root.innerHTML = `<div class="cb-container" style="padding-top:2rem;"><div class="glass-panel" style="padding:2rem;">${esc(err.message)}</div></div>`;
  }
}

export async function renderProfilePage() {
  const root = mainEl();
  if (!State.user) { root.innerHTML = requireLoginGate('Sign in to view your Profile'); return; }
  const u = State.user;
  root.innerHTML = `
    <div class="cb-container page-enter" style="padding-top:2rem;max-width:780px;">
      <div class="glass-panel" style="padding:2rem;">
        <div style="display:flex;align-items:center;gap:1.1rem;margin-bottom:1.75rem;">
          <div class="avatar-circle" style="width:68px;height:68px;font-size:1.5rem;">
            ${u.avatar_url ? `<img src="${esc(u.avatar_url)}" alt="">` : esc((u.full_name || u.username).slice(0, 1).toUpperCase())}
          </div>
          <div>
            <h2>${esc(u.full_name || u.username)}</h2>
            <p style="margin:0.2rem 0 0;color:var(--text-secondary);">@${esc(u.username)} &middot; ${esc(u.email)} &middot; <span class="badge-pill">${esc(u.role)}</span></p>
          </div>
        </div>

        <form id="profile-update-form" style="display:flex;flex-direction:column;gap:1rem;">
          <div class="form-field"><label>Full Name</label><input type="text" name="full_name" class="cb-input" value="${esc(u.full_name || '')}"></div>
          <div class="form-field"><label>Bio</label><textarea name="bio" rows="3" class="cb-textarea">${esc(u.bio || '')}</textarea></div>
          <div class="form-row-2">
            <div class="form-field"><label>Location</label><input type="text" name="location" class="cb-input" value="${esc(u.location || '')}"></div>
            <div class="form-field"><label>Avatar URL</label><input type="url" name="avatar_url" class="cb-input" placeholder="https://..." value="${esc(u.avatar_url || '')}"></div>
          </div>
          <div class="form-field"><label>Favorite Quote</label><input type="text" name="favorite_quote" class="cb-input" value="${esc(u.favorite_quote || '')}"></div>
          <div class="form-field"><label>Website</label><input type="url" name="website_url" class="cb-input" placeholder="https://..." value="${esc(u.website_url || '')}"></div>
          <div style="display:flex;gap:0.75rem;">
            <button type="submit" class="btn btn-primary">Save Profile</button>
            <a href="${routeUrl('/settings')}" class="btn btn-outline" data-link>Account Settings</a>
          </div>
        </form>
      </div>
    </div>
  `;

  document.getElementById('profile-update-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const f = e.target;
    try {
      const res = await Api.put('/profile', {
        full_name: f.full_name.value,
        bio: f.bio.value,
        location: f.location.value,
        avatar_url: f.avatar_url.value,
        favorite_quote: f.favorite_quote.value,
        website_url: f.website_url.value,
      });
      State.user = res.data;
      notifyStateChange();
      showToast('Profile updated!');
    } catch (err) { showToast(err.message, true); }
  });
}

export async function renderSettingsPage() {
  const root = mainEl();
  if (!State.user) { root.innerHTML = requireLoginGate('Sign in to manage Account Settings'); return; }
  const u = State.user;

  root.innerHTML = `
    <div class="cb-container page-enter" style="padding-top:2rem;max-width:820px;display:flex;flex-direction:column;gap:1.5rem;">
      <div class="glass-panel" style="padding:2rem;">
        <h2 style="margin-bottom:0.35rem;">Discovery &amp; Accessibility Preferences</h2>
        <p style="color:var(--text-secondary);margin-bottom:1.3rem;">These preferences power your personalized recommendation engine and visual experience.</p>
        <form id="pref-form" style="display:flex;flex-direction:column;gap:1rem;">
          <div class="form-row-2">
            <div class="form-field">
              <label>Theme</label>
              <select name="theme" class="cb-select">
                <option value="dark" ${u.theme === 'dark' ? 'selected' : ''}>Dark Cinematic</option>
                <option value="light" ${u.theme === 'light' ? 'selected' : ''}>Light Editorial</option>
              </select>
            </div>
            <div class="form-field">
              <label>Preferred Language</label>
              <select name="preferred_language" class="cb-select">
                <option value="en" ${u.preferred_language === 'en' ? 'selected' : ''}>English</option>
                <option value="hi" ${u.preferred_language === 'hi' ? 'selected' : ''}>Hindi</option>
                <option value="es" ${u.preferred_language === 'es' ? 'selected' : ''}>Spanish</option>
                <option value="fr" ${u.preferred_language === 'fr' ? 'selected' : ''}>French</option>
              </select>
            </div>
          </div>
          <div class="form-field"><label>Favorite Movie Genres (comma-separated)</label><input type="text" name="favorite_movie_genres" class="cb-input" placeholder="Sci-Fi, Thriller, Drama" value="${esc((u.favorite_movie_genres || []).join(', '))}"></div>
          <div class="form-field"><label>Favorite Book Categories (comma-separated)</label><input type="text" name="favorite_book_categories" class="cb-input" placeholder="Science, Fantasy, History" value="${esc((u.favorite_book_categories || []).join(', '))}"></div>
          <div class="form-field"><label>Favorite Authors (comma-separated)</label><input type="text" name="favorite_authors" class="cb-input" placeholder="Frank Herbert, Andy Weir" value="${esc((u.favorite_authors || []).join(', '))}"></div>
          <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer;">
            <input type="checkbox" name="reduced_motion" ${u.reduced_motion ? 'checked' : ''}>
            Reduce 3D &amp; parallax motion animations
          </label>
          <button type="submit" class="btn btn-primary" style="align-self:flex-start;">Save Preferences</button>
        </form>
      </div>

      <div class="glass-panel" style="padding:2rem;">
        <h2 style="margin-bottom:1rem;">Security &amp; Password</h2>
        <p style="color:var(--text-secondary);margin-bottom:1rem;">Email Verification: ${u.email_verified ? '<span class="badge-pill badge-emerald">Verified</span>' : '<span class="badge-pill badge-gold">Unverified</span>'}</p>
        <form id="pw-form" style="display:flex;flex-direction:column;gap:0.9rem;max-width:420px;">
          <div class="form-field"><label>Current Password</label><input type="password" name="current_password" class="cb-input" required></div>
          <div class="form-field"><label>New Password (8+ chars, letters + numbers)</label><input type="password" name="new_password" class="cb-input" required></div>
          <button type="submit" class="btn btn-outline" style="align-self:flex-start;">Change Password</button>
        </form>
      </div>
    </div>
  `;

  document.getElementById('pref-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const f = e.target;
    const splitCsv = (v) => v.split(',').map((s) => s.trim()).filter(Boolean);
    try {
      const res = await Api.put('/preferences', {
        theme: f.theme.value,
        preferred_language: f.preferred_language.value,
        favorite_movie_genres: splitCsv(f.favorite_movie_genres.value),
        favorite_book_categories: splitCsv(f.favorite_book_categories.value),
        favorite_authors: splitCsv(f.favorite_authors.value),
        reduced_motion: f.reduced_motion.checked,
      });
      State.user = res.data;
      applyTheme(f.theme.value, true);
      applyReducedMotion(f.reduced_motion.checked);
      notifyStateChange();
      showToast('Preferences saved!');
    } catch (err) { showToast(err.message, true); }
  });

  document.getElementById('pw-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const f = e.target;
    try {
      await Api.put('/password', { current_password: f.current_password.value, new_password: f.new_password.value });
      f.reset();
      showToast('Password updated successfully!');
    } catch (err) { showToast(err.message, true); }
  });
}

export async function renderAuthPage(mode, { query }) {
  const root = mainEl();

  if (mode === 'verify-email') {
    const token = query.get('token') || '';
    root.innerHTML = `<div class="cb-container page-enter"><div class="glass-panel auth-shell"><h2>Verifying Email...</h2></div></div>`;
    try {
      await Api.post('/auth/verify-email', { token });
      if (State.user) State.user.email_verified = true;
      notifyStateChange();
      root.innerHTML = `<div class="cb-container page-enter"><div class="glass-panel auth-shell" style="text-align:center;"><h2>Email Verified</h2><p style="color:var(--text-secondary);">Your account is now verified.</p><a href="${routeUrl('/library')}" class="btn btn-primary" data-link>Go to My Library</a></div></div>`;
    } catch (err) {
      root.innerHTML = `<div class="cb-container page-enter"><div class="glass-panel auth-shell"><h2>Verification Failed</h2><p>${esc(err.message)}</p></div></div>`;
    }
    return;
  }

  if (mode === 'login') {
    root.innerHTML = `
      <div class="cb-container page-enter">
        <div class="glass-panel auth-shell">
          <span class="badge-pill" style="margin-bottom:0.65rem;">Welcome Back</span>
          <h1 style="margin-bottom:0.35rem;">Sign In to CineBook</h1>
          <p style="color:var(--text-secondary);font-size:0.9rem;margin-bottom:1.4rem;">Access your watchlist, reading tracker, and recommendations.</p>
          <form id="login-form" style="display:flex;flex-direction:column;gap:0.95rem;">
            <div class="form-field"><label>Email or Username</label><input type="text" name="identifier" class="cb-input" required autocomplete="username"></div>
            <div class="form-field"><label>Password</label><input type="password" name="password" class="cb-input" required autocomplete="current-password"></div>
            <button type="submit" class="btn btn-primary">Sign In</button>
          </form>
          <div style="display:flex;justify-content:space-between;margin-top:1.1rem;font-size:0.86rem;">
            <a href="${routeUrl('/forgot-password')}" data-link style="color:var(--accent-blue);">Forgot password?</a>
            <a href="${routeUrl('/signup')}" data-link style="color:var(--accent-blue);">Create account</a>
          </div>
        </div>
      </div>
    `;
    document.getElementById('login-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const f = e.target;
      try {
        const res = await Api.post('/auth/login', { identifier: f.identifier.value, password: f.password.value });
        State.user = res.data.user;
        const boot = await Api.get('/bootstrap');
        hydrateLibraryIndex(boot.data.library_index);
        State.notifications = boot.data.notifications || [];
        notifyStateChange();
        showToast('Signed in successfully!');
        navigate('/library');
      } catch (err) { showToast(err.message, true); }
    });
    return;
  }

  if (mode === 'signup') {
    root.innerHTML = `
      <div class="cb-container page-enter">
        <div class="glass-panel auth-shell">
          <span class="badge-pill badge-purple" style="margin-bottom:0.65rem;">Join CineBook</span>
          <h1 style="margin-bottom:0.35rem;">Create Free Account</h1>
          <p style="color:var(--text-secondary);font-size:0.9rem;margin-bottom:1.4rem;">Sync your movies, books, ratings, and custom collections across devices.</p>
          <form id="signup-form" style="display:flex;flex-direction:column;gap:0.9rem;">
            <div class="form-field"><label>Full Name</label><input type="text" name="full_name" class="cb-input" required></div>
            <div class="form-field"><label>Username</label><input type="text" name="username" class="cb-input" required pattern="[a-zA-Z0-9_]{3,32}"></div>
            <div class="form-field"><label>Email</label><input type="email" name="email" class="cb-input" required></div>
            <div class="form-field"><label>Password (min 8 chars, letters &amp; numbers)</label><input type="password" name="password" class="cb-input" required></div>
            <button type="submit" class="btn btn-primary">Create Account</button>
          </form>
          <p style="margin-top:1.1rem;font-size:0.86rem;color:var(--text-secondary);">Already have an account? <a href="${routeUrl('/login')}" data-link style="color:var(--accent-blue);">Sign in</a></p>
        </div>
      </div>
    `;
    document.getElementById('signup-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const f = e.target;
      try {
        const res = await Api.post('/auth/register', {
          full_name: f.full_name.value,
          username: f.username.value,
          email: f.email.value,
          password: f.password.value,
        });
        State.user = res.data.user;
        hydrateLibraryIndex(null);
        notifyStateChange();
        showToast('Account created! Welcome to CineBook.');
        if (res.data.verification_url) {
          showToast('Local verification link ready — check your notifications.');
        }
        navigate('/library');
      } catch (err) { showToast(err.message, true); }
    });
    return;
  }

  if (mode === 'forgot-password') {
    root.innerHTML = `
      <div class="cb-container page-enter">
        <div class="glass-panel auth-shell">
          <h1 style="margin-bottom:0.4rem;">Forgot Password</h1>
          <p style="color:var(--text-secondary);font-size:0.9rem;margin-bottom:1.25rem;">Enter your account email to generate a password recovery token.</p>
          <form id="forgot-form" style="display:flex;flex-direction:column;gap:0.9rem;">
            <div class="form-field"><label>Email Address</label><input type="email" name="email" class="cb-input" required></div>
            <button type="submit" class="btn btn-primary">Request Recovery Link</button>
          </form>
          <div id="forgot-result" style="margin-top:1rem;"></div>
        </div>
      </div>
    `;
    document.getElementById('forgot-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      try {
        const res = await Api.post('/auth/forgot-password', { email: e.target.email.value });
        const box = document.getElementById('forgot-result');
        box.innerHTML = `<p style="color:var(--accent-emerald);">${esc(res.message)}</p>` +
          (res.data.reset_url ? `<a href="${routeUrl(res.data.reset_url)}" data-link class="btn btn-outline btn-sm">Open Local Reset Page</a>` : '');
      } catch (err) { showToast(err.message, true); }
    });
    return;
  }

  if (mode === 'reset-password') {
    const token = query.get('token') || '';
    root.innerHTML = `
      <div class="cb-container page-enter">
        <div class="glass-panel auth-shell">
          <h1 style="margin-bottom:0.4rem;">Reset Password</h1>
          <form id="reset-form" style="display:flex;flex-direction:column;gap:0.9rem;margin-top:1rem;">
            <div class="form-field"><label>Reset Token</label><input type="text" name="token" class="cb-input" value="${esc(token)}" required></div>
            <div class="form-field"><label>New Password</label><input type="password" name="password" class="cb-input" required></div>
            <button type="submit" class="btn btn-primary">Update Password</button>
          </form>
        </div>
      </div>
    `;
    document.getElementById('reset-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      try {
        await Api.post('/auth/reset-password', { token: e.target.token.value, password: e.target.password.value });
        showToast('Password reset! You may now sign in.');
        navigate('/login');
      } catch (err) { showToast(err.message, true); }
    });
  }
}

export function renderStaticPage(type) {
  const root = mainEl();
  if (type === 'about') {
    root.innerHTML = `
      <div class="cb-container page-enter" style="padding-top:2.5rem;max-width:900px;">
        <div class="glass-panel" style="padding:2.2rem;">
          <span class="badge-pill">About CineBook</span>
          <h1 style="margin:0.65rem 0 1rem;">Cinema Meets Literature in 5D</h1>
          <p style="color:var(--text-secondary);">CineBook unifies real-time movie discovery (via TMDB API), global book discovery (via Google Books &amp; Open Library APIs), and intelligent universal search into one responsive, glassmorphic platform.</p>
          <p style="color:var(--text-secondary);">Every rating, cast credit, trailer, book preview, and ISBN comes directly from live, authorized APIs — never fabricated placeholders.</p>
        </div>
      </div>
    `;
  } else if (type === 'contact') {
    root.innerHTML = `
      <div class="cb-container page-enter" style="padding-top:2.5rem;max-width:680px;">
        <div class="glass-panel" style="padding:2.2rem;">
          <span class="badge-pill">Support</span>
          <h1 style="margin:0.65rem 0 0.5rem;">Contact Us</h1>
          <p style="color:var(--text-secondary);margin-bottom:1.4rem;">Have feedback, partnership ideas, or an issue to report? Send us a message directly.</p>
          <form id="contact-form" style="display:flex;flex-direction:column;gap:0.9rem;">
            <div class="form-field"><label>Your Name</label><input type="text" name="name" class="cb-input" required value="${esc(State.user?.full_name || '')}"></div>
            <div class="form-field"><label>Email</label><input type="email" name="email" class="cb-input" required value="${esc(State.user?.email || '')}"></div>
            <div class="form-field"><label>Subject</label><input type="text" name="subject" class="cb-input" required></div>
            <div class="form-field"><label>Message</label><textarea name="message" rows="4" class="cb-textarea" required></textarea></div>
            <button type="submit" class="btn btn-primary" style="align-self:flex-start;">Send Message</button>
          </form>
        </div>
      </div>
    `;
    document.getElementById('contact-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const f = e.target;
      try {
        const res = await Api.post('/contact', { name: f.name.value, email: f.email.value, subject: f.subject.value, message: f.message.value });
        f.reset();
        showToast(res.message);
      } catch (err) { showToast(err.message, true); }
    });
  } else if (type === 'privacy') {
    root.innerHTML = `
      <div class="cb-container page-enter" style="padding-top:2.5rem;max-width:900px;">
        <div class="glass-panel" style="padding:2.2rem;">
          <h1>Privacy Policy</h1>
          <p style="color:var(--text-secondary);margin-top:0.8rem;">CineBook stores only the account details, personal library lists, search history, and community reviews you explicitly create. Passwords are hashed using bcrypt, API credentials remain encrypted on the server, and we never sell user data.</p>
        </div>
      </div>
    `;
  } else if (type === 'terms') {
    root.innerHTML = `
      <div class="cb-container page-enter" style="padding-top:2.5rem;max-width:900px;">
        <div class="glass-panel" style="padding:2.2rem;">
          <h1>Terms &amp; Conditions</h1>
          <p style="color:var(--text-secondary);margin-top:0.8rem;">Movie metadata and images are provided via TMDB. Book metadata, ISBNs, and authorized legal previews are provided via Google Books and Open Library. CineBook does not host or distribute unauthorized copyrighted downloads.</p>
        </div>
      </div>
    `;
  } else {
    root.innerHTML = `
      <div class="cb-container page-enter" style="padding:5rem 1.25rem;text-align:center;">
        <div class="glass-panel" style="max-width:520px;margin:0 auto;padding:2.5rem;">
          <span class="badge-pill badge-purple">404</span>
          <h1 style="font-size:3.2rem;margin:0.5rem 0;">Page Not Found</h1>
          <p style="color:var(--text-secondary);margin-bottom:1.5rem;">The cinematic frame or chapter you requested could not be found.</p>
          <a href="${routeUrl('/')}" class="btn btn-primary" data-link>Return Home</a>
        </div>
      </div>
    `;
  }
}
