// Browser enhancement state tests: deliberately unresolved and out-of-order transports.
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';

const handlers = {};
const inputHandlers = {};
const formHandlers = {};
const input = { value: '', addEventListener: (name, fn) => inputHandlers[name] = fn, focus() {} };
const form = { querySelector: () => input, addEventListener: (name, fn) => formHandlers[name] = fn };
const status = { textContent: '' };
const error = { hidden: true };
const serverLink = { href: '' };
const retry = { addEventListener: (_, fn) => handlers.retry = fn };
const results = { innerHTML: 'initial', attrs: {}, setAttribute(name, value) { this.attrs[name] = value; }, removeAttribute(name) { delete this.attrs[name]; }, querySelector() { return null; } };
const selectors = { form, '#events-results': results, '.events-status': status, '.events-error': error, '.events-server-link': serverLink, '.events-retry': retry };
const root = { dataset: {endpoint: 'https://site.test/wp-json/lfar/v1/events'}, querySelector: selector => selectors[selector], addEventListener: (name, fn) => handlers[name] = fn };
const location = { href: 'https://site.test/events/', search: '' };
const requests = [];
let timer;
const context = { URL, AbortController, location,
  document: { querySelector: () => root, addEventListener() {} },
  window: { fetch: true, AbortController, addEventListener: (name, fn) => handlers[name] = fn },
  history: { pushState(_, unused, url) { location.href = url; }, replaceState(_, unused, url) { location.href = url; } },
  setTimeout(fn) { timer = fn; return 1; }, clearTimeout() { timer = null; },
  fetch(url, options) { return new Promise((resolve, reject) => requests.push({url, options, resolve, reject})); }
};
vm.runInNewContext(readFileSync(new URL('../../theme/lfar/assets/js/events.js', import.meta.url), 'utf8'), context);
const settle = async () => { for (let i = 0; i < 8; i++) await Promise.resolve(); };
const response = (html, query, total = 1) => ({ok: true, json: async () => ({html, query, total, page: 1, pages: 1})});
input.value = 'old'; inputHandlers.input(); timer();
assert.equal(requests.length, 1);
input.value = 'new'; inputHandlers.input();
assert.equal(requests[0].options.signal.aborted, true);
requests[0].resolve(response('stale', 'old')); await settle();
assert.equal(results.innerHTML, 'initial');
assert.equal(input.value, 'new');
timer(); requests[1].resolve(response('fresh', 'new')); await settle();
assert.equal(results.innerHTML, 'fresh');
assert.match(location.href, /events_q=new/);
assert.equal(results.attrs['aria-busy'], undefined);
input.value = 'broken'; formHandlers.submit({preventDefault() {}});
requests[2].reject(new Error('offline')); await settle();
assert.equal(error.hidden, false);
assert.match(serverLink.href, /events_q=broken/);
handlers.retry(); requests[3].resolve(response('retried', 'broken')); await settle();
assert.equal(results.innerHTML, 'retried');
assert.equal(error.hidden, true);
inputHandlers.keydown({key: 'Escape', preventDefault() {}});
requests[4].resolve(response('cleared', '', 83)); await settle();
assert.equal(input.value, '');
assert.doesNotMatch(location.href, /events_q/);
location.href = 'https://site.test/events/?events_q=shared&events_page=3#past'; handlers.popstate();
assert.equal(input.value, 'shared');
assert.match(requests[5].url, /page=3/);
console.log('PASS: debounce invalidation, stale response rejection, abort, retry, Escape, URL and popstate state tests.');
