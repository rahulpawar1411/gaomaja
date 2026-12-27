(function () {
  var modal = document.getElementById('role-form');
  var openBtn = document.getElementById('role_form_open');
  var closeBtn = document.getElementById('role_form_close');
  var cancelBtn = document.getElementById('role_form_cancel');
  var nameInput = document.getElementById('role_name');
  if (!modal) return;

  function openForm() {
    modal.hidden = false;
    if (nameInput) nameInput.focus();
  }

  function closeForm() {
    modal.hidden = true;
  }

  if (openBtn) openBtn.addEventListener('click', openForm);
  if (closeBtn) closeBtn.addEventListener('click', closeForm);
  if (cancelBtn) cancelBtn.addEventListener('click', closeForm);
  modal.addEventListener('click', function (e) {
    if (e.target === modal) closeForm();
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !modal.hidden) closeForm();
  });

  modal.querySelectorAll('input[data-op]').forEach(function (box) {
    box.addEventListener('change', function () {
      var section = box.getAttribute('data-section') || '';
      var op = box.getAttribute('data-op') || '';
      var readBox = modal.querySelector('input[data-section="' + section + '"][data-op="read"]');
      if (!readBox) return;
      if (op !== 'read' && box.checked) {
        readBox.checked = true;
      }
      if (op === 'read' && !box.checked) {
        modal.querySelectorAll('input[data-section="' + section + '"]').forEach(function (item) {
          item.checked = false;
        });
      }
    });
  });

  if (!modal.hidden && nameInput) nameInput.focus();
})();
