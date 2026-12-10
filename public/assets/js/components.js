/**
 * CineBook Reusable UI Components & Interactive Actions
 */

import { Api, routeUrl } from './api.js';
import { State, isFavorite, isWatchlisted, isInReadingList, notifyStateChange } from './state.js';
 
export function esc(str) {
  if (str === null || str === undefined) return '';
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

export function showToast(message, isError = false) {
  const container = document.getElementById('toast-container');
  if (!container) return;
  const el = document.createElement('div');
  el.className = `cb-toast ${isError ? 'is-error' : ''}`;
  el.innerHTML = `<span>${esc(message)}</span><button type="button" class="icon-btn" style="width:26px;height:26px;font-size:0.9rem" aria-label="Dismiss">&times;</button>`;
  el.querySelector('button').onclick = () => el.remove();
  container.appendChild(el);
  setTimeout(() => el.remove(), 4200);
}

export function openModal(html) {
  const modal = document.getElementById('cb-modal');
  const content = document.getElementById('cb-modal-content');
  if (!modal || !content) return;
  content.innerHTML = html;
  modal.classList.remove('hidden');
  document.body.style.overflow = 'hidden';
}

export function closeModal() {
  const modal = document.getElementById('cb-modal');
  const content = document.getElementById('cb-modal-content');
  if (!modal || !content) return;
  modal.classList.add('hidden');
  content.innerHTML = '';
  document.body.style.overflow = '';
}

export function renderSkeletonGrid(count = 8) {
  return `<div class="media-grid">${Array.from({ length: count }).map(() => `
    <div class="glass-card" style="padding:0.75rem;">
      <div class="skeleton" style="aspect-ratio:2/3;width:100%;margin-bottom:0.8rem;"></div>
      <div class="skeleton" style="height:16px;width:85%;margin-bottom:0.5rem;"></div>
      <div class="skeleton" style="height:12px;width:55%;"></div>
    </div>
  `).join('')}</div>`;
}

export function renderTmdbNotice() {
  const isAdmin = State.user && ['admin', 'moderator'].includes(State.user.role);
  return `
    <div class="glass-panel tmdb-notice-card">
      <div>
        <span class="badge-pill" style="margin-bottom:0.45rem;">TMDB API Key Needed</span>
        <h3 style="font-size:1.05rem;">Connect TMDB for Live Movies, Cast &amp; Official Trailers</h3>
        <p style="margin:0.3rem 0 0;color:var(--text-secondary);font-size:0.88rem;">
          CineBook never uses fabricated movie data. Add a free TMDB v3 API key in <code>.env</code> (<code>TMDB_API_KEY</code>) or configure it in the Admin Panel.
        </p>
      </div>
      ${isAdmin
        ? `<a href="${routeUrl('/admin?tab=api')}" class="btn btn-primary btn-sm" data-link>Configure TMDB Key</a>`
        : `<a href="${routeUrl('/login')}" class="btn btn-outline btn-sm" data-link>Admin Sign In</a>`}
    </div>
  `;
}

function posterImgTag(url, title, extraClass = '', extraStyle = '') {
  if (!url) {
    return `<div class="media-poster-fallback ${extraClass}" style="${extraStyle}">${esc(title)}</div>`;
  }
  return `
    <div class="poster-stage" style="position:relative;width:100%;height:100%;display:flex;align-items:center;justify-content:center;">
      <div class="media-poster-fallback ${extraClass}" style="position:absolute;inset:0;${extraStyle}" aria-hidden="true">${esc(title)}</div>
      <img src="${esc(url)}" alt="${esc(title)}" class="${extraClass}" decoding="async" style="position:relative;z-index:2;${extraStyle}" onload="if(this.naturalWidth<=2){this.remove()}" onerror="this.remove()">
    </div>
  `;
}

export function renderMovieCard(movie) {
  const id = String(movie.id);
  const favActive = isFavorite('movie', id);
  const wlActive = isWatchlisted(id);
  const genresText = Array.isArray(movie.genres) ? movie.genres.slice(0, 2).join(' · ') : (movie.genres || 'Movie');
  const payload = esc(JSON.stringify({
    media_type: 'movie',
    external_id: id,
    title: movie.title,
    subtitle: movie.release_year || '',
    poster_url: movie.poster_url || '',
    release_year: movie.release_year || '',
    rating: movie.rating ?? null,
    genres: Array.isArray(movie.genres) ? movie.genres.join(', ') : (movie.genres || ''),
  }));

  return `
    <article class="media-card flip-scene tilt-3d animated-border" data-media-type="movie" data-id="${esc(id)}">
      <div class="card-glare"></div>
      <div class="flip-inner">
        <div class="media-card-front flip-face">
          <div class="media-poster-wrap">
            ${movie.rating !== null && movie.rating !== undefined ? `<span class="media-rating-badge">&#9733; ${esc(movie.rating)}</span>` : ''}
            <span class="media-type-badge">Movie</span>
            <a href="${routeUrl('/movie/' + encodeURIComponent(id))}" data-link style="display:block;height:100%;">
              ${posterImgTag(movie.poster_url, movie.title)}
            </a>
            <div class="card-quick-overlay">
              <div style="display:flex;gap:0.35rem;">
                <button type="button" class="icon-btn ${favActive ? 'is-active' : ''}" style="width:32px;height:32px;font-size:0.88rem;" title="Favorite" data-fav-toggle data-payload="${payload}" aria-label="Toggle Favorite">&#9829;</button>
                <button type="button" class="icon-btn ${wlActive ? 'is-active' : ''}" style="width:32px;height:32px;font-size:0.88rem;" title="Watchlist" data-wl-toggle data-payload="${payload}" aria-label="Toggle Watchlist">${wlActive ? '&#10003;' : '+'}</button>
              </div>
              <button type="button" class="icon-btn" style="width:32px;height:32px;font-size:0.82rem;" title="3D Quick Flip" data-flip-card aria-label="Flip card">&#8635;</button>
            </div>
          </div>
          <div class="media-card-body">
            <a href="${routeUrl('/movie/' + encodeURIComponent(id))}" data-link class="media-card-title">${esc(movie.title)}</a>
            <div class="media-card-meta">
              <span>${esc(movie.release_year || '—')}</span>
              <span>${esc(genresText)}</span>
            </div>
            ${movie.overview ? `<p class="media-card-desc">${esc(movie.overview)}</p>` : ''}
          </div>
        </div>

        <div class="flip-face flip-face-back">
          <div>
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.6rem;">
              <span class="badge-pill">${esc(movie.release_year || 'Movie')}</span>
              <button type="button" class="icon-btn" style="width:30px;height:30px;" data-flip-card aria-label="Flip back">&times;</button>
            </div>
            <h4 style="font-size:1rem;margin-bottom:0.45rem;">${esc(movie.title)}</h4>
            <p style="font-size:0.82rem;color:#cbd5e1;display:-webkit-box;-webkit-line-clamp:6;-webkit-box-orient:vertical;overflow:hidden;">
              ${esc(movie.overview || 'Open full movie details to explore cast, director, trailers, and community reviews.')}
            </p>
          </div>
          <div style="display:flex;flex-direction:column;gap:0.45rem;">
            <a href="${routeUrl('/movie/' + encodeURIComponent(id))}" data-link class="btn btn-primary btn-sm">Explore Details</a>
            <button type="button" class="btn btn-glass btn-sm" data-watch-movie-trailer="${esc(id)}" data-title="${esc(movie.title)}">&#9654; Watch Trailer</button>
          </div>
        </div>
      </div>
    </article>
  `;
}

export function renderBookCard(book) {
  const id = String(book.id);
  const favActive = isFavorite('book', id);
  const rlActive = isInReadingList(id);
  const authorText = Array.isArray(book.authors) && book.authors.length ? book.authors.slice(0, 2).join(', ') : 'Unknown Author';
  const catText = Array.isArray(book.categories) && book.categories.length ? book.categories[0] : (book.source || 'Book');
  const payload = esc(JSON.stringify({
    media_type: 'book',
    external_id: id,
    title: book.title,
    subtitle: authorText,
    author: authorText,
    poster_url: book.cover_url || '',
    cover_url: book.cover_url || '',
    published_year: book.published_year || '',
    release_year: book.published_year || '',
    rating: book.rating ?? null,
    category: catText,
    genres: catText,
    total_pages: book.page_count || 0,
  }));

  return `
    <article class="media-card book-card flip-scene tilt-3d animated-border" data-media-type="book" data-id="${esc(id)}">
      <div class="card-glare"></div>
      <div class="flip-inner">
        <div class="media-card-front flip-face">
          <div class="media-poster-wrap" style="padding:0.7rem;display:grid;place-items:center;">
            ${book.rating !== null && book.rating !== undefined ? `<span class="media-rating-badge">&#9733; ${esc(book.rating)}</span>` : ''}
            <span class="media-type-badge" style="background:rgba(124,58,237,0.78);">Book</span>
            <a href="${routeUrl('/book/' + encodeURIComponent(id))}" data-link style="display:flex;align-items:center;justify-content:center;height:100%;width:100%;">
              ${posterImgTag(book.cover_url, book.title, 'book-float-depth', 'border-radius:8px;')}
            </a>
            <div class="card-quick-overlay">
              <div style="display:flex;gap:0.35rem;">
                <button type="button" class="icon-btn ${favActive ? 'is-active' : ''}" style="width:32px;height:32px;font-size:0.88rem;" title="Favorite" data-fav-toggle data-payload="${payload}" aria-label="Toggle Favorite">&#9829;</button>
                <button type="button" class="icon-btn ${rlActive ? 'is-active' : ''}" style="width:32px;height:32px;font-size:0.88rem;" title="Reading List" data-rl-toggle data-payload="${payload}" aria-label="Toggle Reading List">${rlActive ? '&#10003;' : '+'}</button>
              </div>
              <button type="button" class="icon-btn" style="width:32px;height:32px;font-size:0.82rem;" title="3D Quick Flip" data-flip-card aria-label="Flip card">&#8635;</button>
            </div>
          </div>
          <div class="media-card-body">
            <a href="${routeUrl('/book/' + encodeURIComponent(id))}" data-link class="media-card-title">${esc(book.title)}</a>
            <div class="media-card-meta">
              <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${esc(authorText)}</span>
              <span>${esc(book.published_year || '—')}</span>
            </div>
            <div style="font-size:0.74rem;color:var(--accent-blue);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${esc(catText)}</div>
            ${book.description ? `<p class="media-card-desc">${esc(book.description)}</p>` : ''}
          </div>
        </div>

        <div class="flip-face flip-face-back">
          <div>
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.6rem;">
              <span class="badge-pill badge-purple">${esc(catText)}</span>
              <button type="button" class="icon-btn" style="width:30px;height:30px;" data-flip-card aria-label="Flip back">&times;</button>
            </div>
            <h4 style="font-size:1rem;margin-bottom:0.25rem;">${esc(book.title)}</h4>
            <p style="font-size:0.78rem;color:#a5b4fc;margin:0 0 0.5rem;">By ${esc(authorText)}</p>
            <p style="font-size:0.82rem;color:#cbd5e1;display:-webkit-box;-webkit-line-clamp:5;-webkit-box-orient:vertical;overflow:hidden;">
              ${esc(book.description || 'Open book details to view ISBN, publisher details, legal preview options, and community reviews.')}
            </p>
          </div>
          <div style="display:flex;flex-direction:column;gap:0.45rem;">
            <a href="${routeUrl('/book/' + encodeURIComponent(id))}" data-link class="btn btn-primary btn-sm">Explore Details</a>
            ${book.read_preview_url
              ? `<a href="${esc(book.read_preview_url)}" target="_blank" rel="noopener noreferrer" class="btn btn-glass btn-sm">Read Official Preview</a>`
              : ''}
          </div>
        </div>
      </div>
    </article>
  `;
}

export function renderHeroSection(slides = []) {
  if (!slides.length) {
    return `
      <section class="hero-section">
        <div class="cb-container" style="padding:4rem 1.25rem;">
          <span class="badge-pill">CineBook 5D Platform</span>
          <h1 class="hero-title" style="margin-top:0.8rem;">Discover Cinema &amp; Literature in 5D</h1>
          <p class="hero-desc">Explore movies, books, authors, actors, and personalized recommendations powered by live APIs.</p>
          <div class="hero-actions">
            <a href="${routeUrl('/books')}" class="btn btn-primary" data-link>Browse Books</a>
            <a href="${routeUrl('/movies')}" class="btn btn-glass" data-link>Browse Movies</a>
          </div>
        </div>
      </section>
    `;
  }

  return `
    <section class="hero-section">
      <div class="swiper hero-swiper" id="hero-swiper">
        <div class="swiper-wrapper">
          ${slides.map((s) => {
            const isMovie = s.media_type === 'movie';
            const detailUrl = routeUrl(isMovie ? `/movie/${encodeURIComponent(s.id)}` : `/book/${encodeURIComponent(s.id)}`);
            const bgImg = s.backdrop_url || s.poster_url || '';
            const payload = esc(JSON.stringify({
              media_type: s.media_type,
              external_id: s.id,
              title: s.title,
              subtitle: s.subtitle || '',
              author: s.subtitle || '',
              poster_url: s.poster_url || '',
              cover_url: s.poster_url || '',
              release_year: s.year || '',
              published_year: s.year || '',
              rating: s.rating ?? null,
              genres: Array.isArray(s.genres) ? s.genres.join(', ') : '',
              category: Array.isArray(s.genres) ? (s.genres[0] || '') : '',
            }));
            const inList = isMovie ? isWatchlisted(s.id) : isInReadingList(s.id);

            return `
              <div class="swiper-slide hero-slide">
                <div class="hero-bg" style="${bgImg ? `background-image:url('${esc(bgImg)}')` : 'background:linear-gradient(135deg,#09122b,#2e1065)'}"></div>
                <div class="hero-scrim"></div>
                <div class="hero-scrim-bottom"></div>
                <div class="cb-container hero-content-grid">
                  <div>
                    <div class="hero-meta-row">
                      <span class="badge-pill ${isMovie ? '' : 'badge-purple'}">${esc(s.badge || (isMovie ? 'Featured Movie' : 'Featured Book'))}</span>
                      ${s.rating ? `<span class="badge-pill badge-gold">&#9733; ${esc(s.rating)}</span>` : ''}
                      ${s.year ? `<span>${esc(s.year)}</span>` : ''}
                      ${Array.isArray(s.genres) && s.genres.length ? `<span>${esc(s.genres.slice(0, 3).join(' · '))}</span>` : ''}
                    </div>
                    <h1 class="hero-title">${esc(s.title)}</h1>
                    <p class="hero-desc">${esc(s.description || s.subtitle || '')}</p>
                    <div class="hero-actions">
                      ${isMovie
                        ? `<button type="button" class="btn btn-primary" data-watch-movie-trailer="${esc(s.id)}" data-title="${esc(s.title)}">&#9654; Watch Trailer</button>`
                        : `<a href="${detailUrl}" class="btn btn-primary" data-link>Read &amp; Explore Book</a>`}
                      <a href="${detailUrl}" class="btn btn-glass" data-link>Explore Details</a>
                      <button type="button" class="btn btn-glass" ${isMovie ? 'data-wl-toggle' : 'data-rl-toggle'} data-payload="${payload}">
                        ${inList ? (isMovie ? '&#10003; In Watchlist' : '&#10003; In Reading List') : (isMovie ? '+ Add to Watchlist' : '+ Add to Reading List')}
                      </button>
                    </div>
                  </div>
                  <div class="hero-poster-stage">
                    <a href="${detailUrl}" data-link class="hero-poster-frame">
                      ${s.poster_url
                        ? `<img src="${esc(s.poster_url)}" alt="${esc(s.title)}">`
                        : `<div class="media-poster-fallback">${esc(s.title)}</div>`}
                    </a>
                  </div>
                </div>
              </div>
            `;
          }).join('')}
        </div>
        <div class="hero-nav-controls">
          <button type="button" class="icon-btn hero-prev" aria-label="Previous featured item">&#8592;</button>
          <button type="button" class="icon-btn hero-next" aria-label="Next featured item">&#8594;</button>
        </div>
      </div>
    </section>
  `;
}

export function initHeroSwiper() {
  const el = document.getElementById('hero-swiper');
  if (!el || typeof window.Swiper === 'undefined') return;
  const delay = Number(State.settings.hero_autoplay_ms || 7000);
  new window.Swiper(el, {
    loop: el.querySelectorAll('.swiper-slide').length > 1,
    slidesPerView: 1,
    autoHeight: true,
    observer: true,
    observeParents: true,
    effect: 'fade',
    fadeEffect: { crossFade: true },
    speed: 750,
    autoplay: State.reducedMotion ? false : { delay, disableOnInteraction: false },
    navigation: {
      prevEl: '.hero-prev',
      nextEl: '.hero-next',
    },
  });
}

export function openTrailerModal(videos, title) {
  if (!videos || !videos.length) {
    showToast(`No official trailer returned by TMDB for "${title}".`, true);
    return;
  }
  const primary = videos[0];
  const buttons = videos.slice(0, 5).map((v, idx) => `
    <button type="button" class="chip ${idx === 0 ? 'active' : ''}" data-switch-video="${esc(v.embed_url)}">${esc(v.type)}: ${esc(v.name)}</button>
  `).join('');

  openModal(`
    <h3 style="margin-bottom:0.85rem;">${esc(title)} — Official Video</h3>
    <div class="video-embed-wrap">
      <iframe id="trailer-iframe" src="${esc(primary.embed_url)}" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen title="${esc(title)} Trailer"></iframe>
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:0.45rem;margin-top:0.9rem;">
      ${buttons}
    </div>
  `);

  document.querySelectorAll('[data-switch-video]').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('[data-switch-video]').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      const iframe = document.getElementById('trailer-iframe');
      if (iframe) iframe.src = btn.dataset.switchVideo;
    });
  });
}

