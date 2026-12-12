/**
 * CineBook Role-Protected Admin Dashboard
 */

import { Api, routeUrl } from './api.js';
import { State } from './state.js';
import { esc, showToast, renderSkeletonGrid } from './components.js';

const mainEl = () => document.getElementById('app-main');
 
export async function renderAdminPage({ query }) {
  const root = mainEl();
  if (!State.user || !['admin', 'moderator'].includes(State.user.role)) {
    root.innerHTML = `
      <div class="cb-container page-enter" style="padding:4rem 1.25rem;">
        <div class="glass-panel" style="max-width:540px;margin:0 auto;padding:2.2rem;text-align:center;">
          <span class="badge-pill badge-gold">Restricted</span>
          <h2 style="margin:0.5rem 0;">Admin Access Required</h2>
          <p style="color:var(--text-secondary);margin-bottom:1.4rem;">Please sign in with an administrator account to manage CineBook.</p>
          <a href="${routeUrl('/login')}" class="btn btn-primary" data-link>Sign In</a>
        </div>
      </div>
    `;
    return;
  }

  let activeTab = query.get('tab') || 'overview';
  root.innerHTML = `<div class="cb-container" style="padding-top:2rem;">${renderSkeletonGrid(4)}</div>`;

  const renderTabs = () => `
    <div class="cb-container page-enter" style="padding-top:2rem;">
      <div class="section-header">
        <div>
          <span class="badge-pill badge-gold">Admin Control Center</span>
          <h1 class="section-title" style="margin-top:0.4rem;">CineBook Administration</h1>
        </div>
      </div>
      <div class="category-strip" id="admin-tab-strip">
        ${[
          ['overview', 'Analytics Overview'],
          ['users', 'User Management'],
          ['reviews', 'Review Moderation'],
          ['featured', 'Featured Content'],
          ['api', 'API Configuration'],
          ['settings', 'Site Settings & Inbox'],
        ].map(([id, label]) => `<button type="button" class="chip ${activeTab === id ? 'active' : ''}" data-atab="${id}">${esc(label)}</button>`).join('')}
      </div>
      <div id="admin-tab-body"></div>
    </div>
  `;

  root.innerHTML = renderTabs();

  const loadTab = async (tab) => {
    activeTab = tab;
    const body = document.getElementById('admin-tab-body');
    body.innerHTML = `<div class="glass-panel" style="padding:2rem;">Loading ${esc(tab)}...</div>`;

    try {
      if (tab === 'overview') {
        const res = await Api.get('/admin/overview');
        const { counts, recent_users, top_searches, api_status } = res.data;
        body.innerHTML = `
          <div class="dashboard-stats">
            <div class="glass-card dash-stat-card"><span class="dash-stat-value">${counts.users}</span><small>Total Users</small></div>
            <div class="glass-card dash-stat-card"><span class="dash-stat-value">${counts.reviews}</span><small>Reviews (${counts.pending_reviews} pending)</small></div>
            <div class="glass-card dash-stat-card"><span class="dash-stat-value">${counts.favorites}</span><small>Favorites</small></div>
            <div class="glass-card dash-stat-card"><span class="dash-stat-value">${counts.watchlists}</span><small>Watchlists</small></div>
            <div class="glass-card dash-stat-card"><span class="dash-stat-value">${counts.reading_lists}</span><small>Reading Lists</small></div>
            <div class="glass-card dash-stat-card"><span class="dash-stat-value">${counts.searches}</span><small>Total Searches</small></div>
          </div>

          <div class="admin-split-grid">
            <div class="glass-panel" style="padding:1.3rem;">
              <h3 style="margin-bottom:0.85rem;">System &amp; API Status</h3>
              <p style="margin:0.35rem 0;">Database Driver: <strong>${esc(api_status.db_driver.toUpperCase())}</strong></p>
              <p style="margin:0.35rem 0;">TMDB API: ${api_status.tmdb_configured ? `<span class="badge-pill badge-emerald">Connected (${esc(api_status.tmdb_key_masked)})</span>` : `<span class="badge-pill badge-gold">Not Configured</span>`}</p>
              <p style="margin:0.35rem 0;">Google Books Key: ${api_status.google_books_key_masked ? esc(api_status.google_books_key_masked) : 'Standard Free Quota'}</p>
            </div>

            <div class="glass-panel" style="padding:1.3rem;">
              <h3 style="margin-bottom:0.85rem;">Top Search Queries</h3>
              <div style="display:flex;flex-wrap:wrap;gap:0.45rem;">
                ${(top_searches || []).length ? top_searches.map((s) => `<span class="chip">${esc(s.query)} (${s.hits})</span>`).join('') : '<small style="color:var(--text-muted);">No searches logged yet.</small>'}
              </div>
            </div>
          </div>

          <div class="glass-panel" style="padding:1.3rem;margin-top:1.25rem;">
            <h3 style="margin-bottom:0.85rem;">Recent Registered Users</h3>
            <div class="cb-table-wrap">
              <table class="cb-table">
                <thead><tr><th>Username</th><th>Email</th><th>Role</th><th>Status</th><th>Joined</th></tr></thead>
                <tbody>
                  ${recent_users.map((u) => `<tr><td>${esc(u.username)}</td><td>${esc(u.email)}</td><td>${esc(u.role)}</td><td>${esc(u.status)}</td><td>${esc(String(u.created_at).slice(0, 10))}</td></tr>`).join('')}
                </tbody>
              </table>
            </div>
          </div>
        `;
      } else if (tab === 'users') {
        const res = await Api.get('/admin/users');
        body.innerHTML = `
          <div class="glass-panel" style="padding:1.35rem;">
            <div class="cb-table-wrap">
              <table class="cb-table">
                <thead><tr><th>ID</th><th>User</th><th>Email</th><th>Role</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                  ${res.data.map((u) => `
                    <tr>
                      <td>#${u.id}</td>
                      <td><strong>${esc(u.username)}</strong><br><small style="color:var(--text-muted);">${esc(u.full_name || '')}</small></td>
                      <td>${esc(u.email)}</td>
                      <td>
                        <select class="cb-select adm-u-role" data-uid="${u.id}" style="padding:0.35rem;">
                          <option value="user" ${u.role === 'user' ? 'selected' : ''}>user</option>
                          <option value="moderator" ${u.role === 'moderator' ? 'selected' : ''}>moderator</option>
                          <option value="admin" ${u.role === 'admin' ? 'selected' : ''}>admin</option>
                        </select>
                      </td>
                      <td>
                        <select class="cb-select adm-u-status" data-uid="${u.id}" style="padding:0.35rem;">
                          <option value="active" ${u.status === 'active' ? 'selected' : ''}>active</option>
                          <option value="suspended" ${u.status === 'suspended' ? 'selected' : ''}>suspended</option>
                          <option value="banned" ${u.status === 'banned' ? 'selected' : ''}>banned</option>
                        </select>
                      </td>
                      <td><button type="button" class="btn btn-primary btn-sm adm-u-save" data-uid="${u.id}">Update</button></td>
                    </tr>
                  `).join('')}
                </tbody>
              </table>
            </div>
          </div>
        `;
        body.querySelectorAll('.adm-u-save').forEach((btn) => {
          btn.addEventListener('click', async () => {
            const uid = btn.dataset.uid;
            const role = body.querySelector(`.adm-u-role[data-uid="${uid}"]`).value;
            const status = body.querySelector(`.adm-u-status[data-uid="${uid}"]`).value;
            try {
              await Api.put(`/admin/users/${uid}`, { role, status });
              showToast('User updated.');
            } catch (err) { showToast(err.message, true); }
          });
        });
      } else if (tab === 'reviews') {
        const res = await Api.get('/admin/reviews');
        body.innerHTML = `
          <div class="glass-panel" style="padding:1.35rem;">
            <div class="cb-table-wrap">
              <table class="cb-table">
                <thead><tr><th>Item</th><th>Author</th><th>Content</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                  ${res.data.length ? res.data.map((r) => `
                    <tr>
                      <td><strong>${esc(r.item_title)}</strong><br><small>${esc(r.media_type)}</small></td>
                      <td>@${esc(r.username)}</td>
                      <td style="max-width:340px;">${esc(r.content)}</td>
                      <td><span class="badge-pill">${esc(r.status)}</span></td>
                      <td style="display:flex;gap:0.35rem;">
                        <button type="button" class="btn btn-primary btn-sm" data-rev-mod="${r.id}" data-status="approved">Approve</button>
                        <button type="button" class="btn btn-outline btn-sm" data-rev-mod="${r.id}" data-status="rejected">Reject</button>
                        <button type="button" class="btn btn-danger btn-sm" data-rev-del="${r.id}">Delete</button>
                      </td>
                    </tr>
                  `).join('') : `<tr><td colspan="5" style="color:var(--text-muted);">No community reviews submitted yet.</td></tr>`}
                </tbody>
              </table>
            </div>
          </div>
        `;
        body.querySelectorAll('[data-rev-mod]').forEach((btn) => {
          btn.addEventListener('click', async () => {
            await Api.put(`/admin/reviews/${btn.dataset.revMod}`, { status: btn.dataset.status });
            showToast('Review status updated.');
            loadTab('reviews');
          });
        });
        body.querySelectorAll('[data-rev-del]').forEach((btn) => {
          btn.addEventListener('click', async () => {
            await Api.del(`/admin/reviews/${btn.dataset.revDel}`);
            showToast('Review deleted.');
            loadTab('reviews');
          });
        });
      } else if (tab === 'featured') {
        const res = await Api.get('/admin/featured');
        body.innerHTML = `
          <div class="glass-panel" style="padding:1.35rem;margin-bottom:1.25rem;">
            <h3 style="margin-bottom:0.85rem;">Add Featured Movie or Book to Homepage Hero</h3>
            <form id="adm-featured-form" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:0.8rem;">
              <div class="form-field"><label>Type</label><select name="media_type" class="cb-select"><option value="movie">Movie (TMDB ID)</option><option value="book">Book (gb_/ol_ ID)</option></select></div>
              <div class="form-field"><label>External ID</label><input type="text" name="external_id" class="cb-input" placeholder="e.g. 157336 or gb_..." required></div>
              <div class="form-field"><label>Title</label><input type="text" name="title" class="cb-input" required></div>
              <div class="form-field"><label>Badge</label><input type="text" name="badge" class="cb-input" value="Editor's Pick"></div>
              <div class="form-field"><label>Poster URL</label><input type="url" name="poster_url" class="cb-input"></div>
              <div class="form-field"><label>Backdrop URL</label><input type="url" name="backdrop_url" class="cb-input"></div>
              <div class="form-field" style="grid-column:1/-1;"><label>Description</label><textarea name="description" rows="2" class="cb-textarea"></textarea></div>
              <button type="submit" class="btn btn-primary btn-sm" style="justify-self:start;">Save Featured Item</button>
            </form>
          </div>
          <div class="glass-panel" style="padding:1.35rem;">
            <div class="cb-table-wrap">
              <table class="cb-table">
                <thead><tr><th>Type</th><th>ID</th><th>Title</th><th>Badge</th><th>Action</th></tr></thead>
                <tbody>
                  ${res.data.length ? res.data.map((f) => `
                    <tr><td>${esc(f.media_type)}</td><td>${esc(f.external_id)}</td><td>${esc(f.title)}</td><td>${esc(f.badge)}</td><td><button type="button" class="btn btn-danger btn-sm" data-del-feat="${f.id}">Remove</button></td></tr>
                  `).join('') : `<tr><td colspan="5" style="color:var(--text-muted);">No custom featured entries (Homepage Hero auto-curates from live TMDB &amp; Books APIs).</td></tr>`}
                </tbody>
              </table>
            </div>
          </div>
        `;
        document.getElementById('adm-featured-form').addEventListener('submit', async (e) => {
          e.preventDefault();
          const f = e.target;
          try {
            await Api.post('/admin/featured', {
              media_type: f.media_type.value,
              external_id: f.external_id.value.trim(),
              title: f.title.value.trim(),
              badge: f.badge.value.trim(),
              poster_url: f.poster_url.value.trim(),
              backdrop_url: f.backdrop_url.value.trim(),
              description: f.description.value.trim(),
            });
            showToast('Featured item saved!');
            loadTab('featured');
          } catch (err) { showToast(err.message, true); }
        });
        body.querySelectorAll('[data-del-feat]').forEach((btn) => {
          btn.addEventListener('click', async () => {
            await Api.del(`/admin/featured/${btn.dataset.delFeat}`);
            loadTab('featured');
          });
        });
      } else if (tab === 'api') {
        const res = await Api.get('/admin/settings');
        const s = res.data;
        body.innerHTML = `
          <div class="glass-panel" style="padding:1.5rem;max-width:680px;">
            <h3 style="margin-bottom:0.4rem;">API Credentials &amp; Cache</h3>
            <p style="color:var(--text-secondary);font-size:0.9rem;margin-bottom:1.25rem;">Keys saved here are encrypted with AES-256-CBC on the server and never exposed to client browsers.</p>
            <form id="adm-api-form" style="display:flex;flex-direction:column;gap:1rem;">
              <div class="form-field">
                <label>TMDB v3 API Key ${s.tmdb_configured ? `(Current: ${esc(s.tmdb_key_masked)})` : '(Not set)'}</label>
                <input type="password" name="tmdb_api_key" class="cb-input" placeholder="Paste new TMDB v3 API key to update...">
              </div>
              <div class="form-field">
                <label>Google Books API Key (Optional) ${s.google_books_key_configured ? `(Current: ${esc(s.google_books_key_masked)})` : ''}</label>
                <input type="password" name="google_books_api_key" class="cb-input" placeholder="Optional Google Books API key...">
              </div>
              <div style="display:flex;gap:0.75rem;">
                <button type="submit" class="btn btn-primary btn-sm">Save API Keys</button>
                <button type="button" id="adm-clear-cache" class="btn btn-outline btn-sm">Clear API Cache</button>
              </div>
            </form>
          </div>
        `;
        document.getElementById('adm-api-form').addEventListener('submit', async (e) => {
          e.preventDefault();
          const f = e.target;
          try {
            await Api.put('/admin/settings', {
              tmdb_api_key: f.tmdb_api_key.value.trim(),
              google_books_api_key: f.google_books_api_key.value.trim(),
            });
            showToast('API configuration saved & cache refreshed!');
            loadTab('api');
          } catch (err) { showToast(err.message, true); }
        });
        document.getElementById('adm-clear-cache').addEventListener('click', async () => {
          const r = await Api.post('/admin/cache/clear');
          showToast(r.message);
        });
      } else if (tab === 'settings') {
        const [setRes, msgRes] = await Promise.all([Api.get('/admin/settings'), Api.get('/admin/messages')]);
        const s = setRes.data;
        body.innerHTML = `
          <div class="admin-split-grid">
            <div class="glass-panel" style="padding:1.4rem;">
              <h3 style="margin-bottom:1rem;">Site Settings</h3>
              <form id="adm-site-form" style="display:flex;flex-direction:column;gap:0.9rem;">
                <div class="form-field"><label>Site Name</label><input type="text" name="site_name" class="cb-input" value="${esc(s.site_name)}"></div>
                <div class="form-field"><label>Tagline</label><input type="text" name="site_tagline" class="cb-input" value="${esc(s.site_tagline)}"></div>
                <div class="form-field"><label>Hero Autoplay (ms)</label><input type="number" name="hero_autoplay_ms" class="cb-input" value="${esc(s.hero_autoplay_ms)}"></div>
                <div class="form-field"><label>Contact Email</label><input type="email" name="contact_email" class="cb-input" value="${esc(s.contact_email)}"></div>
                <label style="display:flex;gap:0.5rem;"><input type="checkbox" name="enable_registration" ${s.enable_registration ? 'checked' : ''}> Enable New Registrations</label>
                <label style="display:flex;gap:0.5rem;"><input type="checkbox" name="enable_reviews_moderation" ${s.enable_reviews_moderation ? 'checked' : ''}> Require Review Moderation Before Publish</label>
                <button type="submit" class="btn btn-primary btn-sm" style="align-self:start;">Save Site Settings</button>
              </form>
            </div>

            <div class="glass-panel" style="padding:1.4rem;">
              <h3 style="margin-bottom:1rem;">Contact Inbox</h3>
              <div style="display:flex;flex-direction:column;gap:0.75rem;">
                ${msgRes.data.length ? msgRes.data.map((m) => `
                  <div class="glass-card" style="padding:0.85rem;">
                    <div style="display:flex;justify-content:space-between;align-items:center;">
                      <strong>${esc(m.subject)}</strong>
                      <span class="badge-pill">${esc(m.status)}</span>
                    </div>
                    <small style="color:var(--text-muted);">${esc(m.name)} (${esc(m.email)})</small>
                    <p style="font-size:0.86rem;margin:0.45rem 0;">${esc(m.message)}</p>
                    ${m.status !== 'resolved' ? `<button type="button" class="btn btn-outline btn-sm" data-resolve-msg="${m.id}">Mark Resolved</button>` : ''}
                  </div>
                `).join('') : `<p style="color:var(--text-muted);">No contact messages yet.</p>`}
              </div>
            </div>
          </div>
        `;
        document.getElementById('adm-site-form').addEventListener('submit', async (e) => {
          e.preventDefault();
          const f = e.target;
          await Api.put('/admin/settings', {
            site_name: f.site_name.value,
            site_tagline: f.site_tagline.value,
            hero_autoplay_ms: Number(f.hero_autoplay_ms.value),
            contact_email: f.contact_email.value,
            enable_registration: f.enable_registration.checked,
            enable_reviews_moderation: f.enable_reviews_moderation.checked,
          });
          showToast('Site settings saved!');
        });
        body.querySelectorAll('[data-resolve-msg]').forEach((btn) => {
          btn.addEventListener('click', async () => {
            await Api.put(`/admin/messages/${btn.dataset.resolveMsg}`, { status: 'resolved' });
            loadTab('settings');
          });
        });
      }
    } catch (err) {
      body.innerHTML = `<div class="glass-panel" style="padding:1.5rem;">${esc(err.message)}</div>`;
    }
  };

  document.querySelectorAll('[data-atab]').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('[data-atab]').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      loadTab(btn.dataset.atab);
    });
  });

  await loadTab(activeTab);
}
