/**
 * CineBook Core Discovery Pages:
 * Home, Movies, Movie Details, Books, Book Details, Search, Explore, Trending
 */

import { Api, routeUrl } from './api.js';
import { State, isFavorite, isWatchlisted, isInReadingList, isWatched, isCompletedBook, notifyStateChange } from './state.js';
import {
  esc,
  showToast,
  renderSkeletonGrid,
  renderTmdbNotice,
  renderMovieCard,
  renderBookCard,
  renderHeroSection,
  initHeroSwiper,
  openTrailerModal,
  openCollectionPickerModal,
  bindCardInteractions,
} from './components.js';
import { renderCommunitySection, bindCommunityEvents } from './pages_reviews.js';
import { runSectionReveals } from './effects.js';
import { navigate } from './router.js';

const mainEl = () => document.getElementById('app-main');

const MOVIE_CATEGORIES = [
  ['trending', 'Trending Movies'],
  ['popular', 'Popular Movies'],
  ['top_rated', 'Top Rated'],
  ['upcoming', 'Upcoming'],
  ['now_playing', 'Now Playing'],
  ['most_watched', 'Most Watched'],
  ['action', 'Action'],
  ['adventure', 'Adventure'],
  ['comedy', 'Comedy'],
  ['horror', 'Horror'],
  ['romance', 'Romance'],
  ['sci-fi', 'Sci-Fi'],
  ['thriller', 'Thriller'],
  ['animated', 'Animated'],
];

const MOVIE_GENRES = [
  [28, 'Action'], [12, 'Adventure'], [16, 'Animation'], [35, 'Comedy'],
  [80, 'Crime'], [99, 'Documentary'], [18, 'Drama'], [14, 'Fantasy'],
  [36, 'History'], [27, 'Horror'], [9648, 'Mystery'], [10749, 'Romance'],
  [878, 'Sci-Fi'], [53, 'Thriller'],
];

const BOOK_CATEGORIES = [
  ['trending', 'Trending Books'],
  ['popular', 'Popular Books'],
  ['best_sellers', 'Best Sellers'],
  ['new_releases', 'New Releases'],
  ['fiction', 'Fiction'],
  ['non_fiction', 'Non-Fiction'],
  ['science', 'Science'],
  ['technology', 'Technology'],
  ['business', 'Business'],
  ['history', 'History'],
  ['fantasy', 'Fantasy'],
  ['mystery', 'Mystery'],
  ['romance', 'Romance'],
  ['self_development', 'Self-Development'],
  ['educational', 'Educational Books'],
];

export async function renderHomePage() {
  const root = mainEl();
  root.innerHTML = `<div class="cb-container" style="padding-top:2rem;">${renderSkeletonGrid(10)}</div>`;

  try {
    const res = await Api.get('/home');
    const d = res.data;

    root.innerHTML = `
      <div class="page-enter">
        ${renderHeroSection(d.hero_slides || [])}

        <div class="cb-container">
          ${!d.tmdb_configured ? renderTmdbNotice() : ''}

          ${(d.recommendations?.movies?.length || d.recommendations?.books?.length) ? `
            <section class="cb-section reveal-section">
              <div class="section-header">
                <div>
                  <span class="badge-pill badge-purple" style="margin-bottom:0.4rem;">Smart Recommendation Engine</span>
                  <h2 class="section-title">Recommended For You</h2>
                  <p class="section-subtitle">${esc(d.recommendations.reasons?.movies || d.recommendations.reasons?.books || 'Personalized picks for your taste profile')}</p>
                </div>
                <a href="${routeUrl('/explore')}" class="btn btn-outline btn-sm" data-link>Explore All</a>
              </div>
              <div class="media-grid home-rail">
                ${(d.recommendations.movies || []).slice(0, 5).map(renderMovieCard).join('')}
                ${(d.recommendations.books || []).slice(0, 5).map(renderBookCard).join('')}
              </div>
            </section>
          ` : ''}

          ${d.trending_movies?.length ? `
            <section class="cb-section reveal-section">
              <div class="section-header">
                <div>
                  <h2 class="section-title">Trending Cinema</h2>
                  <p class="section-subtitle">Real-time weekly trending movies from TMDB</p>
                </div>
                <a href="${routeUrl('/movies?category=trending')}" class="btn btn-outline btn-sm" data-link>View All Movies</a>
              </div>
              <div class="media-grid home-rail">${d.trending_movies.slice(0, 10).map(renderMovieCard).join('')}</div>
            </section>
          ` : ''}

          <section class="cb-section reveal-section">
            <div class="section-header">
              <div>
                <h2 class="section-title">Trending Digital Books</h2>
                <p class="section-subtitle">Live book discovery via Open Library &amp; Google Books</p>
              </div>
              <a href="${routeUrl('/books?category=trending')}" class="btn btn-outline btn-sm" data-link>View All Books</a>
            </div>
            <div class="media-grid home-rail">${(d.trending_books || []).slice(0, 10).map(renderBookCard).join('')}</div>
          </section>

          ${d.top_rated_movies?.length ? `
            <section class="cb-section reveal-section">
              <div class="section-header">
                <div>
                  <h2 class="section-title">Critically Acclaimed Movies</h2>
                  <p class="section-subtitle">Highest-rated cinema worldwide</p>
                </div>
                <a href="${routeUrl('/movies?category=top_rated')}" class="btn btn-outline btn-sm" data-link>Top Rated</a>
              </div>
              <div class="media-grid home-rail">${d.top_rated_movies.slice(0, 10).map(renderMovieCard).join('')}</div>
            </section>
          ` : ''}

          <section class="cb-section reveal-section">
            <div class="section-header">
              <div>
                <h2 class="section-title">Popular Reads</h2>
                <p class="section-subtitle">Award-winning and reader-favorite books</p>
              </div>
              <a href="${routeUrl('/books?category=popular')}" class="btn btn-outline btn-sm" data-link>Browse Library</a>
            </div>
            <div class="media-grid home-rail">${(d.popular_books || []).slice(0, 10).map(renderBookCard).join('')}</div>
          </section>
        </div>
      </div>
    `;

    initHeroSwiper();
    bindCardInteractions(root, navigate);
    runSectionReveals(root);
  } catch (err) {
    root.innerHTML = `<div class="cb-container" style="padding:4rem 1.25rem;"><div class="glass-panel" style="padding:2rem;"><h2>Unable to load homepage</h2><p>${esc(err.message)}</p></div></div>`;
  }
}

