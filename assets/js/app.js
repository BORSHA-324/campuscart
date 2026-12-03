/*
 * CampusCart shared browser code (loaded on every page).
 * Exposes window.CampusCart with small helpers used by page scripts.
 */
(function () {
  'use strict';

  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const basePath = document.querySelector('meta[name="base-url"]')?.content || '/';

  /** Shows a toast message. type: success | error | info | warning */
  function toast(message, type = 'info') {
    const area = document.getElementById('toastArea');
    if (!area) return;
    const el = document.createElement('div');
    el.className = `toast app-toast toast-${type}`;
    el.setAttribute('role', type === 'error' ? 'alert' : 'status');
    const wrap = document.createElement('div');
    wrap.className = 'd-flex';
    const body = document.createElement('div');
    body.className = 'toast-body';
    body.textContent = message; // textContent: never interpreted as HTML
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'btn-close me-2 m-auto';
    close.setAttribute('data-bs-dismiss', 'toast');
    close.setAttribute('aria-label', 'Close');
    wrap.append(body, close);
    el.append(wrap);
    area.append(el);
    const instance = bootstrap.Toast.getOrCreateInstance(el, { delay: 4500 });
    el.addEventListener('hidden.bs.toast', () => el.remove());
    instance.show();
  }

  /**
   * fetch() wrapper for our JSON API: sends the CSRF token, parses JSON and
   * throws an Error with a friendly message when the request fails.
   */
  async function api(path, { method = 'GET', data = null, signal } = {}) {
    const options = {
      method,
      signal,
      headers: { Accept: 'application/json', 'X-CSRF-Token': csrfToken },
      credentials: 'same-origin',
    };
    if (data instanceof FormData) {
      options.body = data;
    } else if (data !== null) {
      options.headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(data);
    }

    let response;
    try {
      response = await fetch(basePath + path.replace(/^\//, ''), options);
    } catch (err) {
      if (err.name === 'AbortError') throw err;
      throw new Error('Network error. Check your connection and try again.');
    }

    let json = null;
    try {
      json = await response.json();
    } catch {
      json = null;
    }
    if (!response.ok || !json || json.ok === false) {
      const error = new Error(json?.error || `Request failed (${response.status}).`);
      error.status = response.status;
      error.data = json;
      throw error;
    }
    return json;
  }

  function loginRedirect() {
    const next = encodeURIComponent(window.location.pathname + window.location.search);
    window.location.href = `${basePath}login.php?next=${next}`;
  }

  /* ---------- Favorite (heart) buttons, anywhere on the page ---------- */
  document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-favorite]');
    if (!button) return;
    event.preventDefault();

    if (button.dataset.loggedIn !== '1') {
      loginRedirect();
      return;
    }

    const listingId = Number(button.dataset.favorite);
    const willAdd = !button.classList.contains('is-active');
    button.classList.add('is-busy');
    try {
      const result = await api('api/favorite.php', {
        method: 'POST',
        data: { listing_id: listingId, action: willAdd ? 'add' : 'remove' },
      });
      setFavoriteState(listingId, result.favorited);
      toast(result.message, 'success');
      document.dispatchEvent(
        new CustomEvent('favorite:changed', {
          detail: { listingId, favorited: result.favorited },
        }),
      );
    } catch (err) {
      if (err.status === 401) {
        loginRedirect();
        return;
      }
      toast(err.message, 'error');
    } finally {
      button.classList.remove('is-busy');
    }
  });

  /** Updates every heart button for this listing (card + details page). */
  function setFavoriteState(listingId, favorited) {
    document.querySelectorAll(`[data-favorite="${listingId}"]`).forEach((btn) => {
      btn.classList.toggle('is-active', favorited);
      btn.setAttribute('aria-pressed', favorited ? 'true' : 'false');
      const label = favorited ? 'Remove from favorites' : 'Add to favorites';
      btn.setAttribute('aria-label', label);
      btn.title = label;
      const icon = btn.querySelector('i');
      if (icon) icon.className = favorited ? 'bi bi-heart-fill' : 'bi bi-heart';
      const text = btn.querySelector('[data-favorite-text]');
      if (text) text.textContent = favorited ? 'Saved' : 'Save';
    });
  }

  /* ---------- Confirmation dialog for destructive actions ---------- */
  // <form data-confirm="Delete this listing?" data-confirm-button="Delete">
  let pendingForm = null;
  const confirmModalEl = document.getElementById('confirmModal');

  document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.dataset.confirm) return;
    if (form.dataset.confirmed === '1') return;
    event.preventDefault();
    pendingForm = form;
    if (!confirmModalEl) {
      if (window.confirm(form.dataset.confirm)) submitConfirmed(form);
      return;
    }
    confirmModalEl.querySelector('[data-confirm-message]').textContent = form.dataset.confirm;
    confirmModalEl.querySelector('[data-confirm-ok]').textContent =
      form.dataset.confirmButton || 'Confirm';
    bootstrap.Modal.getOrCreateInstance(confirmModalEl).show();
  });

  function submitConfirmed(form) {
    form.dataset.confirmed = '1';
    form.requestSubmit();
  }

  confirmModalEl?.querySelector('[data-confirm-ok]')?.addEventListener('click', () => {
    bootstrap.Modal.getOrCreateInstance(confirmModalEl).hide();
    if (pendingForm) submitConfirmed(pendingForm);
    pendingForm = null;
  });

  /* ---------- Show / hide password ---------- */
  document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-toggle-password]');
    if (!button) return;
    const input = document.getElementById(button.dataset.togglePassword);
    if (!input) return;
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    button.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
  });

  /* ---------- Prevent double submits and show a spinner ---------- */
  document.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented || !(form instanceof HTMLFormElement)) return;
    const button = form.querySelector('[data-loading-text]');
    if (!button) return;
    // Disable after the browser has collected the form data (so the button's own value is sent).
    setTimeout(() => {
      button.disabled = true;
      const spinner = document.createElement('span');
      spinner.className = 'spinner-border spinner-border-sm me-2';
      spinner.setAttribute('aria-hidden', 'true');
      button.replaceChildren(spinner, document.createTextNode(button.dataset.loadingText));
    }, 0);
  });

  /* ---------- Flash messages rendered by PHP ---------- */
  document.querySelectorAll('.toast[data-flash]').forEach((el) => {
    bootstrap.Toast.getOrCreateInstance(el, { delay: 5000 }).show();
  });

  window.CampusCart = { api, toast, basePath, loginRedirect, setFavoriteState };
})();
