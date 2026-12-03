/*
 * Browse page: asynchronous search with the Fetch API.
 * Filters, sorting and pagination update the results without reloading the
 * page; the URL is updated too, so results can be bookmarked and shared.
 * Without JavaScript the form and links still work as normal page loads.
 */
(function () {
  'use strict';

  const form = document.getElementById('filterForm');
  const results = document.getElementById('results');
  const countEl = document.getElementById('resultCount');
  const errorEl = document.getElementById('searchError');
  const sortEl = document.getElementById('sort');
  if (!form || !results) return;

  let controller = null;
  let debounceTimer = null;

  function currentParams(page = 1) {
    const data = new FormData(form);
    if (sortEl) data.set('sort', sortEl.value);
    const params = new URLSearchParams();
    for (const [key, value] of data.entries()) {
      if (String(value).trim() !== '') params.set(key, value);
    }
    if (page > 1) params.set('page', String(page));
    return params;
  }

  function showSkeleton() {
    const grid = document.createElement('div');
    grid.className = 'product-grid';
    for (let i = 0; i < 8; i++) {
      const card = document.createElement('div');
      card.className = 'product-card skeleton-card';
      card.innerHTML =
        '<div class="product-media skeleton"></div><div class="product-body">' +
        '<div class="skeleton skeleton-line w-50"></div><div class="skeleton skeleton-line"></div>' +
        '<div class="skeleton skeleton-line w-25"></div></div>';
      grid.append(card);
    }
    results.replaceChildren(grid);
  }

  async function runSearch(page = 1, { push = true } = {}) {
    const params = currentParams(page);
    if (controller) controller.abort(); // cancel the previous, slower request
    controller = new AbortController();

    errorEl.hidden = true;
    results.setAttribute('aria-busy', 'true');
    showSkeleton();

    try {
      const data = await window.CampusCart.api(`api/search.php?${params.toString()}`, {
        signal: controller.signal,
      });
      // The HTML is rendered by PHP with every value escaped (same template as the page).
      results.innerHTML = data.html;
      countEl.textContent = `${data.total.toLocaleString()} item${data.total === 1 ? '' : 's'} found`;
      const query = new URLSearchParams(data.query).toString();
      const url = `${window.location.pathname}${query ? '?' + query : ''}`;
      if (push) window.history.pushState({ search: true }, '', url);
      if (page > 1) results.scrollIntoView({ behavior: 'smooth', block: 'start' });
    } catch (err) {
      if (err.name === 'AbortError') return;
      results.replaceChildren();
      errorEl.textContent = `${err.message} `;
      const retry = document.createElement('button');
      retry.type = 'button';
      retry.className = 'btn btn-sm btn-outline-danger ms-2';
      retry.textContent = 'Try again';
      retry.addEventListener('click', () => runSearch(page, { push: false }));
      errorEl.append(retry);
      errorEl.hidden = false;
    } finally {
      results.removeAttribute('aria-busy');
    }
  }

  form.addEventListener('submit', (event) => {
    event.preventDefault();
    runSearch(1);
  });

  // Selects apply immediately; typing waits 400 ms after the last key.
  form.addEventListener('change', (event) => {
    if (event.target.matches('select')) runSearch(1);
  });
  sortEl?.addEventListener('change', () => runSearch(1));
  form.addEventListener('input', (event) => {
    if (!event.target.matches('input[type="search"], input[type="number"]')) return;
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => runSearch(1), 400);
  });

  // Pagination and "clear filters" links inside the results
  document.addEventListener('click', (event) => {
    const pageLink = event.target.closest('#results .pagination a[data-page]');
    if (pageLink) {
      event.preventDefault();
      if (!pageLink.closest('.disabled')) runSearch(Number(pageLink.dataset.page));
      return;
    }
    const clear = event.target.closest('[data-clear-filters]');
    if (clear) {
      event.preventDefault();
      form.reset();
      form.querySelectorAll('input[type="hidden"]').forEach((el) => el.remove());
      form.querySelectorAll('input').forEach((el) => {
        el.value = '';
      });
      form.querySelectorAll('select').forEach((el) => {
        el.selectedIndex = 0;
      });
      if (sortEl) sortEl.value = 'newest';
      runSearch(1);
    }
  });

  // Back/forward buttons: reload the page state from the URL.
  window.addEventListener('popstate', () => window.location.reload());
})();
