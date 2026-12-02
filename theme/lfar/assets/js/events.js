(function () {
  'use strict';
  var root = document.querySelector('.lfar-events-archive');
  if (!root || !window.fetch || !window.AbortController) return;
  document.addEventListener('error', function (event) {
    var image = event.target;
    if (!image.matches || !image.matches('.lfar-page-events .news-card img')) return;
    image.classList.add('events-image-failed');
    var link = image.closest('a');
    if (link) {
      link.setAttribute('aria-label', 'View ' + image.alt + ' on Instagram');
      var note = document.createElement('span'); note.className = 'events-image-unavailable'; note.textContent = 'Image unavailable'; link.appendChild(note);
    }
  }, true);
  var form = root.querySelector('form'), input = form.querySelector('input[name="events_q"]');
  var results = root.querySelector('#events-results'), status = root.querySelector('.events-status');
  var error = root.querySelector('.events-error'), serverLink = root.querySelector('.events-server-link');
  var timer, controller, sequence = 0, desired;
  function stateFromUrl() {
    var url = new URL(location.href);
    return {q: (url.searchParams.get('events_q') || '').slice(0, 160), page: Math.max(1, parseInt(url.searchParams.get('events_page'), 10) || 1)};
  }
  function urlFor(q, page) {
    var url = new URL(location.href);
    url.searchParams.delete('events_q'); url.searchParams.delete('events_page');
    if (q) url.searchParams.set('events_q', q);
    if (page > 1) url.searchParams.set('events_page', String(page));
    url.hash = 'past'; return url;
  }
  function invalidate() {
    clearTimeout(timer); sequence++;
    if (controller) controller.abort();
  }
  async function load(q, page, historyMode, focus) {
    invalidate();
    var requestId = sequence;
    desired = {q: q.slice(0, 160), page: page, focus: focus};
    controller = new AbortController(); error.hidden = true;
    results.setAttribute('aria-busy', 'true'); status.textContent = 'Loading past events…';
    var url = new URL(root.dataset.endpoint); url.searchParams.set('q', desired.q); url.searchParams.set('page', String(page));
    serverLink.href = urlFor(desired.q, page).href;
    try {
      var response = await fetch(url.href, {signal: controller.signal, cache: 'no-store'});
      if (!response.ok) throw new Error('Request failed');
      var data = await response.json();
      if (requestId !== sequence) return;
      results.innerHTML = data.html;
      input.value = data.query;
      var target = urlFor(data.query, data.page);
      if (historyMode === 'push' && target.href !== location.href) history.pushState(null, '', target.href);
      else if (historyMode === 'replace') history.replaceState(null, '', target.href);
      status.textContent = data.total + ' past events found. Page ' + data.page + ' of ' + data.pages + '.';
      if (focus) {
        var count = results.querySelector('.events-count');
        count.focus({preventScroll: true}); count.scrollIntoView({block: 'start', behavior: 'instant'});
      }
    } catch (failure) {
      if (requestId !== sequence || failure.name === 'AbortError') return;
      error.hidden = false; status.textContent = 'Results could not load. Try again or load the page.';
    } finally {
      if (requestId === sequence) results.removeAttribute('aria-busy');
    }
  }
  input.addEventListener('input', function () {
    invalidate();
    timer = setTimeout(function () { load(input.value.trim(), 1, 'push', false); }, 250);
  });
  input.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') { event.preventDefault(); input.value = ''; load('', 1, 'push', false); }
  });
  form.addEventListener('submit', function (event) { event.preventDefault(); load(input.value.trim(), 1, 'push', false); });
  root.addEventListener('click', function (event) {
    var link = event.target.closest('a[data-event-query],a[data-event-page]');
    if (!link || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    if (link.hasAttribute('data-event-query')) {
      input.value = link.dataset.eventQuery; load(input.value, 1, 'push', false); input.focus();
    } else { load(input.value.trim(), Number(link.dataset.eventPage), 'push', true); }
  });
  root.querySelector('.events-retry').addEventListener('click', function () { if (desired) load(desired.q, desired.page, 'push', desired.focus); });
  window.addEventListener('popstate', function () { var state = stateFromUrl(); input.value = state.q; load(state.q, state.page, 'replace', false); });
  // Normalize malformed/out-of-range initial URLs to the server's clamped page.
  var current = results.querySelector('[aria-current="page"]');
  var initialPage = current ? Number(current.dataset.eventPage) : 1;
  if (location.search.includes('events_')) history.replaceState(null, '', urlFor(input.value, initialPage).href);
})();
