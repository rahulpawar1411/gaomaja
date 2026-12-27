(function () {
  var bar = null;
  var barTimer = 0;
  var CHUNK = 250;

  function ensureBar() {
    if (bar) return bar;
    bar = document.createElement('div');
    bar.className = 'gm-lazy-bar';
    bar.hidden = true;
    bar.setAttribute('aria-hidden', 'true');
    document.body.appendChild(bar);
    return bar;
  }

  function startBar() {
    var el = ensureBar();
    el.hidden = false;
    el.classList.add('is-on');
    window.clearTimeout(barTimer);
  }

  function doneBar() {
    if (!bar) return;
    bar.classList.remove('is-on');
    barTimer = window.setTimeout(function () {
      if (bar) bar.hidden = true;
    }, 180);
  }

  function sameOrigin(url) {
    try {
      var next = new URL(url, window.location.href);
      return next.origin === window.location.origin;
    } catch (err) {
      return false;
    }
  }

  function fetchJson(url, options) {
    startBar();
    return fetch(url, Object.assign({ headers: { Accept: 'application/json' } }, options || {}))
      .then(function (res) { return res.json(); })
      .finally(doneBar);
  }

  function show(target, text) {
    var el = typeof target === 'string' ? document.querySelector(target) : target;
    if (!el) return null;
    el.classList.add('is-lazy-loading');
    var note = el.querySelector(':scope > .gm-lazy-status');
    if (!note) {
      note = document.createElement('div');
      note.className = 'gm-lazy-status';
      note.innerHTML = '<span class="gm-lazy-spinner" aria-hidden="true"></span><span class="gm-lazy-status-text"></span>';
      el.appendChild(note);
    }
    note.hidden = false;
    var label = note.querySelector('.gm-lazy-status-text');
    if (label) label.textContent = text || 'Loading...';
    return note;
  }

  function hide(target) {
    var el = typeof target === 'string' ? document.querySelector(target) : target;
    if (!el) return;
    el.classList.remove('is-lazy-loading');
    var note = el.querySelector(':scope > .gm-lazy-status');
    if (note) note.hidden = true;
  }

  function fillSelect(select, items, placeholder) {
    if (!select) return Promise.resolve(false);
    var list = items || [];
    select.innerHTML = '';
    var first = document.createElement('option');
    first.value = '';
    first.textContent = placeholder || '-- Select --';
    select.appendChild(first);

    return new Promise(function (resolve) {
      var index = 0;
      function addChunk() {
        var frag = document.createDocumentFragment();
        var end = Math.min(index + CHUNK, list.length);
        for (; index < end; index++) {
          var item = list[index];
          var opt = document.createElement('option');
          opt.value = item.value;
          opt.textContent = item.label || item.value;
          frag.appendChild(opt);
        }
        select.appendChild(frag);
        if (index < list.length) {
          window.requestAnimationFrame(addChunk);
          return;
        }
        resolve(list.length > 0);
      }
      if (!list.length) {
        resolve(false);
        return;
      }
      addChunk();
    });
  }

  function load(target) {
    var el = typeof target === 'string' ? document.querySelector(target) : target;
    if (!el || el.dataset.lazyState === 'loading' || el.dataset.lazyState === 'done') {
      return Promise.resolve(null);
    }
    var url = el.getAttribute('data-lazy-url') || '';
    if (!url || !sameOrigin(url)) {
      return Promise.resolve(null);
    }
    el.dataset.lazyState = 'loading';
    show(el, el.getAttribute('data-lazy-label') || 'Loading...');
    var mode = el.getAttribute('data-lazy-mode') || 'html';
    return fetch(url, { headers: { Accept: mode === 'json' ? 'application/json' : 'text/html' } })
      .then(function (res) { return mode === 'json' ? res.json() : res.text(); })
      .then(function (payload) {
        hide(el);
        el.dataset.lazyState = 'done';
        if (mode === 'html') {
          el.innerHTML = payload;
        }
        el.dispatchEvent(new CustomEvent('gm:lazy', { detail: payload, bubbles: true }));
        return payload;
      })
      .catch(function () {
        el.dataset.lazyState = 'error';
        show(el, 'Unable to load. Try again.');
        return null;
      });
  }

  function observeLazy() {
    var nodes = document.querySelectorAll('[data-lazy-url]');
    if (!nodes.length) return;
    if (!('IntersectionObserver' in window)) {
      nodes.forEach(function (node) { load(node); });
      return;
    }
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        io.unobserve(entry.target);
        load(entry.target);
      });
    }, { rootMargin: '120px 0px' });
    nodes.forEach(function (node) { io.observe(node); });
  }

  function lazyImages() {
    document.querySelectorAll('img:not([loading])').forEach(function (img) {
      img.loading = 'lazy';
      img.decoding = 'async';
    });
  }

  function formatCount(value) {
    return Number(value || 0).toLocaleString('en-IN');
  }

  function loadCounts() {
    var nodes = document.querySelectorAll('[data-count-level]');
    if (!nodes.length) return;
    var api = document.body.getAttribute('data-counts-api') || 'api/location_counts.php';
    nodes.forEach(function (node) {
      node.classList.add('is-lazy-count');
      if (!node.textContent.trim() || node.textContent.trim() === '0') node.textContent = '…';
    });
    fetchJson(api).then(function (data) {
      var counts = data && data.ok ? (data.counts || {}) : {};
      nodes.forEach(function (node) {
        var level = node.getAttribute('data-count-level') || '';
        node.classList.remove('is-lazy-count');
        node.textContent = data && data.ok ? formatCount(counts[level]) : '—';
      });
    }).catch(function () {
      nodes.forEach(function (node) {
        node.classList.remove('is-lazy-count');
        node.textContent = '—';
      });
    });
  }

  function bindNavigation() {
    document.addEventListener('click', function (event) {
      var link = event.target.closest('a[href]');
      if (!link || event.defaultPrevented) return;
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      if (link.target && link.target !== '_self') return;
      if (link.hasAttribute('download')) return;
      var href = link.getAttribute('href') || '';
      if (!href || href.charAt(0) === '#' || href.indexOf('javascript:') === 0) return;
      if (!sameOrigin(link.href)) return;
      startBar();
    });

    document.addEventListener('submit', function (event) {
      if (event.defaultPrevented) return;
      var form = event.target;
      if (!(form instanceof HTMLFormElement)) return;
      if (form.getAttribute('onsubmit') === 'return false;') return;
      startBar();
    });

    window.addEventListener('pageshow', doneBar);
  }

  window.GMLazy = {
    start: startBar,
    done: doneBar,
    fetchJson: fetchJson,
    show: show,
    hide: hide,
    fillSelect: fillSelect,
    load: load
  };

  function boot() {
    ensureBar();
    bindNavigation();
    lazyImages();
    observeLazy();
    loadCounts();
    doneBar();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
