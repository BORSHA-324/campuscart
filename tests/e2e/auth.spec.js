// Workflow 1 - Registration and login, plus authentication edge cases.
import { test, expect } from '@playwright/test';
import { createUser, login, logout, uniqueEmail } from './helpers.js';

test.describe('Authentication', () => {
  test('Workflow 1: register, log out, log in again and end the session', async ({ page }) => {
    const email = uniqueEmail('register');
    const password = 'Register-pass-1';

    // 1-4. Register with valid information
    await page.goto('signup.php');
    await page.getByLabel('Full name').fill('Workflow One Student');
    await page.getByLabel('Email').fill(email);
    await page.getByLabel('Password', { exact: true }).fill(password);
    await page.getByLabel('Confirm password').fill(password);
    await page.getByRole('button', { name: 'Create account' }).click();

    await expect(page).toHaveURL(/campuscart\/(index\.php)?$/);
    await expect(page.getByText('Welcome to CampusCart, Workflow One Student!')).toBeVisible();
    await expect(page.getByTestId('user-menu')).toContainText('Workflow One Student');
    await page.screenshot({ path: 'test-results/screenshots/workflow1-registered.png' });

    // Log out, then 5-6. log in with the new account
    await logout(page);
    await login(page, { email, password });
    await expect(page.getByText('Welcome back, Workflow One Student!')).toBeVisible();

    // 7-8. Log out and confirm the session really ended
    await logout(page);
    await page.goto('my-listings.php');
    await expect(page).toHaveURL(/login\.php\?next=/);
    await expect(page.getByText('Please log in to continue.')).toBeVisible();
  });

  test('registration shows field errors and keeps the typed values', async ({ page }) => {
    await page.goto('signup.php');
    await page.getByLabel('Full name').fill('A');
    await page.getByLabel('Email').fill('not-an-email');
    await page.getByLabel('Password', { exact: true }).fill('short');
    await page.getByLabel('Confirm password').fill('different');
    await page.getByRole('button', { name: 'Create account' }).click();

    await expect(page.getByText('Name must be between 2 and 100 characters.')).toBeVisible();
    await expect(page.getByText('Please enter a valid email address.')).toBeVisible();
    await expect(page.getByText('Password must be at least 8 characters.')).toBeVisible();
    await expect(page.getByText('The passwords do not match.')).toBeVisible();
    await expect(page.getByLabel('Email')).toHaveValue('not-an-email');
  });

  test('registering with an existing email is rejected', async ({ page }) => {
    const existing = createUser('duplicate');
    await page.goto('signup.php');
    await page.getByLabel('Full name').fill('Someone Else');
    await page.getByLabel('Email').fill(existing.email.toUpperCase());
    await page.getByLabel('Password', { exact: true }).fill('Another-pass-1');
    await page.getByLabel('Confirm password').fill('Another-pass-1');
    await page.getByRole('button', { name: 'Create account' }).click();
    await expect(page.getByText('An account with this email already exists.')).toBeVisible();
  });

  test('wrong password and unknown email give the same generic error', async ({ page }) => {
    const user = createUser('wrongpw');
    for (const email of [user.email, 'nobody-here@e2e.test']) {
      await page.goto('login.php');
      await page.getByLabel('Email').fill(email);
      await page.getByLabel('Password', { exact: true }).fill('definitely-wrong');
      await page.getByRole('button', { name: 'Log in' }).click();
      await expect(page.getByTestId('login-error')).toHaveText('Incorrect email or password.');
    }
  });

  test('protected pages send guests to login and return them afterwards', async ({ page }) => {
    const user = createUser('redirect');
    await page.goto('favorites.php');
    await expect(page).toHaveURL(/login\.php\?next=%2Fcampuscart%2Ffavorites\.php/);
    await page.getByLabel('Email').fill(user.email);
    await page.getByLabel('Password', { exact: true }).fill(user.password);
    await page.getByRole('button', { name: 'Log in' }).click();
    await expect(page).toHaveURL(/favorites\.php$/);
  });

  test('profile: change name and password', async ({ page }) => {
    const user = createUser('profile');
    await login(page, user);
    await page.goto('profile.php');
    await page.getByLabel('Name', { exact: true }).fill('Renamed Student');
    await page.getByRole('button', { name: 'Save name' }).click();
    await expect(page.getByTestId('profile-name')).toHaveText('Renamed Student');

    await page.getByLabel('Current password').fill('wrong-password');
    await page.getByLabel('New password', { exact: true }).fill('Brand-new-pass-2');
    await page.getByLabel('Confirm new password').fill('Brand-new-pass-2');
    await page.getByRole('button', { name: 'Change password' }).click();
    await expect(page.getByText('Your current password is incorrect.')).toBeVisible();

    await page.getByLabel('Current password').fill(user.password);
    await page.getByLabel('New password', { exact: true }).fill('Brand-new-pass-2');
    await page.getByLabel('Confirm new password').fill('Brand-new-pass-2');
    await page.getByRole('button', { name: 'Change password' }).click();
    await expect(page.getByText('Your password was changed.')).toBeVisible();

    await logout(page);
    await login(page, { email: user.email, password: 'Brand-new-pass-2' });
  });
});