export async function renderMoviesPage({ query }) {
  const root = mainEl();
  const state = {
    category: query.get('category') || 'popular',
    genre: query.get('genre') || '',
    year: query.get('year') || '',
    min_rating: query.get('min_rating') || '',
    language: query.get('language') || '',
    sort: query.get('sort') || 'popularity.desc',
    page: Number(query.get('page') || 1),
  };

  root.innerHTML = `
    <div class="cb-container page-enter" style="padding-top:2rem;">
      <div class="section-header">
        <div>
          <span class="badge-pill">Movies Discovery</span>
          <h1 class="section-title" style="margin-top:0.45rem;">Explore Cinema</h1>
          <p class="section-subtitle">Real-time movie catalog with multi-criteria filtering &amp; 3D interactive cards</p>
        </div>
      </div>

      <div class="category-strip" id="movie-cat-strip">
        ${MOVIE_CATEGORIES.map(([slug, label]) => `
          <button type="button" class="chip ${state.category === slug && !state.genre ? 'active' : ''}" data-mcat="${slug}">${esc(label)}</button>
        `).join('')}
      </div>

      <form id="movie-filter-form" class="glass-panel filter-panel">
        <div class="form-field">
          <label>Genre</label>
          <select name="genre" class="cb-select">
            <option value="">All Genres</option>
            ${MOVIE_GENRES.map(([id, name]) => `<option value="${id}" ${String(state.genre) === String(id) ? 'selected' : ''}>${esc(name)}</option>`).join('')}
          </select>
        </div>
        <div class="form-field">
          <label>Release Year</label>
          <input type="number" name="year" min="1920" max="2030" placeholder="e.g. 2024" class="cb-input" value="${esc(state.year)}">
        </div>
        <div class="form-field">
          <label>Min Rating</label>
          <select name="min_rating" class="cb-select">
            <option value="">Any Rating</option>
            <option value="8" ${state.min_rating === '8' ? 'selected' : ''}>8.0+ Stars</option>
            <option value="7" ${state.min_rating === '7' ? 'selected' : ''}>7.0+ Stars</option>
            <option value="6" ${state.min_rating === '6' ? 'selected' : ''}>6.0+ Stars</option>
          </select>
        </div>
        <div class="form-field">
          <label>Language</label>
          <select name="language" class="cb-select">
            <option value="">All Languages</option>
            <option value="en" ${state.language === 'en' ? 'selected' : ''}>English</option>
            <option value="hi" ${state.language === 'hi' ? 'selected' : ''}>Hindi</option>
            <option value="ja" ${state.language === 'ja' ? 'selected' : ''}>Japanese</option>
            <option value="ko" ${state.language === 'ko' ? 'selected' : ''}>Korean</option>
            <option value="fr" ${state.language === 'fr' ? 'selected' : ''}>French</option>
            <option value="es" ${state.language === 'es' ? 'selected' : ''}>Spanish</option>
          </select>
        </div>
        <div class="form-field">
          <label>Sort By</label>
          <select name="sort" class="cb-select">
            <option value="popularity.desc" ${state.sort === 'popularity.desc' ? 'selected' : ''}>Most Popular</option>
            <option value="vote_average.desc" ${state.sort === 'vote_average.desc' ? 'selected' : ''}>Highest Rated</option>
            <option value="primary_release_date.desc" ${state.sort === 'primary_release_date.desc' ? 'selected' : ''}>Newest Release</option>
            <option value="vote_count.desc" ${state.sort === 'vote_count.desc' ? 'selected' : ''}>Most Watched</option>
            <option value="original_title.asc" ${state.sort === 'original_title.asc' ? 'selected' : ''}>Alphabetical (A-Z)</option>
          </select>
        </div>
        <div class="filter-actions">
          <button type="submit" class="btn btn-primary btn-sm">Apply</button>
          <button type="button" id="reset-movie-filters" class="btn btn-outline btn-sm">Reset</button>
        </div>
      </form>

      <div id="movies-results-wrap">${renderSkeletonGrid(10)}</div>
    </div>
  `;

  async function loadMovies() {
    const wrap = document.getElementById('movies-results-wrap');
    wrap.innerHTML = renderSkeletonGrid(10);
    try {
      const res = await Api.get('/movies', state);
      const d = res.data;
      if (!d.configured) {
        wrap.innerHTML = renderTmdbNotice();
        return;
      }
      if (!d.items?.length) {
        wrap.innerHTML = `<div class="glass-panel" style="padding:2.5rem;text-align:center;"><h3>No movies matched your filters</h3><p style="color:var(--text-secondary);">Try broadening the release year or lowering the rating threshold.</p></div>`;
        return;
      }
      wrap.innerHTML = `
        <div class="media-grid">${d.items.map(renderMovieCard).join('')}</div>
        <div class="pagination-bar">
          <button type="button" class="btn btn-outline btn-sm" id="m-prev" ${d.page <= 1 ? 'disabled' : ''}>Previous</button>
          <span style="color:var(--text-secondary);font-size:0.9rem;">Page ${d.page} of ${d.total_pages} (${d.total_results.toLocaleString()} results)</span>
          <button type="button" class="btn btn-outline btn-sm" id="m-next" ${d.page >= d.total_pages ? 'disabled' : ''}>Next</button>
        </div>
      `;
      bindCardInteractions(wrap, navigate);
      runSectionReveals(wrap);
      document.getElementById('m-prev')?.addEventListener('click', () => { state.page = Math.max(1, state.page - 1); loadMovies(); });
      document.getElementById('m-next')?.addEventListener('click', () => { state.page = state.page + 1; loadMovies(); });
    } catch (err) {
      wrap.innerHTML = `<div class="glass-panel" style="padding:2rem;">${esc(err.message)}</div>`;
    }
  }

  document.querySelectorAll('[data-mcat]').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('[data-mcat]').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      state.category = btn.dataset.mcat;
      state.genre = '';
      state.page = 1;
      document.getElementById('movie-filter-form').genre.value = '';
      loadMovies();
    });
  });

  const form = document.getElementById('movie-filter-form');
  form.addEventListener('submit', (e) => {
    e.preventDefault();
    state.genre = form.genre.value;
    state.year = form.year.value.trim();
    state.min_rating = form.min_rating.value;
    state.language = form.language.value;
    state.sort = form.sort.value;
    state.page = 1;
    loadMovies();
  });

  document.getElementById('reset-movie-filters').addEventListener('click', () => {
    form.reset();
    state.category = 'popular';
    state.genre = '';
    state.year = '';
    state.min_rating = '';
    state.language = '';
    state.sort = 'popularity.desc';
    state.page = 1;
    loadMovies();
  });

  await loadMovies();
}

