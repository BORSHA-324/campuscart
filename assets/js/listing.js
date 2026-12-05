/*
 * Listing details page: photo gallery, "Message Seller" and the report form.
 */
(function () {
  'use strict';

  /* ---------- Gallery ---------- */
  const mainImage = document.getElementById('galleryImage');
  document.querySelectorAll('[data-gallery-src]').forEach((thumb) => {
    thumb.addEventListener('click', () => {
      mainImage.src = thumb.dataset.gallerySrc;
      document
        .querySelectorAll('.gallery-thumb')
        .forEach((t) => t.classList.toggle('is-active', t === thumb));
    });
  });

  /* ---------- Message Seller: start (or reopen) the private chat ---------- */
  const startChat = document.querySelector('[data-start-chat]');
  startChat?.addEventListener('click', async () => {
    startChat.disabled = true;
    try {
      const result = await window.CampusCart.api('api/conversation-start.php', {
        method: 'POST',
        data: { listing_id: Number(startChat.dataset.startChat) },
      });
      window.location.href = result.url;
    } catch (err) {
      if (err.status === 401) {
        window.CampusCart.loginRedirect();
        return;
      }
      window.CampusCart.toast(err.message, 'error');
      startChat.disabled = false;
    }
  });

  /* ---------- Report a listing ---------- */
  const form = document.getElementById('reportForm');
  if (!form) return;
  const errorEl = document.getElementById('reportError');
  const submit = form.querySelector('[type="submit"]');

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const choice = form.querySelector('input[name="reason_choice"]:checked');
    const details = document.getElementById('reportDetails').value.trim();
    if (!choice) {
      errorEl.textContent = 'Please choose what is wrong with this listing.';
      return;
    }
    const reason = details ? `${choice.value}: ${details}` : choice.value;
    errorEl.textContent = '';
    submit.disabled = true;

    try {
      const result = await window.CampusCart.api('api/report.php', {
        method: 'POST',
        data: { listing_id: Number(form.dataset.listingId), reason },
      });
      bootstrap.Modal.getOrCreateInstance(document.getElementById('reportModal')).hide();
      window.CampusCart.toast(result.message, 'success');
      const opener = document.querySelector('[data-testid="report-open"]');
      if (opener) {
        const note = document.createElement('p');
        note.className = 'small text-muted mb-0';
        note.dataset.testid = 'already-reported';
        note.textContent = 'You reported this listing. Thank you, an administrator will review it.';
        opener.replaceWith(note);
      }
    } catch (err) {
      errorEl.textContent = err.message;
      submit.disabled = false;
    }
  });
})();
