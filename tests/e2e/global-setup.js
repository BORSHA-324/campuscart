// Runs once before all browser tests: removes old test data and resets rate limits.
import { fixture } from './helpers.js';

export default async function globalSetup() {
  fixture('cleanup');
  fixture('reset-limits');
}
