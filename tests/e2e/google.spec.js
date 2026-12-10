// "Continue with Google" in the browser, with Google replaced by a stand-in:
// - Playwright answers the request for Google's script (accounts.google.com/gsi/client)
//   with a tiny fake that draws a button and hands back a token we choose.
// - The token is signed by `fixtures.php google-token` with a throw-away key that
//   `fixtures.php google-setup` installed as the site's cached "Google key".
// The server still does all of its real checks (signature, audience, expiry, nonce,
// verified email). No Google account or internet connection is used.
//
// These tests need GOOGLE_CLIENT_ID in .env (any Client ID ending in
// .apps.googleusercontent.com); without it the Google button is hidden and they skip.
import { test, expect } from '@playwright/test';
import { createUser, fixture, login, logout, uniqueEmail } from './helpers.js';

const FAKE_GIS = `
  globalThis.google = { accounts: { id: {
    initialize(config) { globalThis.__gsi = config; },
    renderButton(element, options) {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'btn btn-outline-secondary w-100';
      button.textContent = 'Continue with Google';
      button.setAttribute('data-testid', 'fake-google-button');
      button.setAttribute('data-text', options.text);
      button.addEventListener('click', () => globalThis.__gsi.callback({ credential: globalThis.__nextCredential, select_by: 'btn' }));
      element.appendChild(button);
    },
  } } };
`;

let configured = false;

test.beforeAll(() => {
  configured = fixture('google-setup').configured === true;
});

test.beforeEach(async ({ page }) => {
  test.skip(
    !configured,
    'GOOGLE_CLIENT_ID is not set in .env, so Continue with Google is switched off.',
  );
  await page.route('https://accounts.google.com/gsi/client**', (route) =>
    route.fulfill({ contentType: 'text/javascript', body: FAKE_GIS }),
  );
});

/** Clicks the (fake) Google button; Google "returns" a token with these claims and the page's nonce. */
async function continueWithGoogle(page, claims, { nonce } = {}) {
  const button = page.getByTestId('fake-google-button');
  await expect(button).toBeVisible();
  const pageNonce = await page.evaluate(() => globalThis.__gsi.nonce);
  const payload = { name: 'E2E Google Student', ...claims, nonce: nonce ?? pageNonce };
  const token = fixture('google-token', Buffer.from(JSON.stringify(payload)).toString('base64'));
  await page.evaluate((credential) => {
    globalThis.__nextCredential = credential;
  }, token);
  await button.click();
}

function googleId() {
  return `${Date.now()}${Math.floor(Math.random() * 1e6)}`;
}

