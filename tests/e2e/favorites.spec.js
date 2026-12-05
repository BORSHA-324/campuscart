// Workflow 3 - Buyer searches, filters, opens a product and manages favorites.
import { test, expect } from '@playwright/test';
import { createListing, createUser, login, logout } from './helpers.js';

test.describe('Favorites', () => {
  test('Workflow 3: search, filter, open, favorite, see it in Favorites, remove it', async ({
    page,
  }) => {
    const title = `Data structures book fav ${Date.now()}`;
    await login(page, createUser('favseller'));
    await createListing(page, {
      title,
      category: 'Books and Textbooks',
      price: '350',
      images: ['product-blue.png'],
    });
    await logout(page);

    await login(page, createUser('favbuyer'));
    // 2. Search
    await page.goto('browse.php');
    await page.getByTestId('search-input').fill(title);
    await expect(page.getByTestId('result-count')).toHaveText('1 item found');
    // 3. Apply a filter
    await page.getByTestId('category-filter').selectOption({ label: 'Books and Textbooks' });
    await expect(page.getByTestId('result-count')).toHaveText('1 item found');
    // 4. Open the product
    await page.getByRole('link', { name: title }).click();
    await expect(page.getByTestId('listing-title')).toHaveText(title);
    // 5. Add to favorites
    await page.getByTestId('detail-favorite').click();
    await expect(page.getByTestId('detail-favorite')).toHaveAttribute('aria-pressed', 'true');
    await expect(page.getByText('Saved to your favorites.')).toBeVisible();
    // 6-7. Favorites page shows it
    await page.goto('favorites.php');
    const card = page.getByTestId('listing-card').filter({ hasText: title });
    await expect(card).toBeVisible();
    // 8-9. Remove it; it disappears without a reload
    await card.getByRole('button', { name: 'Remove from favorites' }).click();
    await expect(page.getByTestId('listing-card').filter({ hasText: title })).toHaveCount(0);
    await page.reload();
    await expect(page.getByTestId('favorites-empty')).toBeVisible();
  });

  test('guests are asked to log in when clicking the heart', async ({ page }) => {
    const title = `Guest heart item ${Date.now()}`;
    await login(page, createUser('guestseller'));
    await createListing(page, { title });
    await logout(page);

    await page.goto(`browse.php?q=${encodeURIComponent(title)}`);
    await page
      .getByTestId('listing-card')
      .getByRole('button', { name: 'Add to favorites' })
      .click();
    await expect(page).toHaveURL(/login\.php\?next=/);
  });

  test('a sold item cannot be added, and saving twice does not duplicate', async ({ page }) => {
    const seller = createUser('dupseller');
    const buyer = createUser('dupbuyer');
    await login(page, seller);
    const id = await createListing(page, { title: `Duplicate fav item ${Date.now()}` });
    await logout(page);

    await login(page, buyer);
    const token = async () => page.locator('meta[name="csrf-token"]').getAttribute('content');
    await page.goto(`listing.php?id=${id}`);
    const add = (t) =>
      page.request.post('api/favorite.php', {
        headers: { 'X-CSRF-Token': t },
        data: { listing_id: id, action: 'add' },
      });
    expect((await (await add(await token())).json()).message).toBe('Saved to your favorites.');
    expect((await (await add(await token())).json()).message).toBe('Already in your favorites.');
    await page.goto('favorites.php');
    await expect(page.getByTestId('listing-card')).toHaveCount(1);
    await logout(page);

    await login(page, seller);
    await page.goto(`listing.php?id=${id}`);
    await page.getByTestId('mark-sold').click();
    await page.getByTestId('confirm-ok').click();
    await logout(page);

    await login(page, buyer);
    await page.goto('favorites.php');
    await expect(page.getByTestId('listing-card')).toContainText('Sold');
    const other = createUser('dupbuyer2');
    await logout(page);
    await login(page, other);
    await page.goto(`listing.php?id=${id}`);
    const response = await add(await token());
    expect(response.status()).toBe(409);
  });
});
