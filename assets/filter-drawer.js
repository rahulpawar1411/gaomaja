(function () {
  'use strict';

  var backdrop = null;

  function ensureBackdrop() {
    if (backdrop) return backdrop;
    backdrop = document.createElement('button');
    backdrop.type = 'button';
    backdrop.className = 'filter-drawer-backdrop';
    backdrop.setAttribute('aria-label', 'Close filters');
    backdrop.hidden = true;
    backdrop.addEventListener('click', closeAll);
    document.body.appendChild(backdrop);
    return backdrop;
  }

  function openDrawer(id) {
    var el = document.getElementById(id);
    if (!el) return;
    closeAll();
    ensureBackdrop().hidden = false;
    el.hidden = false;
    el.setAttribute('aria-hidden', 'false');
    el.classList.add('is-open');
    document.body.classList.add('filter-drawer-open');
    var focusable = el.querySelector('select, input, textarea, button:not([data-filter-close])');
    if (focusable) {
      setTimeout(function () { focusable.focus(); }, 40);
    }
  }

  function closeDrawer(el) {
    if (!el) return;
    el.classList.remove('is-open');
    el.setAttribute('aria-hidden', 'true');
    el.hidden = true;
  }

  function closeAll() {
    document.querySelectorAll('.filter-drawer.is-open').forEach(closeDrawer);
    if (backdrop) backdrop.hidden = true;
    document.body.classList.remove('filter-drawer-open');
  }

  document.addEventListener('click', function (e) {
    var openBtn = e.target.closest('[data-filter-open]');
    if (openBtn) {
      e.preventDefault();
      openDrawer(openBtn.getAttribute('data-filter-open'));
      return;
    }
    if (e.target.closest('[data-filter-close]')) {
      e.preventDefault();
      closeAll();
    }
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeAll();
  });
})();
