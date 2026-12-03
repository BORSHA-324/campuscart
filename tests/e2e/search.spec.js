// Search, filters, sorting and pagination on the browse page (AJAX).
import { test, expect } from '@playwright/test';
import { createUser, fixture } from './helpers.js';

test.describe('Search and filters', () => {
  // Letters only, so number keywords like "12" can never match the tag itself.
  const tag =
    'zqsearch' +
    Array.from({ length: 8 }, () => String.fromCharCode(97 + Math.floor(Math.random() * 26))).join(
      '',
    );

  test.beforeAll(() => {
    const seller = createUser('searchseller');
    // 15 listings priced 50, 100, ... 750 so there are two pages of 12
    fixture('listings', seller.email, '15', tag);
  });

  test('keyword search updates results without reloading and keeps a shareable URL', async ({
    page,
  }) => {
    await page.goto('browse.php');
    let reloaded = false;
    page.on('load', () => (reloaded = true));

    await page.getByTestId('search-input').fill(tag);
    await expect(page.getByTestId('result-count')).toHaveText('15 items found');
    await expect(page).toHaveURL(new RegExp(`q=${tag}`));
    expect(reloaded).toBe(false);

    await page.getByTestId('search-input').fill(`${tag} item 12`);
    await expect(page.getByTestId('result-count')).toHaveText('1 item found');
    await expect(page.getByTestId('listing-card')).toContainText(`${tag} notes item 12`);
  });

  test('empty state and clearing filters', async ({ page }) => {
    await page.goto(`browse.php?q=${tag}-does-not-exist`);
    await expect(page.getByTestId('empty-results')).toBeVisible();
    await page
      .getByTestId('empty-results')
      .getByRole('link', { name: 'Clear all filters' })
      .click();
    await expect(page.getByTestId('search-input')).toHaveValue('');
    await expect(page.getByTestId('empty-results')).toHaveCount(0);
  });

  test('category, price and condition filters', async ({ page }) => {
    await page.goto(`browse.php?q=${tag}`);
    await page.getByTestId('category-filter').selectOption({ label: 'Calculators' });
    await expect(page.getByTestId('result-count')).toHaveText('0 items found');
    await page.getByTestId('category-filter').selectOption({ label: 'Study Notes and Materials' });
    await expect(page.getByTestId('result-count')).toHaveText('15 items found');

    await page.getByTestId('min-price').fill('200');
    await page.getByTestId('max-price').fill('400');
    await expect(page.getByTestId('result-count')).toHaveText('5 items found'); // 200,250,300,350,400

    await page.getByTestId('condition-filter').selectOption({ label: 'Fair' });
    await expect(page.getByTestId('result-count')).toHaveText('0 items found');
    await page.getByTestId('condition-filter').selectOption({ label: 'Good' });
    await expect(page.getByTestId('result-count')).toHaveText('5 items found');
  });

  test('sorting by price and pagination', async ({ page }) => {
    await page.goto(`browse.php?q=${tag}`);
    await page.getByTestId('sort').selectOption('price_asc');
    await expect(page.getByTestId('listing-card').first()).toContainText(`${tag} notes item 1`);
    await expect(page.getByTestId('listing-card')).toHaveCount(12);

    await page.getByTestId('pagination').getByRole('link', { name: '2' }).click();
    await expect(page.getByTestId('listing-card')).toHaveCount(3);
    await expect(page).toHaveURL(/page=2/);
    await expect(page.getByTestId('listing-card').last()).toContainText(`${tag} notes item 15`);
  });

  test('AI search page shows real listings, with or without a working Gemini key', async ({
    page,
  }) => {
    await page.goto('ai-search.php');
    await page.getByTestId('ai-query').fill(`${tag} item 3`);
    // A live Gemini call can take several seconds, so wait for the API answer itself.
    const answer = page.waitForResponse((r) => r.url().includes('api/smart-search.php'), {
      timeout: 45_000,
    });
    await page.getByTestId('ai-search-submit').click();
    const { source } = await (await answer).json();
    await expect(page.getByTestId('ai-result-count')).toContainText('real listing');
    if (source === 'keyword') {
      // No key, or Gemini unavailable: the user's own words are searched, so the tag must match.
      await expect(
        page.getByTestId('ai-results').getByTestId('listing-card').first(),
      ).toContainText(tag);
    } else {
      // Gemini answered: it may rephrase the made-up tag, but every card is a real listing.
      expect(source).toBe('ai');
    }
  });
});
