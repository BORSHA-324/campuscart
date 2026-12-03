// Runs once after all browser tests: deletes every @e2e.test account and its photos.
import { fixture } from './helpers.js';

export default async function globalTeardown() {
  fixture('cleanup');
  fixture('reset-limits');
}
