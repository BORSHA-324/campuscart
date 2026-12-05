// Homepage: the hero must look and measure the same no matter what students upload.
import { test, expect } from '@playwright/test';
import { createListing, createUser, login, logout } from './helpers.js';

/** Position and size of the hero parts (page just loaded, scrolled to the top). */
async function heroLayout(page) {
  const box = async (locator) => {
    const { x, y, width, height } = await locator.boundingBox();
    return [x, y, width, height].map(Math.round);
  };
  return {
    hero: await box(page.locator('.hero')),
    heading: await box(page.locator('.hero h1')),
    subtitle: await box(page.locator('.hero-lead')),
    visual: await box(page.getByTestId('hero-visual')),
  };
}

test.describe('Homepage', () => {
  test('uploading new products never changes the hero section', async ({ page }) => {
    await page.goto('./');
    const before = await heroLayout(page);
    await expect(page.locator('.hero h1')).toHaveText(
      'Find great deals.Give your old stuff a new life.',
    );
    await expect(page.locator('.hero-lead')).toHaveText(
      'Buy and sell study essentials within your student community. Affordable products, smarter shopping, less waste.',
    );

    // A seller uploads two products with photos, one in a category shown in the hero.
    const stamp = Date.now();
    const titles = [`Hero test textbook ${stamp}`, `Hero test calculator ${stamp}`];
    await login(page, createUser('heroseller'));
    await createListing(page, {
      title: titles[0],
      category: 'Books and Textbooks',
      images: ['product-blue.png', 'product-green.png'],
    });
    await createListing(page, { title: titles[1], images: ['product-green.png'] });
    await logout(page);

    await page.goto('./');
    expect(await heroLayout(page)).toEqual(before);
    // No listing photos or listing details anywhere on the homepage
    await expect(page.locator('.hero img')).toHaveCount(0);
    for (const title of titles) {
      await expect(page.locator('main')).not.toContainText(title);
    }
    await expect(page.getByRole('heading', { name: 'Recently added' })).toHaveCount(0);

    // The new products are still found through Browse
    await page.goto(`browse.php?q=${encodeURIComponent(`Hero test textbook ${stamp}`)}`);
    await expect(page.getByTestId('result-count')).toHaveText('1 item found');
  });

  test('hero tiles and the 8 homepage categories lead to Browse', async ({ page }) => {
    await page.goto('./');
    await expect(page.locator('.category-grid-home .category-card')).toHaveCount(8);
    await page.getByTestId('hero-visual').getByRole('link', { name: 'Calculators' }).click();
    await expect(page).toHaveURL(/browse\.php\?category=\d+/);
    await expect(page.getByTestId('category-filter')).toHaveValue(/\d+/);
  });
});
