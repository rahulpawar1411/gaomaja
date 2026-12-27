(function () {
  var sidebar = document.getElementById('appSidebar');
  var btn = document.getElementById('appMenuBtn');
  var overlay = document.getElementById('appOverlay');
  var profile = document.getElementById('appProfilePanel');
  var profileOpen = document.getElementById('appProfileOpen');
  var profileOpenTop = document.getElementById('appProfileOpenTop');
  var profileClose = document.getElementById('appProfileClose');
  if (!sidebar || !btn) return;

  function zoomFactor() {
    var raw = String(getComputedStyle(document.documentElement).zoom || '1');
    var zoom = parseFloat(raw);
    if (raw.indexOf('%') !== -1) zoom = zoom / 100;
    return zoom > 0 ? zoom : 1;
  }

  function fitShell() {
    var zoom = zoomFactor();
    var height = Math.round(window.innerHeight / zoom);
    sidebar.style.height = height + 'px';
    if (overlay) overlay.style.height = height + 'px';
    document.documentElement.style.setProperty('--gm-shell-h', height + 'px');
  }

  function setOpen(open) {
    sidebar.classList.toggle('is-open', open);
    document.body.classList.toggle('sidebar-open', open);
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (overlay) overlay.hidden = !open;
  }

  function setProfile(open) {
    if (!profile) return;
    profile.hidden = !open;
    document.body.classList.toggle('profile-open', open);
    if (profileOpen) profileOpen.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (profileOpenTop) profileOpenTop.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open && profileClose) profileClose.focus();
  }

  fitShell();
  window.addEventListener('resize', fitShell);
  window.addEventListener('orientationchange', fitShell);

  btn.addEventListener('click', function () {
    setOpen(!sidebar.classList.contains('is-open'));
  });
  if (overlay) {
    overlay.addEventListener('click', function () {
      setOpen(false);
    });
  }
  if (profileOpen) {
    profileOpen.addEventListener('click', function () {
      setProfile(true);
    });
  }
  if (profileOpenTop) {
    profileOpenTop.addEventListener('click', function () {
      setProfile(true);
    });
  }
  if (profileClose) {
    profileClose.addEventListener('click', function () {
      setProfile(false);
    });
  }
  if (profile) {
    profile.addEventListener('click', function (e) {
      if (e.target === profile) setProfile(false);
    });
  }
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    if (profile && !profile.hidden) {
      setProfile(false);
      return;
    }
    setOpen(false);
  });
})();
