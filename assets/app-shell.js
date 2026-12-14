(function () {
  /* WordPress-style collapsible Master menu */
  document.querySelectorAll('[data-wp-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var group = btn.closest('[data-wp-menu]');
      if (!group) return;
      var sub = group.querySelector('.wp-submenu');
      var open = group.classList.toggle('is-open');
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      btn.classList.toggle('is-on', open);
      if (sub) sub.hidden = !open;
    });
  });
})();
