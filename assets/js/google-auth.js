// "Continue with Google" on the login, sign-up and profile pages.
//
// 1. Loads Google Identity Services and lets Google draw its official button.
// 2. Google shows its account chooser in a popup and gives us an ID token
//    (the "credential") that also contains the one-time nonce from the page.
// 3. The token is sent to our server (same origin, with the CSRF token), which
//    verifies it with Google's keys. The browser never decides who is logged in.
(() => {
  const box = document.querySelector('[data-google-auth]');
  if (!box) return;

  // hl=en + locale: 'en' below: Google's documented way to choose the button language.
  const GIS_URL = 'https://accounts.google.com/gsi/client?hl=en';
  const target = box.querySelector('[data-google-button]');
  const errorBox = box.querySelector('[data-google-error]');
  const status = box.querySelector('[data-google-status]');
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const { clientId, nonce, endpoint, text, next } = box.dataset;
  let busy = false;

  function setBusy(on) {
    busy = on;
    box.classList.toggle('is-busy', on);
    status.classList.toggle('d-none', !on);
  }

  function showError(message) {
    setBusy(false);
    errorBox.textContent = message;
    errorBox.classList.remove('d-none');
  }

  async function handleCredential(response) {
    if (busy) return;
    if (!response || typeof response.credential !== 'string' || response.credential === '') {
      showError('Google sign-in was cancelled or did not finish. Please try again.');
      return;
    }
    errorBox.classList.add('d-none');
    setBusy(true);

    let data = null;
    try {
      const res = await fetch(endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-Token': csrf,
        },
        body: JSON.stringify({ credential: response.credential, next: next || '' }),
      });
      data = await res.json();
    } catch {
      showError(
        'Network problem: CampusCart could not be reached. Check your connection and try again.',
      );
      return;
    }

    // Success, or "log in with your password to connect Google": the server says where to go.
    if (data && typeof data.redirect === 'string') {
      window.location.assign(data.redirect);
      return;
    }
    showError((data && data.error) || 'Google sign-in failed. Please try again.');
  }

  function renderButton() {
    const gis = window.google?.accounts?.id;
    if (!gis) {
      showError(
        'Google sign-in could not start. Please reload the page, or use your email and password.',
      );
      return;
    }
    gis.initialize({
      client_id: clientId,
      callback: handleCredential,
      nonce, // Google copies it into the ID token; the server accepts each nonce once
      ux_mode: 'popup',
      context: text === 'signup_with' ? 'signup' : 'signin',
      auto_select: false,
      itp_support: true,
    });
    // Google's button has a fixed width in pixels (200-400): fit it to the form.
    const width = Math.max(200, Math.min(400, Math.floor(target.clientWidth || 320)));
    gis.renderButton(target, {
      type: 'standard',
      theme: 'outline',
      size: 'large',
      text: text || 'continue_with',
      shape: 'rectangular',
      logo_alignment: 'left',
      locale: 'en', // the site is in English, whatever the browser language
      width,
    });
  }

  const script = document.createElement('script');
  script.src = GIS_URL;
  script.async = true;
  script.onload = renderButton;
  script.onerror = () =>
    showError(
      'Google sign-in could not be loaded. Check your internet connection, or use your email and password.',
    );
  document.head.appendChild(script);
})();
