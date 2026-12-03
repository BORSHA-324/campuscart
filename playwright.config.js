// Playwright configuration for CampusCart browser tests.
// Run (Apache + MySQL must be running in XAMPP):  npm run test:e2e
// HTML report afterwards:                         npm run test:e2e:report
import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
  testDir: './tests/e2e',
  // The tests share one database, so they run one after another.
  fullyParallel: false,
  workers: 1,
  retries: 0,
  timeout: 45_000,
  expect: { timeout: 7_000 },
  reporter: [['list'], ['html', { open: 'never', outputFolder: 'playwright-report' }]],
  globalSetup: './tests/e2e/global-setup.js',
  globalTeardown: './tests/e2e/global-teardown.js',
  use: {
    baseURL: process.env.E2E_BASE_URL || 'http://localhost/campuscart/',
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
    // Our pages mark important elements with data-testid="..."
    testIdAttribute: 'data-testid',
  },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
});
