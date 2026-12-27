(function () {
  var modal = document.getElementById('task-form');
  var openBtn = document.getElementById('task_form_open');
  var closeBtn = document.getElementById('task_form_close');
  var cancelBtn = document.getElementById('task_form_cancel');
  var titleInput = document.getElementById('task_title');
  var users = Array.isArray(window.GM_TASK_USERS) ? window.GM_TASK_USERS : [];
  var selected = {
    to: Array.isArray(window.GM_TASK_TO) ? window.GM_TASK_TO.map(Number) : [],
    cc: Array.isArray(window.GM_TASK_CC) ? window.GM_TASK_CC.map(Number) : []
  };
  if (!modal) return;

  function userById(id) {
    for (var i = 0; i < users.length; i++) {
      if (Number(users[i].id) === Number(id)) return users[i];
    }
    return null;
  }

  function picker(role) {
    return modal.querySelector('.tm-picker[data-role="' + role + '"]');
  }

  function closeMenus(exceptRole) {
    modal.querySelectorAll('.tm-picker').forEach(function (box) {
      if (exceptRole && box.getAttribute('data-role') === exceptRole) return;
      var menu = box.querySelector('.tm-picker-menu');
      if (menu) {
        menu.hidden = true;
        menu.classList.remove('is-up');
      }
      box.classList.remove('is-open');
    });
  }

  function syncFields(role) {
    var box = picker(role);
    if (!box) return;
    var fields = box.querySelector('.tm-picker-fields');
    fields.innerHTML = '';
    selected[role].forEach(function (id) {
      var input = document.createElement('input');
      input.type = 'hidden';
      input.name = role === 'to' ? 'to_user_ids[]' : 'cc_user_ids[]';
      input.value = String(id);
      fields.appendChild(input);
    });
  }

  function renderChips(role) {
    var box = picker(role);
    if (!box) return;
    var chips = box.querySelector('.tm-picker-chips');
    chips.innerHTML = '';
    selected[role].forEach(function (id) {
      var user = userById(id);
      if (!user) return;
      var chip = document.createElement('span');
      chip.className = 'tm-picker-chip';
      chip.innerHTML = '<b></b><button type="button" aria-label="Remove">&times;</button>';
      chip.querySelector('b').textContent = user.name;
      chip.querySelector('button').addEventListener('click', function () {
        selected[role] = selected[role].filter(function (item) { return Number(item) !== Number(id); });
        renderPicker(role);
      });
      chips.appendChild(chip);
    });
  }

  function renderMenu(role) {
    var box = picker(role);
    if (!box) return;
    var search = box.querySelector('.tm-picker-search');
    var menu = box.querySelector('.tm-picker-menu');
    var query = (search.value || '').trim().toLowerCase();
    menu.innerHTML = '';
    var matches = users.filter(function (user) {
      if (selected[role].indexOf(Number(user.id)) !== -1) return false;
      if (!query) return true;
      var hay = (user.name + ' ' + user.mobile).toLowerCase();
      return hay.indexOf(query) !== -1;
    });
    if (!matches.length) {
      var empty = document.createElement('div');
      empty.className = 'tm-picker-empty';
      empty.textContent = users.length ? 'No matching users' : 'No users available';
      menu.appendChild(empty);
    } else {
      matches.forEach(function (user) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'tm-picker-option';
        btn.innerHTML = '<strong></strong><small></small>';
        btn.querySelector('strong').textContent = user.name;
        btn.querySelector('small').textContent = user.mobile;
        btn.addEventListener('click', function () {
          addUser(role, Number(user.id));
          search.value = '';
          search.focus();
          renderMenu(role);
        });
        menu.appendChild(btn);
      });
    }
    menu.hidden = false;
    box.classList.add('is-open');
    menu.classList.remove('is-up');
    var boxRect = box.getBoundingClientRect();
    var spaceBelow = window.innerHeight - boxRect.bottom;
    if (spaceBelow < 190 && boxRect.top > 190) {
      menu.classList.add('is-up');
    }
  }

  function addUser(role, id) {
    var other = role === 'to' ? 'cc' : 'to';
    selected[other] = selected[other].filter(function (item) { return Number(item) !== Number(id); });
    if (selected[role].indexOf(Number(id)) === -1) {
      selected[role].push(Number(id));
    }
    renderPicker('to');
    renderPicker('cc');
  }

  function renderPicker(role) {
    renderChips(role);
    syncFields(role);
  }

  function bindPicker(role) {
    var box = picker(role);
    if (!box) return;
    var search = box.querySelector('.tm-picker-search');
    search.addEventListener('focus', function () {
      closeMenus(role);
      renderMenu(role);
    });
    search.addEventListener('input', function () {
      closeMenus(role);
      renderMenu(role);
    });
    search.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        box.querySelector('.tm-picker-menu').hidden = true;
      }
    });
    renderPicker(role);
  }

  function openForm() {
    modal.hidden = false;
    if (titleInput) titleInput.focus();
  }

  function closeForm() {
    modal.hidden = true;
    closeMenus();
  }

  bindPicker('to');
  bindPicker('cc');

  if (openBtn) openBtn.addEventListener('click', openForm);
  if (closeBtn) closeBtn.addEventListener('click', closeForm);
  if (cancelBtn) cancelBtn.addEventListener('click', closeForm);
  modal.addEventListener('click', function (e) {
    if (e.target === modal) closeForm();
    if (!e.target.closest('.tm-picker')) closeMenus();
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !modal.hidden) closeForm();
  });
})();
