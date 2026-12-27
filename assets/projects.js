(function () {
  var modal = document.getElementById('project-form');
  var openBtn = document.getElementById('project_form_open');
  var closeBtn = document.getElementById('project_form_close');
  var cancelBtn = document.getElementById('project_form_cancel');
  var nameInput = document.getElementById('project_name');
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
})();
