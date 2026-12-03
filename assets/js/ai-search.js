/*
 * AI search page: sends the question to api/smart-search.php with fetch and
 * shows a loading state. The server always returns REAL listings.
 */
(function () {
  'use strict';

  const form = document.getElementById('aiSearchForm');
  const input = document.getElementById('aiQuery');
  const results = document.getElementById('aiResults');
  if (!form) return;

  async function search(query, page = 1) {
    const params = new URLSearchParams({ q: query });
    if (page > 1) params.set('page', String(page));

    const loading = document.createElement('div');
    loading.className = 'text-center py-5 text-muted';
    loading.innerHTML =
      '<div class="spinner-border text-primary mb-3" role="status" aria-hidden="true"></div>' +
      '<p class="mb-0">Understanding your request and searching real listings…</p>';
    results.replaceChildren(loading);
    results.setAttribute('aria-busy', 'true');

    try {
      const data = await window.CampusCart.api(`api/smart-search.php?${params.toString()}`);
      results.innerHTML = data.html; // rendered and escaped by PHP
      window.history.pushState({}, '', `${window.location.pathname}?${params.toString()}`);
    } catch (err) {
      const alert = document.createElement('div');
      alert.className = 'alert alert-warning';
      alert.textContent = err.message;
      results.replaceChildren(alert);
    } finally {
      results.removeAttribute('aria-busy');
    }
  }

  form.addEventListener('submit', (event) => {
    event.preventDefault();
    const query = input.value.trim();
    if (query.length < 2) {
      input.focus();
      return;
    }
    search(query);
  });

  document.addEventListener('click', (event) => {
    const example = event.target.closest('[data-example]');
    if (example) {
      event.preventDefault();
      input.value = example.dataset.example;
      search(example.dataset.example);
      return;
    }
    const pageLink = event.target.closest('#aiResults .pagination a[data-page]');
    if (pageLink) {
      event.preventDefault();
      if (!pageLink.closest('.disabled')) search(input.value.trim(), Number(pageLink.dataset.page));
    }
  });

  window.addEventListener('popstate', () => window.location.reload());
})();
