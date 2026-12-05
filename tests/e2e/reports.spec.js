// Workflow 4 - Reporting and moderation with three distinct users and an admin.
import { test, expect } from '@playwright/test';
import { createListing, createUser, login, logout } from './helpers.js';

async function report(page, listingId, reason = 'Looks like a scam or fake item') {
  await page.goto(`listing.php?id=${listingId}`);
  await page.getByTestId('report-open').click();
  await page.getByLabel(reason).check();
  await page.getByTestId('report-submit').click();
  await expect(
    page.getByText('Thank you. Your report was sent to the administrators.'),
  ).toBeVisible();
  await expect(page.getByTestId('already-reported')).toBeVisible();
}

test.describe('Reports and moderation', () => {
  test('Workflow 4: three distinct reports hide a listing; admin reviews and restores it', async ({
    page,
  }) => {
    const seller = createUser('reportedseller');
    const title = `Suspicious calculator ${Date.now()}`;
    await login(page, seller);
    const id = await createListing(page, { title, price: '50', images: ['product-blue.png'] });

    // The seller cannot report their own listing (no button)
    await expect(page.getByTestId('report-open')).toHaveCount(0);
    await logout(page);

    // 1-3. Reporter 1 reports; a second attempt is prevented
    const reporters = [
      createUser('reporterone'),
      createUser('reportertwo'),
      createUser('reporterthree'),
    ];
    await login(page, reporters[0]);
    await report(page, id);
    await page.reload();
    await expect(page.getByTestId('report-open')).toHaveCount(0);
    const token = await page.locator('meta[name="csrf-token"]').getAttribute('content');
    const again = await page.request.post('api/report.php', {
      headers: { 'X-CSRF-Token': token },
      data: { listing_id: id, reason: 'Trying to report twice' },
    });
    expect(again.status()).toBe(422);
    expect((await again.json()).error).toBe('You have already reported this listing.');
    await logout(page);

    // 4. Two more distinct users report it
    for (const [i, user] of reporters.slice(1).entries()) {
      await login(page, user);
      await report(
        page,
        id,
        i === 0 ? 'Prohibited or unsafe item' : 'Wrong category or misleading information',
      );
      await logout(page);
    }

    // 5. The listing is now hidden from the marketplace
    const guestView = await page.goto(`listing.php?id=${id}`);
    expect(guestView.status()).toBe(404);
    await page.goto(`browse.php?q=${encodeURIComponent(title)}`);
    await expect(page.getByTestId('empty-results')).toBeVisible();

    // The seller sees why, and cannot delete it during the review
    await login(page, seller);
    await page.goto(`listing.php?id=${id}`);
    await expect(page.getByTestId('hidden-notice')).toBeVisible();
    await page.goto('my-listings.php?status=hidden');
    await expect(
      page.getByTestId('my-listing-row').filter({ hasText: title }).getByTestId('row-delete'),
    ).toHaveCount(0);
    await logout(page);

    // 6-7. An administrator reviews the reports
    await login(page, createUser('moderator', { admin: true }));
    await page.goto('admin/reports.php');
    const flagged = page.getByTestId('flagged-item').filter({ hasText: title });
    await expect(flagged).toBeVisible();
    await expect(flagged.locator('li')).toHaveCount(3);
    await page.screenshot({
      path: 'test-results/screenshots/workflow4-admin-review.png',
      fullPage: true,
    });

    // 8. The admin restores it (final decision is the admin's)
    await flagged.getByTestId('decision-restore').click();
    await page.getByTestId('confirm-ok').click();
    await expect(page.getByText('Listing restored and its reports dismissed.')).toBeVisible();
    await expect(page.getByTestId('flagged-item').filter({ hasText: title })).toHaveCount(0);
    await logout(page);

    const restored = await page.goto(`listing.php?id=${id}`);
    expect(restored.status()).toBe(200);
  });

  test('admin can keep a reported listing hidden', async ({ page }) => {
    const title = `Keep hidden item ${Date.now()}`;
    await login(page, createUser('keepseller'));
    const id = await createListing(page, { title });
    await logout(page);
    for (const label of ['keepone', 'keeptwo', 'keepthree']) {
      await login(page, createUser(label));
      await report(page, id);
      await logout(page);
    }
    await login(page, createUser('keepadmin', { admin: true }));
    await page.goto('admin/reports.php');
    await page
      .getByTestId('flagged-item')
      .filter({ hasText: title })
      .getByTestId('decision-keep')
      .click();
    await expect(
      page.getByText('Listing kept hidden and its reports marked as reviewed.'),
    ).toBeVisible();
    await logout(page);
    expect((await page.goto(`listing.php?id=${id}`)).status()).toBe(404);
  });
});
