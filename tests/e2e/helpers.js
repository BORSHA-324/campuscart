// Shared helpers for the CampusCart Playwright tests.
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import { expect } from '@playwright/test';

const here = path.dirname(fileURLToPath(import.meta.url));
export const fixturesDir = path.join(here, '..', 'fixtures');
const php =
  process.env.PHP_BINARY || (process.platform === 'win32' ? 'C:\\xampp\\php\\php.exe' : 'php');

/** Runs tests/e2e/fixtures.php and returns its output (parsed as JSON when possible). */
export function fixture(...args) {
  const out = execFileSync(php, [path.join(here, 'fixtures.php'), ...args], { encoding: 'utf8' });
  try {
    return JSON.parse(out);
  } catch {
    return out.trim();
  }
}

/** Creates a test account directly in the database (fast, no sign-up rate limit). */
export function createUser(label, { admin = false } = {}) {
  return fixture('user', label, ...(admin ? ['--admin'] : []));
}

export function uniqueEmail(label) {
  return `${label}-${Date.now()}-${Math.floor(Math.random() * 1e6)}@e2e.test`;
}

export async function login(page, user) {
  await page.goto('login.php');
  await page.getByLabel('Email').fill(user.email);
  await page.getByLabel('Password', { exact: true }).fill(user.password);
  await page.getByRole('button', { name: 'Log in' }).click();
  await expect(page.getByTestId('user-menu')).toBeVisible();
}

export async function logout(page) {
  // The admin area has its own layout, so always log out from the public site.
  if (!(await page.getByTestId('user-menu').isVisible())) await page.goto('./');
  await page.getByTestId('user-menu').click();
  await page.getByTestId('logout').click();
  await expect(page.getByRole('link', { name: 'Log in' })).toBeVisible();
}

/** Fills and submits the "Sell an item" form; returns the new listing id. */
export async function createListing(
  page,
  {
    title,
    price = '750',
    category = 'Calculators',
    condition = 'Good',
    description,
    images = [],
    phone,
  },
) {
  await page.goto('sell.php');
  await page.getByLabel('Title').fill(title);
  await page.getByLabel('Category').selectOption({ label: category });
  await page.getByLabel('Condition').selectOption({ label: condition });
  await page
    .getByLabel('Description')
    .fill(description || `${title}. Works well, used for one semester, no damage.`);
  await page.getByLabel(/^Price/).fill(price);
  if (phone !== undefined) await page.getByTestId('contact-phone').fill(phone);
  if (images.length) {
    await page
      .getByTestId('image-input')
      .setInputFiles(images.map((f) => path.join(fixturesDir, f)));
  }
  await page.getByTestId('listing-submit').click();
  await expect(page).toHaveURL(/listing\.php\?id=\d+/);
  return Number(new URL(page.url()).searchParams.get('id'));
}

/** Clicks a confirm-dialog button and approves it in the CampusCart modal. */
export async function confirmAction(page, trigger) {
  await trigger.click();
  await page.getByTestId('confirm-ok').click();
}
