// Workflow 2 - Seller creates a listing, plus edit, sold policy and ownership protection.
import { test, expect } from '@playwright/test';
import { confirmAction, createListing, createUser, fixturesDir, login, logout } from './helpers.js';
import path from 'node:path';

test.describe('Listings', () => {
  test('Workflow 2: seller creates a listing with photos and it appears in the marketplace', async ({
    page,
  }) => {
    const seller = createUser('seller');
    const title = `Casio fx-991EX workflow ${Date.now()}`;

    await login(page, seller);
    await page.getByTestId('nav-sell').click();
    await page.getByLabel('Title').fill(title);
    await page.getByLabel('Category').selectOption({ label: 'Calculators' });
    await page.getByLabel('Condition').selectOption({ label: 'Like New' });
    await page.getByLabel(/^Price/).fill('1200');
    await page
      .getByLabel('Description')
      .fill(
        'Scientific calculator used for two semesters. All buttons work and the cover is included.',
      );
    await page
      .getByTestId('image-input')
      .setInputFiles([
        path.join(fixturesDir, 'product-blue.png'),
        path.join(fixturesDir, 'product-green.png'),
      ]);
    await expect(page.locator('#newPreviews img')).toHaveCount(2);

    // Link a course through the AJAX course picker
    await page.getByTestId('course-search').fill('CSE101');
    await page.locator('#courseResults button').first().click();
    await expect(page.getByTestId('selected-courses')).toContainText('CSE101');

    await page.getByTestId('listing-submit').click();

    // Saved: details page shows everything that was entered
    await expect(page.getByText('Your listing is live!')).toBeVisible();
    await expect(page.getByTestId('listing-title')).toHaveText(title);
    await expect(page.getByTestId('listing-price')).toContainText('1,200');
    await expect(page.locator('.gallery-thumb')).toHaveCount(2);
    await expect(page.getByRole('link', { name: /CSE101/ })).toBeVisible();
    await page.screenshot({
      path: 'test-results/screenshots/workflow2-listing.png',
      fullPage: true,
    });

    // Appears in the marketplace search
    await page.goto(`browse.php?q=${encodeURIComponent(title)}`);
    await expect(page.getByTestId('listing-card').filter({ hasText: title })).toBeVisible();
  });

  test('invalid listing data and fake image files are rejected', async ({ page }) => {
    await login(page, createUser('badinput'));
    await page.goto('sell.php');
    await page.getByLabel('Title').fill('abc');
    await page.getByLabel(/^Price/).fill('-5');
    await page.getByTestId('image-input').setInputFiles(path.join(fixturesDir, 'not-an-image.jpg'));
    await page.getByTestId('listing-submit').click();

    await expect(page.getByTestId('form-errors')).toBeVisible();
    await expect(page.getByText('Title must be between 5 and 150 characters.')).toBeVisible();
    await expect(page.getByText('Please choose a category.')).toBeVisible();
    await expect(page.getByText(/Enter a price from 0/)).toBeVisible();
    await expect(page.getByTestId('image-error')).toContainText('is not a real image file');

    // An image with PHP code hidden inside is rejected too
    await page.getByLabel('Title').fill('Polyglot upload attempt');
    await page.getByLabel('Category').selectOption({ label: 'Calculators' });
    await page.getByLabel('Condition').selectOption({ label: 'Good' });
    await page.getByLabel(/^Price/).fill('10');
    await page
      .getByLabel('Description')
      .fill('This photo secretly contains PHP code and must be refused.');
    await page.getByTestId('image-input').setInputFiles(path.join(fixturesDir, 'polyglot.png'));
    await page.getByTestId('listing-submit').click();
    await expect(page.getByTestId('image-error')).toContainText('contains code');
  });

  test('seller edits, marks sold, and the sold policy is enforced', async ({ page }) => {
    const seller = createUser('soldflow');
    await login(page, seller);
    const id = await createListing(page, {
      title: `Lab coat sold flow ${Date.now()}`,
      category: 'Lab Equipment',
      images: ['product-blue.png'],
    });

    await page.getByTestId('edit-listing').click();
    await page.getByLabel(/^Price/).fill('450');
    await page.getByTestId('listing-submit').click();
    await expect(page.getByText('Your changes were saved.')).toBeVisible();
    await expect(page.getByTestId('listing-price')).toContainText('450');

    await confirmAction(page, page.getByTestId('mark-sold'));
    await expect(page.getByTestId('sold-notice')).toBeVisible();
    await expect(page.getByTestId('edit-listing')).toHaveCount(0);

    // Editing a sold listing by URL is refused
    await page.goto(`edit-listing.php?id=${id}`);
    await expect(page).toHaveURL(/my-listings\.php/);
    await expect(page.getByText('Sold listings cannot be edited.')).toBeVisible();

    // Buyers can no longer contact or save it
    await logout(page);
    await login(page, createUser('buyersold'));
    await page.goto(`listing.php?id=${id}`);
    await expect(page.getByTestId('contact-seller')).toHaveCount(0);
    await expect(page.getByTestId('detail-favorite')).toHaveCount(0);
  });

  test("another user cannot edit or delete someone else's listing", async ({ page, request }) => {
    const owner = createUser('owner');
    await login(page, owner);
    const title = `Owner only item ${Date.now()}`;
    const id = await createListing(page, { title });
    await logout(page);

    await login(page, createUser('intruder'));
    const response = await page.goto(`edit-listing.php?id=${id}`);
    expect(response.status()).toBe(404);

    // A forged delete request with a valid CSRF token for the intruder's own session
    const token = await page.locator('meta[name="csrf-token"]').getAttribute('content');
    const forged = await page.request.post('listing-action.php', {
      form: { csrf_token: token, listing_id: String(id), action: 'delete' },
    });
    expect(forged.ok()).toBeTruthy();
    await page.goto(`listing.php?id=${id}`);
    await expect(page.getByTestId('listing-title')).toHaveText(title);

    // Without a CSRF token the request is refused outright
    const noToken = await request.post('listing-action.php', {
      form: { listing_id: String(id), action: 'delete' },
    });
    expect(noToken.status()).toBe(403);
  });

  test('seller deletes their own listing from My listings', async ({ page }) => {
    await login(page, createUser('deleter'));
    const title = `Delete me ${Date.now()}`;
    await createListing(page, { title, images: ['product-green.png'] });
    await page.goto('my-listings.php');
    const row = page.getByTestId('my-listing-row').filter({ hasText: title });
    await confirmAction(page, row.getByTestId('row-delete'));
    await expect(page.getByText('Listing deleted.')).toBeVisible();
    await expect(page.getByTestId('my-listing-row').filter({ hasText: title })).toHaveCount(0);
  });
});
