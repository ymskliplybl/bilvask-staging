import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../wordpress/bilvask-subscriptions/assets/payment-status.js', import.meta.url), 'utf8');
async function scenario(replies, initial = 'pending') {
  const queue = [], requests = [], paragraph = { textContent: '' };
  let reloads = 0;
  const result = initial ? { dataset: { paymentResult: initial }, querySelector: () => paragraph } : null;
  const context = {
    document: { querySelector: () => result },
    window: { location: { href: 'https://staging.example/?bilvask-hald=1&payment=return', reload: () => reloads++ }, setTimeout: callback => queue.push(callback) },
    fetch: async (url, options) => {
      requests.push({ url, options });
      const state = replies[Math.min(requests.length - 1, replies.length - 1)];
      if (state === 'network-error') throw Error('Disconnected');
      return { ok: true, text: async () => state };
    },
    DOMParser: class { parseFromString(state) { return { querySelector: () => state === 'session-ended' ? null : { dataset: { paymentResult: state } } }; } }
  };
  runInNewContext(source, context);
  while (queue.length) await queue.shift()();
  return { requests, reloads, message: paragraph.textContent };
}
const delayed = await scenario(['pending', 'paid']);
assert.equal(delayed.reloads, 1);
assert.equal(delayed.requests.length, 2);
assert.ok(delayed.requests.every(({ options }) => options.method === 'GET' && options.cache === 'no-store' && options.credentials === 'same-origin'));
const timeout = await scenario(['network-error']);
assert.equal(timeout.requests.length, 20);
assert.equal(timeout.reloads, 0);
assert.match(timeout.message, /Send ikki gjaldið aftur/);
assert.equal((await scenario(['paid'], 'paid')).requests.length, 0);
assert.equal((await scenario(['paid'], null)).requests.length, 0);
const expired = await scenario(['session-ended']);
assert.equal(expired.requests.length, 1);
assert.equal(expired.reloads, 0);
assert.equal((await scenario(['failed'])).reloads, 1);
console.log('Payment return checks passed: delayed capture, GET-only reads, bounded outages, ended sessions and final results.');
