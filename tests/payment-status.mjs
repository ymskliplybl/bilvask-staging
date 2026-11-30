import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../wordpress/bilvask-subscriptions/assets/payment-status.js', import.meta.url), 'utf8');
async function scenario(replies, initial = 'pending', identity = '53') {
  const timers = new Map(), requests = [], paragraph = { textContent: '' }, events = {};
  let index = 0, updates = 0, finishedState;
  const result = initial ? { dataset: { paymentResult: initial, subscription: identity }, querySelector: () => paragraph } : null;
  const main = { replaceWith: next => { updates++; finishedState = next.state; } };
  const context = {
    URL, Date, AbortController,
    document: { hidden: false, querySelector: selector => selector === 'main' ? main : result, addEventListener: (name, callback) => { events[name] = callback; } },
    window: { location: { href: 'https://staging.example/?bilvask-hald=1&payment=return' }, addEventListener: (name, callback) => { events[name] = callback; }, setTimeout: (callback, delay) => { timers.set(++index, { callback, delay }); return index; }, clearTimeout: id => timers.delete(id) },
    fetch: async (url, options) => {
      requests.push({ url, options });
      const state = replies[Math.min(requests.length - 1, replies.length - 1)];
      if (state === 'network-error') throw Error('Disconnected');
      return { ok: true, text: async () => state };
    },
    DOMParser: class { parseFromString(state) { return { querySelector: selector => selector === 'main' ? { state } : state === 'session-ended' ? null : { dataset: { paymentResult: state === 'other-owner' ? 'paid' : state, subscription: state === 'other-owner' ? '99' : '53' } } }; } }
  };
  runInNewContext(source, context);
  // Let the immediate fetch complete; subsequent polls use the fake timer queue.
  const flush = async () => { for (let i = 0; i < 10; i++) await Promise.resolve(); };
  await flush();
  const immediate = requests.length;
  while (timers.size) {
    const [id, task] = [...timers.entries()].sort((a,b) => a[1].delay - b[1].delay)[0];
    timers.delete(id); await task.callback(); await flush();
  }
  return { requests, updates, message: paragraph.textContent, immediate, finishedState, events };
}
const delayed = await scenario(['pending', 'paid']);
assert.equal(delayed.immediate, 1, 'Return page checks immediately');
assert.equal(delayed.updates, 1, 'Whole customer page updates from confirmed response');
assert.equal(delayed.finishedState, 'paid');
assert.equal(delayed.requests.length, 2);
assert.ok(delayed.requests.every(({ url, options }) => options.method === 'GET' && options.cache === 'no-store' && options.credentials === 'same-origin' && new URL(url).searchParams.has('bv_status')));
assert.ok(delayed.events.pageshow && delayed.events.visibilitychange);
const timeout = await scenario(['network-error']);
assert.equal(timeout.requests.length, 60);
assert.equal(timeout.updates, 0);
assert.match(timeout.message, /Send ikki gjaldið aftur/);
assert.equal((await scenario(['paid'], 'paid')).requests.length, 0);
assert.equal((await scenario(['paid'], null)).requests.length, 0);
assert.equal((await scenario(['paid'], 'pending', '')).requests.length, 0);
for (const state of ['session-ended', 'other-owner']) {
  const expired = await scenario([state]);
  assert.equal(expired.requests.length, 1);
  assert.equal(expired.updates, 0);
  assert.match(expired.message, /Innritanin/);
}
assert.equal((await scenario(['failed'])).finishedState, 'failed');
assert.equal((await scenario(['card_updated'])).finishedState, 'card_updated');
console.log('Payment return checks passed: immediate/late capture, whole-page update, card return, GET-only reads, cache bypass, lifecycle hooks, bounded outages and session identity.');
