(function () {
  var sidebar = document.getElementById('appSidebar');
  var overlay = document.getElementById('sidebarOverlay');
  var openBtn = document.getElementById('sidebarOpen');
  var closeBtn = document.getElementById('sidebarClose');

  function openNav() {
    if (!sidebar) return;
    sidebar.classList.add('is-open');
    if (overlay) {
      overlay.hidden = false;
      overlay.classList.add('is-on');
    }
    document.body.classList.add('sidebar-open');
  }

  function closeNav() {
    if (!sidebar) return;
    sidebar.classList.remove('is-open');
    if (overlay) {
      overlay.classList.remove('is-on');
      overlay.hidden = true;
    }
    document.body.classList.remove('sidebar-open');
  }

  if (openBtn) openBtn.addEventListener('click', openNav);
  if (closeBtn) closeBtn.addEventListener('click', closeNav);
  if (overlay) overlay.addEventListener('click', closeNav);
})();
