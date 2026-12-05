// Workflow 5 - Admin authorization, plus admin management pages and exports.
import { test, expect } from '@playwright/test';
import { createUser, login, logout } from './helpers.js';

const adminPages = [
  'admin/dashboard.php',
  'admin/users.php',
  'admin/listings.php',
  'admin/categories.php',
  'admin/reports.php',
  'admin/exports.php',
];

test.describe('Admin', () => {
  test('Workflow 5: normal users are denied, administrators get the dashboard', async ({
    page,
  }) => {
    // 1-3. Normal user opens admin pages directly
    const student = createUser('normaluser');
    await login(page, student);
    await expect(page.getByTestId('nav-admin')).toHaveCount(0);
    for (const path of adminPages) {
      const response = await page.goto(path);
      expect(response.status(), path).toBe(403);
      await expect(page.getByRole('heading', { name: 'Access denied' })).toBeVisible();
    }
    const exportAttempt = await page.request.get('admin/export.php?type=users&format=csv');
    expect(exportAttempt.status()).toBe(403);
    await logout(page);

    // Guests are sent to the login page
    await page.goto('admin/dashboard.php');
    await expect(page).toHaveURL(/login\.php/);

    // 4-5. Administrator gets in
    await login(page, createUser('boss', { admin: true }));
    await page.getByTestId('user-menu').click();
    await page.getByTestId('nav-admin').click();
    await expect(page.getByRole('heading', { name: 'Dashboard' })).toBeVisible();
    await expect(page.getByTestId('kpis')).toContainText('Total users');
    await expect(page.locator('#categoryChart')).toBeVisible();
    await page.screenshot({
      path: 'test-results/screenshots/workflow5-dashboard.png',
      fullPage: true,
    });
  });

  test('admin manages categories safely', async ({ page }) => {
    await login(page, createUser('catadmin', { admin: true }));
    await page.goto('admin/categories.php');
    const name = `E2E Category ${Date.now()}`;
    await page.getByTestId('new-category').fill(name);
    await page.getByRole('button', { name: 'Add category' }).click();
    await expect(page.getByText('Category added.')).toBeVisible();
    await expect(page.getByTestId('categories-table')).toContainText(name);

    // Duplicate names are refused (case-insensitive)
    await page.getByTestId('new-category').fill(name.toUpperCase());
    await page.getByRole('button', { name: 'Add category' }).click();
    await expect(page.getByText('A category with this name already exists.')).toBeVisible();

    // A category with listings cannot be deleted (button disabled)
    const calculators = page
      .getByTestId('categories-table')
      .getByRole('row')
      .filter({ hasText: 'Calculators' });
    if ((await calculators.locator('td').nth(1).textContent()).trim() !== '0') {
      await expect(calculators.getByRole('button', { name: /Delete/ })).toBeDisabled();
    }

    // The empty new category can be deleted
    const row = page.getByTestId('categories-table').getByRole('row').filter({ hasText: name });
    await row.getByRole('button', { name: `Delete ${name}` }).click();
    await page.getByTestId('confirm-ok').click();
    await expect(page.getByText('Category deleted.')).toBeVisible();
  });

  test('admin promotes a user and cannot remove their own role', async ({ page }) => {
    const target = createUser('promotee');
    await login(page, createUser('promoter', { admin: true }));
    await page.goto(`admin/users.php?q=${encodeURIComponent(target.email)}`);
    const row = page.getByTestId('users-table').getByRole('row').filter({ hasText: target.email });
    await row.getByRole('button', { name: 'Make admin' }).click();
    await page.getByTestId('confirm-ok').click();
    await expect(page.getByText('User promoted to administrator.')).toBeVisible();
    await expect(
      page.getByTestId('users-table').getByRole('row').filter({ hasText: target.email }),
    ).toContainText('Admin');
    // No action buttons on your own row
    await page.goto('admin/users.php?q=promoter');
    await expect(
      page
        .getByTestId('users-table')
        .getByRole('row')
        .filter({ hasText: '(you)' })
        .getByRole('button'),
    ).toHaveCount(0);
  });

  test('CSV and PDF exports download', async ({ page }) => {
    await login(page, createUser('exporter', { admin: true }));
    await page.goto('admin/exports.php');
    const [csv] = await Promise.all([
      page.waitForEvent('download'),
      page.getByTestId('export-listings-csv').click(),
    ]);
    expect(csv.suggestedFilename()).toMatch(/^campuscart-listings-\d{4}-\d{2}-\d{2}\.csv$/);
    const [pdf] = await Promise.all([
      page.waitForEvent('download'),
      page.getByTestId('export-users-pdf').click(),
    ]);
    expect(pdf.suggestedFilename()).toMatch(/\.pdf$/);

    const response = await page.request.get('admin/export.php?type=users&format=csv');
    const body = await response.text();
    expect(body).toContain('ID,Name,Email,Role,Listings,Joined');
    expect(body.toLowerCase()).not.toContain('password');
  });
});
