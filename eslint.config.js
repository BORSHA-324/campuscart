// ESLint finds likely bugs in JavaScript (undefined or unused variables, etc.).
// Run: npm run lint:js
import js from '@eslint/js';
import globals from 'globals';

export default [
  js.configs.recommended,
  {
    // Browser scripts loaded by the pages
    files: ['assets/js/**/*.js'],
    languageOptions: {
      ecmaVersion: 2022,
      sourceType: 'script',
      globals: { ...globals.browser, bootstrap: 'readonly', Chart: 'readonly' },
    },
    rules: {
      'no-unused-vars': ['error', { args: 'after-used' }],
      eqeqeq: ['error', 'always'],
      'no-var': 'error',
      'prefer-const': 'error',
    },
  },
  {
    // Playwright tests and config run in Node
    files: ['tests/e2e/**/*.js', 'scripts/**/*.js', 'playwright.config.js', 'eslint.config.js'],
    languageOptions: {
      ecmaVersion: 2022,
      sourceType: 'module',
      globals: { ...globals.node },
    },
  },
];