export async function renderMovieDetailsPage({ params }) {
  const movieId = params[0];
  const root = mainEl();
  root.innerHTML = `<div class="cb-container" style="padding-top:3rem;">${renderSkeletonGrid(4)}</div>`;

  try {
    const res = await Api.get(`/movies/${encodeURIComponent(movieId)}`);
    const d = res.data;
    if (d.configured === false) {
      root.innerHTML = `<div class="cb-container" style="padding-top:3rem;">${renderTmdbNotice()}</div>`;
      return;
    }

    const m = d.movie;
    const community = d.community || {};
    const favActive = isFavorite('movie', m.id);
    const wlActive = isWatchlisted(m.id);
    const watchedActive = isWatched(m.id);

    const payload = {
      media_type: 'movie',
      external_id: m.id,
      title: m.title,
      subtitle: m.release_year,
      poster_url: m.poster_url || '',
      release_year: m.release_year || '',
      rating: m.tmdb_rating ?? null,
      genres: (m.genre_names || []).join(', '),
    };

    root.innerHTML = `
      <div class="page-enter">
        <section class="details-hero">
          <div class="details-backdrop" style="${m.backdrop_url ? `background-image:url('${esc(m.backdrop_url)}')` : ''}"></div>
          <div class="hero-scrim"></div>
          <div class="hero-scrim-bottom"></div>
          <div class="cb-container details-grid">
            <div class="details-poster">
              ${m.poster_url
                ? `<img src="${esc(m.poster_url)}" alt="${esc(m.title)}">`
                : `<div class="media-poster-fallback" style="aspect-ratio:2/3;">${esc(m.title)}</div>`}
            </div>
            <div class="details-info-panel">
              <div style="display:flex;flex-wrap:wrap;gap:0.5rem;margin-bottom:0.85rem;">
                ${(m.genres || []).map((g) => `<a href="${routeUrl('/movies?genre=' + g.id)}" data-link class="badge-pill">${esc(g.name)}</a>`).join('')}
              </div>
              <h1 style="font-size:clamp(2rem,4vw,3.3rem);line-height:1.1;margin-bottom:0.5rem;">${esc(m.title)}</h1>
              ${m.tagline ? `<p style="font-family:var(--font-serif);font-style:italic;color:#cbd5e1;font-size:1.1rem;margin:0 0 1rem;">“${esc(m.tagline)}”</p>` : ''}
              <p style="color:#e2e8f0;max-width:780px;font-size:1rem;">${esc(m.overview || 'No overview available.')}</p>

              <div class="details-stats-grid">
                <div class="stat-box"><small>TMDB Rating</small><strong>&#9733; ${m.tmdb_rating ?? '—'} / 10</strong></div>
                <div class="stat-box"><small>IMDb</small><strong>${m.imdb_id ? `<a href="${esc(m.imdb_url)}" target="_blank" rel="noopener noreferrer" style="color:var(--accent-gold);">${esc(m.imdb_id)} &#8599;</a>` : '—'}</strong></div>
                <div class="stat-box"><small>Release Date</small><strong>${esc(m.release_date || '—')}</strong></div>
                <div class="stat-box"><small>Runtime</small><strong>${m.runtime ? `${m.runtime} min` : '—'}</strong></div>
                <div class="stat-box"><small>Director</small><strong>${m.directors?.length ? esc(m.directors.map((x) => x.name).join(', ')) : '—'}</strong></div>
              </div>

              <div style="display:flex;flex-wrap:wrap;gap:0.7rem;margin-top:1.25rem;">
                <button type="button" class="btn btn-primary" id="md-watch-trailer">&#9654; Watch Trailer</button>
                <button type="button" class="btn btn-glass ${wlActive ? 'is-active' : ''}" data-wl-toggle data-payload="${esc(JSON.stringify(payload))}">${wlActive ? '&#10003; In Watchlist' : '+ Add to Watchlist'}</button>
                <button type="button" class="btn btn-glass ${favActive ? 'is-active' : ''}" data-fav-toggle data-payload="${esc(JSON.stringify(payload))}">${favActive ? '&#9829; Favorited' : '&#9825; Favorite'}</button>
                <button type="button" class="btn btn-glass" id="md-toggle-watched">${watchedActive ? '&#10003; Watched' : 'Mark Watched'}</button>
                <button type="button" class="btn btn-glass" id="md-save-collection">+ Collection</button>
                <button type="button" class="btn btn-glass" id="md-share-btn">Share</button>
                <a href="#movie-cast-sec" class="btn btn-glass">View Cast</a>
                <a href="#movie-similar-sec" class="btn btn-glass">Explore Similar</a>
              </div>
            </div>
          </div>
        </section>

        <div class="cb-container">
          ${m.cast?.length ? `
            <section class="cb-section reveal-section" id="movie-cast-sec">
              <div class="section-header">
                <div>
                  <h2 class="section-title">Top Cast &amp; Crew</h2>
                  <p class="section-subtitle">${m.production_companies?.length ? `Production: ${esc(m.production_companies.map((c) => c.name).join(' · '))}` : ''}</p>
                </div>
              </div>
              <div class="cast-strip">
                ${m.cast.map((c) => `
                  <div class="cast-card">
                    ${c.profile_url ? `<img src="${esc(c.profile_url)}" alt="${esc(c.name)}" loading="lazy">` : `<div style="height:175px;display:grid;place-items:center;background:rgba(255,255,255,0.05);color:var(--text-muted);">No Photo</div>`}
                    <div style="padding:0.65rem;">
                      <strong style="font-size:0.86rem;display:block;">${esc(c.name)}</strong>
                      <span style="font-size:0.76rem;color:var(--text-muted);">${esc(c.character)}</span>
                    </div>
                  </div>
                `).join('')}
              </div>
            </section>
          ` : ''}

          ${renderCommunitySection({
            mediaType: 'movie',
            externalId: m.id,
            itemTitle: m.title,
            community,
            externalReviews: m.tmdb_reviews || [],
          })}

          ${m.similar?.length ? `
            <section class="cb-section reveal-section" id="movie-similar-sec">
              <div class="section-header"><h2 class="section-title">Similar Movies</h2></div>
              <div class="media-grid">${m.similar.slice(0, 10).map(renderMovieCard).join('')}</div>
            </section>
          ` : ''}

          ${m.recommendations?.length ? `
            <section class="cb-section reveal-section">
              <div class="section-header"><h2 class="section-title">Recommended Movies</h2></div>
              <div class="media-grid">${m.recommendations.slice(0, 10).map(renderMovieCard).join('')}</div>
            </section>
          ` : ''}
        </div>
      </div>
    `;

    bindCardInteractions(root, navigate);
    runSectionReveals(root);

    document.getElementById('md-watch-trailer')?.addEventListener('click', () => openTrailerModal(m.videos || [], m.title));
    document.getElementById('md-save-collection')?.addEventListener('click', () => openCollectionPickerModal(payload));
    document.getElementById('md-share-btn')?.addEventListener('click', async () => {
      if (navigator.share) {
        await navigator.share({ title: m.title, url: window.location.href }).catch(() => {});
      } else {
        await navigator.clipboard?.writeText(window.location.href).catch(() => {});
        showToast('Movie link copied to clipboard!');
      }
    });

    document.getElementById('md-toggle-watched')?.addEventListener('click', async (e) => {
      if (!State.user) { navigate('/login'); return; }
      try {
        const wRes = await Api.post('/library/watched/toggle', payload);
        if (wRes.data.watched) {
          State.libraryIndex.watched_movies.add(String(m.id));
          e.currentTarget.innerHTML = '&#10003; Watched';
          showToast(`Marked "${m.title}" as watched.`);
        } else {
          State.libraryIndex.watched_movies.delete(String(m.id));
          e.currentTarget.textContent = 'Mark Watched';
          showToast(`Removed "${m.title}" from watched.`);
        }
        notifyStateChange();
      } catch (err) {
        showToast(err.message, true);
      }
    });

    bindCommunityEvents({
      mediaType: 'movie',
      externalId: m.id,
      itemTitle: m.title,
      onRefresh: () => renderMovieDetailsPage({ params: [movieId] }),
    });
  } catch (err) {
    root.innerHTML = `<div class="cb-container" style="padding:4rem 1.25rem;"><div class="glass-panel" style="padding:2rem;"><h2>Movie Unavailable</h2><p>${esc(err.message)}</p><a href="${routeUrl('/movies')}" class="btn btn-primary btn-sm" data-link>Back to Movies</a></div></div>`;
  }
}

export async function renderBooksPage({ query }) {
  const root = mainEl();
  const state = {
    category: query.get('category') || 'popular',
    author: query.get('author') || '',
    genre: query.get('genre') || '',
    language: query.get('language') || '',
    year: query.get('year') || '',
    min_rating: query.get('min_rating') || '',
    availability: query.get('availability') || '',
    sort: query.get('sort') || 'relevance',
    page: Number(query.get('page') || 1),
  };

  root.innerHTML = `
    <div class="cb-container page-enter" style="padding-top:2rem;">
      <div class="section-header">
        <div>
          <span class="badge-pill badge-purple">Digital Library</span>
          <h1 class="section-title" style="margin-top:0.45rem;">Explore Books</h1>
          <p class="section-subtitle">Discover books across Google Books &amp; Open Library with legal preview &amp; purchase options</p>
        </div>
      </div>

      <div class="category-strip">
        ${BOOK_CATEGORIES.map(([slug, label]) => `
          <button type="button" class="chip ${state.category === slug ? 'active' : ''}" data-bcat="${slug}">${esc(label)}</button>
        `).join('')}
      </div>

      <form id="book-filter-form" class="glass-panel filter-panel">
        <div class="form-field">
          <label>Author</label>
          <input type="text" name="author" class="cb-input" placeholder="e.g. Frank Herbert" value="${esc(state.author)}">
        </div>
        <div class="form-field">
          <label>Genre / Subject</label>
          <input type="text" name="genre" class="cb-input" placeholder="e.g. Science Fiction" value="${esc(state.genre)}">
        </div>
        <div class="form-field">
          <label>Language</label>
          <select name="language" class="cb-select">
            <option value="">All Languages</option>
            <option value="en" ${state.language === 'en' ? 'selected' : ''}>English</option>
            <option value="es" ${state.language === 'es' ? 'selected' : ''}>Spanish</option>
            <option value="fr" ${state.language === 'fr' ? 'selected' : ''}>French</option>
            <option value="de" ${state.language === 'de' ? 'selected' : ''}>German</option>
            <option value="hi" ${state.language === 'hi' ? 'selected' : ''}>Hindi</option>
          </select>
        </div>
        <div class="form-field">
          <label>Pub. Year</label>
          <input type="number" name="year" min="1800" max="2030" placeholder="e.g. 2023" class="cb-input" value="${esc(state.year)}">
        </div>
        <div class="form-field">
          <label>Min Rating</label>
          <select name="min_rating" class="cb-select">
            <option value="">Any Rating</option>
            <option value="4.5" ${state.min_rating === '4.5' ? 'selected' : ''}>4.5+ Stars</option>
            <option value="4" ${state.min_rating === '4' ? 'selected' : ''}>4.0+ Stars</option>
            <option value="3.5" ${state.min_rating === '3.5' ? 'selected' : ''}>3.5+ Stars</option>
          </select>
        </div>
        <div class="form-field">
          <label>Availability</label>
          <select name="availability" class="cb-select">
            <option value="">All Books</option>
            <option value="partial" ${state.availability === 'partial' ? 'selected' : ''}>Preview Available</option>
            <option value="free-ebooks" ${state.availability === 'free-ebooks' ? 'selected' : ''}>Free Public eBooks</option>
            <option value="ebooks" ${state.availability === 'ebooks' ? 'selected' : ''}>eBooks</option>
          </select>
        </div>
        <div class="form-field">
          <label>Sort By</label>
          <select name="sort" class="cb-select">
            <option value="relevance" ${state.sort === 'relevance' ? 'selected' : ''}>Popularity / Relevance</option>
            <option value="newest" ${state.sort === 'newest' ? 'selected' : ''}>Newest Releases</option>
            <option value="rating_desc" ${state.sort === 'rating_desc' ? 'selected' : ''}>Highest Rated</option>
            <option value="title_asc" ${state.sort === 'title_asc' ? 'selected' : ''}>Alphabetical (A-Z)</option>
          </select>
        </div>
        <div class="filter-actions">
          <button type="submit" class="btn btn-primary btn-sm">Apply</button>
          <button type="button" id="reset-book-filters" class="btn btn-outline btn-sm">Reset</button>
        </div>
      </form>

      <div id="books-results-wrap">${renderSkeletonGrid(10)}</div>
    </div>
  `;

  async function loadBooks() {
    const wrap = document.getElementById('books-results-wrap');
    wrap.innerHTML = renderSkeletonGrid(10);
    try {
      const res = await Api.get('/books', state);
      const d = res.data;
      if (!d.items?.length) {
        wrap.innerHTML = `<div class="glass-panel" style="padding:2.5rem;text-align:center;"><h3>No books found for those filters</h3><p style="color:var(--text-secondary);">Try clearing the publication year or rating filter.</p></div>`;
        return;
      }
      wrap.innerHTML = `
        <div class="media-grid">${d.items.map(renderBookCard).join('')}</div>
        <div class="pagination-bar">
          <button type="button" class="btn btn-outline btn-sm" id="b-prev" ${d.page <= 1 ? 'disabled' : ''}>Previous</button>
          <span style="color:var(--text-secondary);font-size:0.9rem;">Page ${d.page} of ${d.total_pages}</span>
          <button type="button" class="btn btn-outline btn-sm" id="b-next" ${d.page >= d.total_pages ? 'disabled' : ''}>Next</button>
        </div>
      `;
      bindCardInteractions(wrap, navigate);
      runSectionReveals(wrap);
      document.getElementById('b-prev')?.addEventListener('click', () => { state.page = Math.max(1, state.page - 1); loadBooks(); });
      document.getElementById('b-next')?.addEventListener('click', () => { state.page = state.page + 1; loadBooks(); });
    } catch (err) {
      wrap.innerHTML = `<div class="glass-panel" style="padding:2rem;">${esc(err.message)}</div>`;
    }
  }

  document.querySelectorAll('[data-bcat]').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('[data-bcat]').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      state.category = btn.dataset.bcat;
      state.page = 1;
      loadBooks();
    });
  });

  const form = document.getElementById('book-filter-form');
  form.addEventListener('submit', (e) => {
    e.preventDefault();
    state.author = form.author.value.trim();
    state.genre = form.genre.value.trim();
    state.language = form.language.value;
    state.year = form.year.value.trim();
    state.min_rating = form.min_rating.value;
    state.availability = form.availability.value;
    state.sort = form.sort.value;
    state.page = 1;
    loadBooks();
  });

  document.getElementById('reset-book-filters').addEventListener('click', () => {
    form.reset();
    state.category = 'popular';
    state.author = '';
    state.genre = '';
    state.language = '';
    state.year = '';
    state.min_rating = '';
    state.availability = '';
    state.sort = 'relevance';
    state.page = 1;
    loadBooks();
  });

  await loadBooks();
}

export async function renderBookDetailsPage({ params }) {
  const bookId = params[0];
  const root = mainEl();
  root.innerHTML = `<div class="cb-container" style="padding-top:3rem;">${renderSkeletonGrid(4)}</div>`;

  try {
    const res = await Api.get(`/books/${encodeURIComponent(bookId)}`);
    const b = res.data.book;
    const community = res.data.community || {};
    const authorsText = (b.authors || []).join(', ') || 'Unknown Author';
    const favActive = isFavorite('book', b.id);
    const rlActive = isInReadingList(b.id);
    const completedActive = isCompletedBook(b.id);

    const payload = {
      media_type: 'book',
      external_id: b.id,
      title: b.title,
      subtitle: authorsText,
      author: authorsText,
      poster_url: b.cover_url || '',
      cover_url: b.cover_url || '',
      published_year: b.published_year || '',
      release_year: b.published_year || '',
      rating: b.rating ?? null,
      category: (b.categories || [])[0] || '',
      genres: (b.categories || []).join(', '),
      total_pages: b.page_count || 0,
    };

    root.innerHTML = `
      <div class="page-enter">
        <section class="details-hero">
          <div class="details-backdrop" style="${b.cover_url ? `background-image:url('${esc(b.cover_url)}');filter:blur(26px) brightness(0.32);` : ''}"></div>
          <div class="hero-scrim"></div>
          <div class="hero-scrim-bottom"></div>
          <div class="cb-container details-grid">
            <div class="details-poster" style="padding:1rem;background:rgba(15,23,42,0.5);">
              ${b.cover_url
                ? `<img src="${esc(b.cover_url)}" alt="${esc(b.title)}" class="book-float-depth" style="border-radius:12px;">`
                : `<div class="media-poster-fallback" style="aspect-ratio:2/3;">${esc(b.title)}</div>`}
            </div>
            <div class="details-info-panel">
              <div style="display:flex;flex-wrap:wrap;gap:0.5rem;margin-bottom:0.85rem;">
                <span class="badge-pill badge-purple">${esc(b.source || 'Book')}</span>
                ${(b.categories || []).slice(0, 4).map((c) => `<a href="${routeUrl('/books?genre=' + encodeURIComponent(c))}" data-link class="badge-pill">${esc(c)}</a>`).join('')}
              </div>
              <h1 style="font-size:clamp(1.9rem,4vw,3.1rem);line-height:1.12;margin-bottom:0.45rem;">${esc(b.title)}</h1>
              <p style="font-size:1.1rem;color:#c4b5fd;margin:0 0 1rem;">By <strong>${esc(authorsText)}</strong></p>
              <div style="color:#e2e8f0;max-width:780px;font-size:0.98rem;line-height:1.68;">${b.description ? esc(b.description.replace(/<[^>]+>/g, '')) : 'No description provided by publisher.'}</div>

              <div class="details-stats-grid">
                <div class="stat-box"><small>Average Rating</small><strong>${b.rating ? `&#9733; ${esc(b.rating)} / 5` : '—'}</strong></div>
                <div class="stat-box"><small>Publisher</small><strong>${esc(b.publisher || '—')}</strong></div>
                <div class="stat-box"><small>Published Date</small><strong>${esc(b.published_date || '—')}</strong></div>
                <div class="stat-box"><small>ISBN</small><strong>${esc(b.isbn_13 || b.isbn_10 || '—')}</strong></div>
                <div class="stat-box"><small>Pages / Lang</small><strong>${b.page_count ? `${b.page_count}p` : '—'} · ${esc((b.language || 'en').toUpperCase())}</strong></div>
              </div>

              <div style="display:flex;flex-wrap:wrap;gap:0.7rem;margin-top:1.25rem;">
                <button type="button" class="btn btn-primary ${rlActive ? 'is-active' : ''}" data-rl-toggle data-payload="${esc(JSON.stringify(payload))}">${rlActive ? '&#10003; In Reading List' : '+ Add to Reading List'}</button>
                <button type="button" class="btn btn-glass ${favActive ? 'is-active' : ''}" data-fav-toggle data-payload="${esc(JSON.stringify(payload))}">${favActive ? '&#9829; Favorited' : '&#9825; Favorite'}</button>
                <button type="button" class="btn btn-glass" id="bd-toggle-completed">${completedActive ? '&#10003; Completed' : 'Mark Completed'}</button>
                ${b.read_preview_url ? `<a href="${esc(b.read_preview_url)}" target="_blank" rel="noopener noreferrer" class="btn btn-glass">Read Legal Preview &#8599;</a>` : ''}
                ${b.purchase_url ? `<a href="${esc(b.purchase_url)}" target="_blank" rel="noopener noreferrer" class="btn btn-glass">Find Purchase Options &#8599;</a>` : ''}
                <button type="button" class="btn btn-glass" id="bd-save-collection">+ Collection</button>
                <button type="button" class="btn btn-glass" id="bd-share-btn">Share Book</button>
              </div>
            </div>
          </div>
        </section>

        <div class="cb-container">
          ${renderCommunitySection({
            mediaType: 'book',
            externalId: b.id,
            itemTitle: b.title,
            community,
          })}

          ${b.more_by_author?.length ? `
            <section class="cb-section reveal-section">
              <div class="section-header">
                <div>
                  <h2 class="section-title">More by ${esc(b.authors?.[0] || 'this Author')}</h2>
                  <p class="section-subtitle">Related titles from the same author</p>
                </div>
              </div>
              <div class="media-grid">${b.more_by_author.map(renderBookCard).join('')}</div>
            </section>
          ` : ''}

          ${b.similar?.length ? `
            <section class="cb-section reveal-section">
              <div class="section-header"><h2 class="section-title">Similar Books</h2></div>
              <div class="media-grid">${b.similar.map(renderBookCard).join('')}</div>
            </section>
          ` : ''}
        </div>
      </div>
    `;

    bindCardInteractions(root, navigate);
    runSectionReveals(root);

    document.getElementById('bd-save-collection')?.addEventListener('click', () => openCollectionPickerModal(payload));
    document.getElementById('bd-share-btn')?.addEventListener('click', async () => {
      if (navigator.share) {
        await navigator.share({ title: b.title, url: window.location.href }).catch(() => {});
      } else {
        await navigator.clipboard?.writeText(window.location.href).catch(() => {});
        showToast('Book link copied to clipboard!');
      }
    });

    document.getElementById('bd-toggle-completed')?.addEventListener('click', async (e) => {
      if (!State.user) { navigate('/login'); return; }
      try {
        const cRes = await Api.post('/library/completed/toggle', payload);
        if (cRes.data.completed) {
          State.libraryIndex.completed_books.add(String(b.id));
          e.currentTarget.innerHTML = '&#10003; Completed';
          showToast(`Marked "${b.title}" as completed!`);
        } else {
          State.libraryIndex.completed_books.delete(String(b.id));
          e.currentTarget.textContent = 'Mark Completed';
          showToast(`Removed "${b.title}" from completed books.`);
        }
        notifyStateChange();
      } catch (err) {
        showToast(err.message, true);
      }
    });

    bindCommunityEvents({
      mediaType: 'book',
      externalId: b.id,
      itemTitle: b.title,
      onRefresh: () => renderBookDetailsPage({ params: [bookId] }),
    });
  } catch (err) {
    root.innerHTML = `<div class="cb-container" style="padding:4rem 1.25rem;"><div class="glass-panel" style="padding:2rem;"><h2>Book Unavailable</h2><p>${esc(err.message)}</p><a href="${routeUrl('/books')}" class="btn btn-primary btn-sm" data-link>Back to Books</a></div></div>`;
  }
}

export async function renderSearchPage({ query }) {
  const root = mainEl();
  const q = query.get('q') || '';
  const category = query.get('category') || 'all';
  const year = query.get('year') || '';
  const page = Number(query.get('page') || 1);

  root.innerHTML = `
    <div class="cb-container page-enter" style="padding-top:2rem;">
      <div class="section-header">
        <div>
          <span class="badge-pill">Universal Search Engine</span>
          <h1 class="section-title" style="margin-top:0.4rem;">${q ? `Results for “${esc(q)}”` : 'Search Movies, Books &amp; Creators'}</h1>
        </div>
      </div>

      <form id="page-search-form" class="glass-panel filter-panel search-filter-panel">
        <div class="form-field">
          <label>Search Query</label>
          <input type="search" name="q" class="cb-input" placeholder="Title, author, actor, director, TV show, or genre..." value="${esc(q)}">
        </div>
        <div class="form-field">
          <label>Category</label>
          <select name="category" class="cb-select">
            <option value="all" ${category === 'all' ? 'selected' : ''}>All Categories</option>
            <option value="movies" ${category === 'movies' ? 'selected' : ''}>Movies</option>
            <option value="books" ${category === 'books' ? 'selected' : ''}>Books</option>
            <option value="actors" ${category === 'actors' ? 'selected' : ''}>Actors</option>
            <option value="directors" ${category === 'directors' ? 'selected' : ''}>Directors</option>
            <option value="authors" ${category === 'authors' ? 'selected' : ''}>Authors</option>
            <option value="tv" ${category === 'tv' ? 'selected' : ''}>TV Shows</option>
            <option value="genres" ${category === 'genres' ? 'selected' : ''}>Genres</option>
          </select>
        </div>
        <div class="form-field">
          <label>Year</label>
          <input type="number" name="year" class="cb-input" placeholder="Any" value="${esc(year)}">
        </div>
        <div class="filter-actions">
          <button type="submit" class="btn btn-primary btn-sm">Search</button>
          ${q ? `<button type="button" id="clear-page-search" class="btn btn-outline btn-sm">Clear</button>` : ''}
        </div>
      </form>

      <div id="search-page-results">${q ? renderSkeletonGrid(8) : ''}</div>
    </div>
  `;

  const form = document.getElementById('page-search-form');
  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const qs = new URLSearchParams({
      q: form.q.value.trim(),
      category: form.category.value,
      year: form.year.value.trim(),
    });
    navigate(`/search?${qs.toString()}`);
  });
  document.getElementById('clear-page-search')?.addEventListener('click', () => navigate('/search'));

  const resultsEl = document.getElementById('search-page-results');
  if (!q) {
    resultsEl.innerHTML = `
      <div class="glass-panel" style="padding:2rem;text-align:center;">
        <h3>Start typing above or press <code>/</code> anywhere</h3>
        <p style="color:var(--text-secondary);">Search across TMDB Movies &amp; TV, Google Books, Open Library, Actors, Directors, and Genres.</p>
      </div>
    `;
    return;
  }

  try {
    const res = await Api.get('/search', { q, category, year, page });
    const d = res.data;

    if (d.total_results === 0 && !d.genres?.length) {
      resultsEl.innerHTML = `
        <div class="glass-panel" style="padding:2.5rem;text-align:center;">
          <h3>No results found for “${esc(q)}”</h3>
          <p style="color:var(--text-secondary);">Try checking spelling, switching category to <strong>All Categories</strong>, or searching a broader keyword like <em>Dune</em>, <em>Science</em>, or <em>Nolan</em>.</p>
          ${!d.tmdb_configured ? renderTmdbNotice() : ''}
        </div>
      `;
      return;
    }

    let html = !d.tmdb_configured ? renderTmdbNotice() : '';

    if (d.genres?.length) {
      html += `<div style="display:flex;flex-wrap:wrap;gap:0.5rem;margin-bottom:1.5rem;">${d.genres.map((g) => `<a href="${routeUrl(g.url)}" data-link class="chip active">${esc(g.name)} &rarr;</a>`).join('')}</div>`;
    }
    if (d.movies?.length) {
      html += `<section class="cb-section"><h2 class="section-title" style="margin-bottom:1rem;">Movies</h2><div class="media-grid">${d.movies.map(renderMovieCard).join('')}</div></section>`;
    }
    if (d.books?.length) {
      html += `<section class="cb-section"><h2 class="section-title" style="margin-bottom:1rem;">Books</h2><div class="media-grid">${d.books.map(renderBookCard).join('')}</div></section>`;
    }
    if (d.authors?.length) {
      html += `<section class="cb-section"><h2 class="section-title" style="margin-bottom:1rem;">Books by Author “${esc(q)}”</h2><div class="media-grid">${d.authors.map(renderBookCard).join('')}</div></section>`;
    }
    if (d.tv_shows?.length) {
      html += `<section class="cb-section"><h2 class="section-title" style="margin-bottom:1rem;">TV Shows</h2><div class="media-grid">${d.tv_shows.map((tv) => `
        <article class="glass-card" style="overflow:hidden;">
          <div class="media-poster-wrap">${tv.poster_url ? `<img src="${esc(tv.poster_url)}" alt="${esc(tv.title)}">` : `<div class="media-poster-fallback">${esc(tv.title)}</div>`}</div>
          <div class="media-card-body"><strong>${esc(tv.title)}</strong><div class="media-card-meta"><span>${esc(tv.release_year || 'TV')}</span><span>&#9733; ${esc(tv.rating || '—')}</span></div></div>
        </article>
      `).join('')}</div></section>`;
    }
    if (d.actors?.length || d.directors?.length) {
      const people = [...(d.actors || []), ...(d.directors || [])];
      html += `<section class="cb-section"><h2 class="section-title" style="margin-bottom:1rem;">Actors &amp; Directors</h2><div class="media-grid">${people.map((p) => `
        <article class="glass-card" style="overflow:hidden;">
          <div class="media-poster-wrap">${p.profile_url ? `<img src="${esc(p.profile_url)}" alt="${esc(p.name)}">` : `<div class="media-poster-fallback">${esc(p.name)}</div>`}</div>
          <div class="media-card-body">
            <strong>${esc(p.name)}</strong>
            <span style="font-size:0.78rem;color:var(--accent-blue);">${esc(p.department || 'Cinema')}</span>
            <span style="font-size:0.76rem;color:var(--text-muted);">${esc((p.known_for || []).map((k) => k.title).slice(0, 2).join(', '))}</span>
          </div>
        </article>
      `).join('')}</div></section>`;
    }

    resultsEl.innerHTML = html;
    bindCardInteractions(resultsEl, navigate);
    runSectionReveals(resultsEl);
  } catch (err) {
    resultsEl.innerHTML = `<div class="glass-panel" style="padding:2rem;">${esc(err.message)}</div>`;
  }
}

export async function renderExplorePage() {
  const root = mainEl();
  root.innerHTML = `<div class="cb-container" style="padding-top:2rem;">${renderSkeletonGrid(10)}</div>`;
  try {
    const [recRes, sciRes, techRes] = await Promise.all([
      Api.get('/recommendations'),
      Api.get('/movies', { category: 'sci-fi' }),
      Api.get('/books', { category: 'technology', limit: 10 }),
    ]);
    const rec = recRes.data;

    root.innerHTML = `
      <div class="cb-container page-enter" style="padding-top:2rem;">
        <div class="section-header">
          <div>
            <span class="badge-pill">Curated Universe</span>
            <h1 class="section-title" style="margin-top:0.4rem;">Explore Movies &amp; Books</h1>
            <p class="section-subtitle">Jump into hand-picked genres, personalized recommendations, and cross-media worlds</p>
          </div>
        </div>

        <div class="glass-panel" style="padding:1.35rem;margin-bottom:2rem;">
          <h3 style="margin-bottom:0.85rem;">Quick Genre Portals</h3>
          <div style="display:flex;flex-wrap:wrap;gap:0.55rem;">
            ${MOVIE_GENRES.slice(0, 8).map(([id, name]) => `<a href="${routeUrl('/movies?genre=' + id)}" data-link class="chip">${esc(name)} Movies</a>`).join('')}
            ${BOOK_CATEGORIES.slice(4, 12).map(([slug, label]) => `<a href="${routeUrl('/books?category=' + slug)}" data-link class="chip">${esc(label)} Books</a>`).join('')}
          </div>
        </div>

        ${(rec.movies?.length || rec.books?.length) ? `
          <section class="cb-section reveal-section">
            <h2 class="section-title" style="margin-bottom:0.4rem;">Recommended For You</h2>
            <p class="section-subtitle" style="margin-bottom:1.2rem;">${esc(rec.reasons?.movies || rec.reasons?.books || '')}</p>
            <div class="media-grid">
              ${(rec.movies || []).slice(0, 5).map(renderMovieCard).join('')}
              ${(rec.books || []).slice(0, 5).map(renderBookCard).join('')}
            </div>
          </section>
        ` : ''}

        ${sciRes.data?.items?.length ? `
          <section class="cb-section reveal-section">
            <h2 class="section-title" style="margin-bottom:1.2rem;">Sci-Fi Cinema</h2>
            <div class="media-grid">${sciRes.data.items.slice(0, 10).map(renderMovieCard).join('')}</div>
          </section>
        ` : ''}

        <section class="cb-section reveal-section">
          <h2 class="section-title" style="margin-bottom:1.2rem;">Technology &amp; Innovation Books</h2>
          <div class="media-grid">${(techRes.data?.items || []).map(renderBookCard).join('')}</div>
        </section>
      </div>
    `;
    bindCardInteractions(root, navigate);
    runSectionReveals(root);
  } catch (err) {
    root.innerHTML = `<div class="cb-container" style="padding-top:2rem;"><div class="glass-panel" style="padding:2rem;">${esc(err.message)}</div></div>`;
  }
}

export async function renderTrendingPage() {
  const root = mainEl();
  root.innerHTML = `<div class="cb-container" style="padding-top:2rem;">${renderSkeletonGrid(10)}</div>`;
  try {
    const [mRes, bRes, sRes] = await Promise.all([
      Api.get('/movies', { category: 'trending' }),
      Api.get('/books', { category: 'trending', limit: 12 }),
      Api.get('/search/suggest', { q: '' }),
    ]);

    root.innerHTML = `
      <div class="cb-container page-enter" style="padding-top:2rem;">
        <div class="section-header">
          <div>
            <span class="badge-pill badge-gold">Live Pulse</span>
            <h1 class="section-title" style="margin-top:0.4rem;">Trending Now</h1>
            <p class="section-subtitle">What CineBook readers and film lovers are discovering today</p>
          </div>
        </div>

        <div class="glass-panel" style="padding:1.2rem;margin-bottom:1.8rem;">
          <strong style="font-size:0.85rem;color:var(--text-muted);text-transform:uppercase;">Trending Searches</strong>
          <div style="display:flex;flex-wrap:wrap;gap:0.5rem;margin-top:0.65rem;">
            ${(sRes.data?.trending || []).map((t) => `<a href="${routeUrl('/search?q=' + encodeURIComponent(t.query))}" data-link class="chip">${esc(t.query)}</a>`).join('')}
          </div>
        </div>

        ${mRes.data?.configured ? `
          <section class="cb-section reveal-section">
            <h2 class="section-title" style="margin-bottom:1.1rem;">Trending Movies This Week</h2>
            <div class="media-grid">${(mRes.data.items || []).slice(0, 10).map(renderMovieCard).join('')}</div>
          </section>
        ` : renderTmdbNotice()}

        <section class="cb-section reveal-section">
          <h2 class="section-title" style="margin-bottom:1.1rem;">Trending Books Today</h2>
          <div class="media-grid">${(bRes.data?.items || []).map(renderBookCard).join('')}</div>
        </section>
      </div>
    `;
    bindCardInteractions(root, navigate);
    runSectionReveals(root);
  } catch (err) {
    root.innerHTML = `<div class="cb-container" style="padding-top:2rem;"><div class="glass-panel" style="padding:2rem;">${esc(err.message)}</div></div>`;
  }
}