export function openCollectionPickerModal(itemPayload) {
  if (!State.user) {
    showToast('Please log in to organize custom collections.', true);
    return;
  }
  Api.get('/library').then((res) => {
    const collections = res.data.collections || [];
    openModal(`
      <h3 style="margin-bottom:0.4rem;">Save to Custom Collection</h3>
      <p style="color:var(--text-secondary);font-size:0.9rem;margin-bottom:1rem;">Organize <strong>${esc(itemPayload.title)}</strong> into your collections.</p>
      <div id="col-list-wrap" style="display:flex;flex-direction:column;gap:0.55rem;margin-bottom:1.25rem;">
        ${collections.length
          ? collections.map((c) => `
              <button type="button" class="btn btn-outline" style="justify-content:space-between;border-radius:12px;" data-pick-col="${c.id}">
                <span>${esc(c.name)}</span>
                <span class="badge-pill">${(c.items || []).length} items</span>
              </button>
            `).join('')
          : `<p style="color:var(--text-muted);font-size:0.88rem;">You don't have any collections yet. Create one below!</p>`}
      </div>
      <form id="quick-create-col-form" style="display:flex;gap:0.5rem;">
        <input type="text" name="name" class="cb-input" placeholder="New collection name..." required>
        <button type="submit" class="btn btn-primary btn-sm">Create &amp; Add</button>
      </form>
    `);

    document.querySelectorAll('[data-pick-col]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        try {
          await Api.post(`/library/collections/${btn.dataset.pickCol}/items`, itemPayload);
          showToast('Added to collection!');
          closeModal();
        } catch (err) {
          showToast(err.message, true);
        }
      });
    });

    const form = document.getElementById('quick-create-col-form');
    form?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const name = form.name.value.trim();
      if (!name) return;
      try {
        const created = await Api.post('/library/collections', { name, media_scope: 'mixed' });
        await Api.post(`/library/collections/${created.data.id}/items`, itemPayload);
        showToast(`Saved to "${name}"!`);
        closeModal();
      } catch (err) {
        showToast(err.message, true);
      }
    });
  }).catch((e) => showToast(e.message, true));
}

export function bindCardInteractions(root = document, navigateFn = null) {
  // 3D Flip toggles
  root.querySelectorAll('[data-flip-card]').forEach((btn) => {
    if (btn.dataset.bound === '1') return;
    btn.dataset.bound = '1';
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      const card = btn.closest('.media-card');
      if (card) card.classList.toggle('is-flipped');
    });
  });

  // Watch movie trailer from card/hero
  root.querySelectorAll('[data-watch-movie-trailer]').forEach((btn) => {
    if (btn.dataset.bound === '1') return;
    btn.dataset.bound = '1';
    btn.addEventListener('click', async (e) => {
      e.preventDefault();
      e.stopPropagation();
      const id = btn.dataset.watchMovieTrailer;
      const title = btn.dataset.title || 'Movie';
      try {
        const res = await Api.get(`/movies/${encodeURIComponent(id)}`);
        if (!res.data?.movie) {
          showToast('Movie trailer unavailable.', true);
          return;
        }
        openTrailerModal(res.data.movie.videos || [], title);
      } catch (err) {
        showToast(err.message, true);
      }
    });
  });

  // Favorite toggle
  root.querySelectorAll('[data-fav-toggle]').forEach((btn) => {
    if (btn.dataset.bound === '1') return;
    btn.dataset.bound = '1';
    btn.addEventListener('click', async (e) => {
      e.preventDefault();
      e.stopPropagation();
      if (!State.user) {
        showToast('Please log in to save favorites.', true);
        navigateFn?.('/login');
        return;
      }
      const payload = JSON.parse(btn.dataset.payload);
      try {
        const res = await Api.post('/library/favorites/toggle', payload);
        const key = `${payload.media_type}:${payload.external_id}`;
        if (res.data.active) {
          State.libraryIndex.favorites.add(key);
          btn.classList.add('is-active');
          showToast(`Added "${payload.title}" to Favorites.`);
        } else {
          State.libraryIndex.favorites.delete(key);
          btn.classList.remove('is-active');
          showToast(`Removed "${payload.title}" from Favorites.`);
        }
        notifyStateChange();
      } catch (err) {
        showToast(err.message, true);
      }
    });
  });

  // Watchlist toggle
  root.querySelectorAll('[data-wl-toggle]').forEach((btn) => {
    if (btn.dataset.bound === '1') return;
    btn.dataset.bound = '1';
    btn.addEventListener('click', async (e) => {
      e.preventDefault();
      e.stopPropagation();
      if (!State.user) {
        showToast('Please log in to manage your Watchlist.', true);
        navigateFn?.('/login');
        return;
      }
      const payload = JSON.parse(btn.dataset.payload);
      try {
        const res = await Api.post('/library/watchlist/toggle', payload);
        const id = String(payload.external_id);
        if (res.data.active) {
          State.libraryIndex.watchlist.add(id);
          btn.classList.add('is-active');
          if (btn.textContent.includes('Watchlist')) btn.innerHTML = '&#10003; In Watchlist';
          else if (btn.textContent.trim() === '+') btn.innerHTML = '&#10003;';
          showToast(`Added "${payload.title}" to Watchlist.`);
        } else {
          State.libraryIndex.watchlist.delete(id);
          btn.classList.remove('is-active');
          if (btn.textContent.includes('Watchlist')) btn.innerHTML = '+ Add to Watchlist';
          else if (btn.textContent.trim() === '✓' || btn.innerHTML === '✓') btn.textContent = '+';
          showToast(`Removed "${payload.title}" from Watchlist.`);
        }
        notifyStateChange();
      } catch (err) {
        showToast(err.message, true);
      }
    });
  });

  // Reading List toggle
  root.querySelectorAll('[data-rl-toggle]').forEach((btn) => {
    if (btn.dataset.bound === '1') return;
    btn.dataset.bound = '1';
    btn.addEventListener('click', async (e) => {
      e.preventDefault();
      e.stopPropagation();
      if (!State.user) {
        showToast('Please log in to manage your Reading List.', true);
        navigateFn?.('/login');
        return;
      }
      const payload = JSON.parse(btn.dataset.payload);
      try {
        const res = await Api.post('/library/reading-list', payload);
        const id = String(payload.external_id);
        if (res.data.active) {
          State.libraryIndex.reading_list[id] = { status: res.data.status, progress_percent: res.data.progress_percent };
          btn.classList.add('is-active');
          if (btn.textContent.includes('Reading List')) btn.innerHTML = '&#10003; In Reading List';
          else if (btn.textContent.trim() === '+') btn.innerHTML = '&#10003;';
          showToast(`Added "${payload.title}" to Reading List.`);
        } else {
          delete State.libraryIndex.reading_list[id];
          btn.classList.remove('is-active');
          if (btn.textContent.includes('Reading List')) btn.innerHTML = '+ Add to Reading List';
          else btn.textContent = '+';
          showToast(`Removed "${payload.title}" from Reading List.`);
        }
        notifyStateChange();
      } catch (err) {
        showToast(err.message, true);
      }
    });
  });
}
