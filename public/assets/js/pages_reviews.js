/**
 * CineBook Community Reviews & 1-10 Rating Widget
 */ 

import { Api, routeUrl } from './api.js';
import { State } from './state.js';
import { esc, showToast } from './components.js';
import { navigate } from './router.js';

export function renderCommunitySection({ mediaType, externalId, itemTitle, community, externalReviews = [] }) {
  const cr = community?.community_rating || { average: null, count: 0, my_rating: null };
  const reviews = community?.reviews || [];
  const myReview = State.user ? reviews.find((r) => Number(r.user_id) === Number(State.user.id)) : null;

  const stars = Array.from({ length: 10 }, (_, i) => i + 1).map((n) => `
    <button type="button" class="chip ${cr.my_rating === n ? 'active' : ''}" data-rate-score="${n}">${n}</button>
  `).join('');

  return `
    <section class="cb-section reveal-section" id="community-reviews-section">
      <div class="section-header">
        <div>
          <h2 class="section-title">Ratings &amp; Community Reviews</h2>
          <p class="section-subtitle">
            ${cr.count > 0
              ? `CineBook Community Rating: <strong>&#9733; ${esc(cr.average)} / 10</strong> (${esc(cr.count)} ${cr.count === 1 ? 'rating' : 'ratings'})`
              : 'Be the first member of the CineBook community to rate and review this title.'}
          </p>
        </div>
      </div>

      <div class="glass-panel" style="padding:1.35rem;margin-bottom:1.5rem;">
        ${State.user ? `
          <div style="margin-bottom:1.1rem;">
            <label style="font-size:0.8rem;font-weight:600;color:var(--text-secondary);display:block;margin-bottom:0.45rem;">YOUR RATING (1–10)</label>
            <div style="display:flex;flex-wrap:wrap;gap:0.4rem;">${stars}</div>
          </div>
          <form id="review-submit-form" style="display:flex;flex-direction:column;gap:0.85rem;">
            <input type="hidden" name="review_id" value="${myReview ? esc(myReview.id) : ''}">
            <div class="form-field">
              <label>Review Headline</label>
              <input type="text" name="title" class="cb-input" placeholder="Sum up your thoughts..." value="${myReview ? esc(myReview.title || '') : ''}">
            </div>
            <div class="form-field">
              <label>${myReview ? 'Edit Your Review' : 'Write a Review'}</label>
              <textarea name="content" rows="3" class="cb-textarea" placeholder="Share what stood out to you (minimum 8 characters)..." required>${myReview ? esc(myReview.content) : ''}</textarea>
            </div>
            <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:0.8rem;">
              <label style="display:inline-flex;align-items:center;gap:0.45rem;font-size:0.88rem;cursor:pointer;">
                <input type="checkbox" name="spoiler_warning" ${myReview?.spoiler_warning ? 'checked' : ''}>
                Contains spoilers
              </label>
              <div style="display:flex;gap:0.6rem;">
                ${myReview ? `<button type="button" id="delete-my-review-btn" class="btn btn-danger btn-sm">Delete Review</button>` : ''}
                <button type="submit" class="btn btn-primary btn-sm">${myReview ? 'Update Review' : 'Publish Review'}</button>
              </div>
            </div>
          </form>
        ` : `
          <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:1rem;">
            <p style="margin:0;color:var(--text-secondary);">Sign in to rate <strong>${esc(itemTitle)}</strong> and publish your review.</p>
            <a href="${routeUrl('/login')}" class="btn btn-primary btn-sm" data-link>Sign In to Review</a>
          </div>
        `}
      </div>

      <div style="display:flex;flex-direction:column;gap:1rem;" id="reviews-list-wrap">
        ${reviews.map((r) => `
          <article class="glass-card" style="padding:1.15rem;">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:0.8rem;margin-bottom:0.55rem;">
              <div style="display:flex;align-items:center;gap:0.65rem;">
                <div class="avatar-circle">${esc((r.full_name || r.username || 'U').slice(0, 1).toUpperCase())}</div>
                <div>
                  <strong>${esc(r.full_name || r.username)}</strong>
                  <div style="font-size:0.76rem;color:var(--text-muted);">@${esc(r.username)} &middot; ${esc(String(r.created_at).slice(0, 10))}</div>
                </div>
              </div>
              <div style="display:flex;align-items:center;gap:0.45rem;">
                ${r.user_rating ? `<span class="badge-pill badge-gold">&#9733; ${esc(r.user_rating)}/10</span>` : ''}
                ${r.status === 'pending' ? `<span class="badge-pill badge-purple">Pending Moderation</span>` : ''}
                ${r.spoiler_warning ? `<span class="badge-pill" style="background:rgba(244,63,94,0.16);color:#fda4af;border-color:rgba(244,63,94,0.4);">Spoiler</span>` : ''}
              </div>
            </div>
            ${r.title ? `<h4 style="margin-bottom:0.35rem;">${esc(r.title)}</h4>` : ''}
            <p style="margin:0;color:var(--text-secondary);white-space:pre-line;">${esc(r.content)}</p>
          </article>
        `).join('')}

        ${externalReviews.map((er) => `
          <article class="glass-card" style="padding:1.15rem;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.5rem;">
              <strong>${esc(er.author)} <span class="badge-pill" style="margin-left:0.35rem;">TMDB Review</span></strong>
              ${er.rating ? `<span class="badge-pill badge-gold">&#9733; ${esc(er.rating)}/10</span>` : ''}
            </div>
            <p style="margin:0;color:var(--text-secondary);display:-webkit-box;-webkit-line-clamp:5;-webkit-box-orient:vertical;overflow:hidden;">${esc(er.content)}</p>
          </article>
        `).join('')}
      </div>
    </section>
  `;
}

export function bindCommunityEvents({ mediaType, externalId, itemTitle, onRefresh }) {
  document.querySelectorAll('[data-rate-score]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      if (!State.user) {
        navigate('/login');
        return;
      }
      const score = Number(btn.dataset.rateScore);
      try {
        await Api.post('/ratings', { media_type: mediaType, external_id: externalId, score });
        showToast(`Saved your ${score}/10 rating!`);
        onRefresh();
      } catch (err) {
        showToast(err.message, true);
      }
    });
  });

  const form = document.getElementById('review-submit-form');
  form?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const reviewId = form.review_id.value;
    const payload = {
      media_type: mediaType,
      external_id: externalId,
      item_title: itemTitle,
      title: form.title.value.trim(),
      content: form.content.value.trim(),
      spoiler_warning: form.spoiler_warning.checked,
    };
    try {
      if (reviewId) {
        await Api.put(`/reviews/${reviewId}`, payload);
        showToast('Your review was updated!');
      } else {
        await Api.post('/reviews', payload);
        showToast('Your review was published!');
      }
      onRefresh();
    } catch (err) {
      showToast(err.message, true);
    }
  });

  const delBtn = document.getElementById('delete-my-review-btn');
  delBtn?.addEventListener('click', async () => {
    const reviewId = form?.review_id?.value;
    if (!reviewId) return;
    try {
      await Api.del(`/reviews/${reviewId}`);
      showToast('Review deleted.');
      onRefresh();
    } catch (err) {
      showToast(err.message, true);
    }
  });
}