test.describe('Continue with Google', () => {
  test('login and sign-up pages show the Google option above the unchanged forms', async ({
    page,
  }) => {
    await page.goto('login.php');
    await expect(page.getByTestId('fake-google-button')).toHaveAttribute(
      'data-text',
      'continue_with',
    );
    await expect(page.getByRole('separator', { name: 'or' })).toBeVisible();
    await expect(page.getByLabel('Email')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Log in' })).toBeVisible();
    expect(await page.evaluate(() => globalThis.__gsi.client_id)).toMatch(
      /\.apps\.googleusercontent\.com$/,
    );

    await page.goto('signup.php');
    await expect(page.getByTestId('fake-google-button')).toHaveAttribute(
      'data-text',
      'continue_with',
    );
    await expect(page.getByLabel('Full name')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Create account' })).toBeVisible();

    // Small screens: the Google button and the divider still fit the card.
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto('login.php');
    const box = await page.getByTestId('google-auth').boundingBox();
    expect(box.width).toBeLessThanOrEqual(375);
    await page.screenshot({ path: 'test-results/screenshots/google-login-mobile.png' });
  });

  test('a new Google account is created, logged in and can set a password', async ({ page }) => {
    const email = uniqueEmail('googlenew');
    await page.goto('signup.php');
    await continueWithGoogle(page, { sub: googleId(), email, name: 'Tahmid Google' });

    await expect(page).toHaveURL(/campuscart\/(index\.php)?$/);
    await expect(
      page.getByText('Welcome to CampusCart, Tahmid Google! Your account is ready.'),
    ).toBeVisible();
    await expect(page.getByTestId('user-menu')).toContainText('Tahmid Google');

    // No password yet: the profile offers "Set a password" instead of "Change password".
    await page.goto('profile.php');
    await expect(page.getByTestId('google-settings')).toContainText(
      'Your Google account is connected',
    );
    await expect(page.getByText('To disconnect Google, first set a password')).toBeVisible();
    await page.getByLabel('New password', { exact: true }).fill('Google-pass-1');
    await page.getByLabel('Confirm new password').fill('Google-pass-1');
    await page.getByRole('button', { name: 'Set password' }).click();
    await expect(page.getByText('Your password was set.')).toBeVisible();

    // Now both ways of logging in work.
    await logout(page);
    await login(page, { email, password: 'Google-pass-1' });
  });

  test('an existing Google account logs in again, and the page it came from is kept', async ({
    page,
  }) => {
    const email = uniqueEmail('googleagain');
    const sub = googleId();
    await page.goto('login.php');
    await continueWithGoogle(page, { sub, email });
    await expect(page.getByTestId('user-menu')).toBeVisible();
    await logout(page);

    await page.goto('my-listings.php');
    await expect(page).toHaveURL(/login\.php\?next=/);
    await continueWithGoogle(page, { sub, email });
    await expect(page).toHaveURL(/my-listings\.php/);
    await expect(page.getByText('Welcome back, E2E Google Student!')).toBeVisible();
  });

  test('an email that already has an account is connected only after the password login', async ({
    page,
  }) => {
    const user = createUser('googlelink');
    const sub = googleId();

    await page.goto('login.php');
    await continueWithGoogle(page, { sub, email: user.email });

    // Not logged in: asked to prove ownership with the password first.
    await expect(page).toHaveURL(/login\.php/);
    await expect(page.getByTestId('google-link-pending')).toContainText(user.email);
    await expect(page.getByText('An account with this email already exists.')).toBeVisible();
    await expect(page.getByTestId('user-menu')).toHaveCount(0);
    await expect(page.getByLabel('Email')).toHaveValue(user.email);

    await page.getByLabel('Password', { exact: true }).fill(user.password);
    await page.getByRole('button', { name: 'Log in' }).click();
    await expect(page.getByText('Your Google account is now connected.')).toBeVisible();
    await logout(page);

    // From now on Google logs in to the same account (no duplicate user).
    await page.goto('login.php');
    await continueWithGoogle(page, { sub, email: user.email });
    await expect(page.getByTestId('user-menu')).toContainText(user.name);
  });

  test('the connect offer can be cancelled', async ({ page }) => {
    const user = createUser('googlecancel');
    await page.goto('login.php');
    await continueWithGoogle(page, { sub: googleId(), email: user.email });
    await expect(page.getByTestId('google-link-pending')).toBeVisible();

    await page.getByRole('button', { name: "Don't connect Google" }).click();
    await expect(page.getByTestId('google-link-pending')).toHaveCount(0);
    await expect(page.getByTestId('fake-google-button')).toBeVisible();
  });

  test('connect and disconnect Google on the profile page', async ({ page }) => {
    const user = createUser('googleprofile');
    await login(page, user);
    await page.goto('profile.php');
    // The Google email may differ from the CampusCart email.
    await continueWithGoogle(page, { sub: googleId(), email: uniqueEmail('googlepersonal') });
    await expect(page.getByText('Your Google account is now connected.')).toBeVisible();
    await expect(page.getByTestId('google-settings')).toContainText(
      'Your Google account is connected',
    );

    await page.getByRole('button', { name: 'Disconnect Google' }).click();
    await expect(page.getByText('Google was disconnected.')).toBeVisible();
    await expect(page.getByTestId('fake-google-button')).toBeVisible();
  });

  test('clear errors for rejected sign-ins, and nobody is logged in', async ({ page }) => {
    await page.goto('login.php');
    const error = page.getByTestId('google-error');

    await continueWithGoogle(page, {
      sub: googleId(),
      email: uniqueEmail('unverified'),
      email_verified: false,
    });
    await expect(error).toContainText('Your Google email address is not verified');

    await page.reload();
    await continueWithGoogle(page, {
      sub: googleId(),
      email: uniqueEmail('audience'),
      aud: '999-another-site.apps.googleusercontent.com',
    });
    await expect(error).toContainText('was not issued for CampusCart');

    await page.reload();
    const now = Math.floor(Date.now() / 1000);
    await continueWithGoogle(page, {
      sub: googleId(),
      email: uniqueEmail('expired'),
      iat: now - 7200,
      exp: now - 3600,
    });
    await expect(error).toContainText('Your Google sign-in expired');

    await page.reload();
    await continueWithGoogle(
      page,
      { sub: googleId(), email: uniqueEmail('nonce') },
      { nonce: 'not-from-this-page' },
    );
    await expect(error).toContainText('expired or was already used');

    await page.reload();
    await page.evaluate(() => globalThis.__gsi.callback({ credential: '' }));
    await expect(error).toContainText('cancelled or did not finish');

    await expect(page.getByTestId('user-menu')).toHaveCount(0);
  });

  test('administrators cannot use Google, and Google cannot create an administrator', async ({
    page,
  }) => {
    const admin = createUser('googleadmin', { admin: true });
    await page.goto('login.php');
    await continueWithGoogle(page, { sub: googleId(), email: admin.email });
    await expect(page.getByTestId('google-error')).toContainText(
      'Administrators must log in with their email and password',
    );
    await expect(page.getByTestId('user-menu')).toHaveCount(0);

    // A brand-new Google account is a normal student: the admin area is closed.
    await page.reload();
    await continueWithGoogle(page, {
      sub: googleId(),
      email: uniqueEmail('googlenotadmin'),
      role: 'admin',
    });
    await expect(page.getByTestId('user-menu')).toBeVisible();
    const response = await page.goto('admin/index.php');
    expect(response.status()).toBe(403);

    // An admin's profile has no Google button.
    await logout(page);
    await login(page, admin);
    await page.goto('profile.php');
    await expect(page.getByTestId('google-settings')).toContainText(
      'not available for administrator accounts',
    );
    await expect(page.getByTestId('fake-google-button')).toHaveCount(0);
  });

  test('network problems are explained', async ({ page }) => {
    // Google's script cannot be loaded (offline, blocked by a firewall, ...).
    await page.unroute('https://accounts.google.com/gsi/client**');
    await page.route('https://accounts.google.com/gsi/client**', (route) => route.abort());
    await page.goto('login.php');
    await expect(page.getByTestId('google-error')).toContainText(
      'Google sign-in could not be loaded',
    );
    await expect(page.getByRole('button', { name: 'Log in' })).toBeEnabled();

    // CampusCart cannot be reached after choosing the account.
    await page.unroute('https://accounts.google.com/gsi/client**');
    await page.route('https://accounts.google.com/gsi/client**', (route) =>
      route.fulfill({ contentType: 'text/javascript', body: FAKE_GIS }),
    );
    await page.goto('login.php');
    await page.route('**/api/google-login.php', (route) => route.abort());
    await continueWithGoogle(page, { sub: googleId(), email: uniqueEmail('offline') });
    await expect(page.getByTestId('google-error')).toContainText('Network problem');
  });

  test('the Google endpoint refuses requests without the CSRF token', async ({ request }) => {
    const response = await request.post('api/google-login.php', { data: { credential: 'x.y.z' } });
    expect(response.status()).toBe(403);
    expect((await response.json()).ok).toBe(false);
  });
});
