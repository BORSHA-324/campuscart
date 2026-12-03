/*
 * Favorites page: when a heart is un-ticked, remove the card from the list.
 */
(function () {
  'use strict';

  const grid = document.getElementById('favoritesGrid');
  const empty = document.getElementById('favoritesEmpty');
  if (!grid) return;

  document.addEventListener('favorite:changed', (event) => {
    if (event.detail.favorited) return;
    const card = grid.querySelector(`[data-listing-id="${event.detail.listingId}"]`);
    if (!card) return;
    card.remove();
    if (!grid.querySelector('.product-card')) {
      grid.remove();
      empty.hidden = false;
    }
  });
})();
