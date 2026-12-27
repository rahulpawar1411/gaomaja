(function () {
  var modal = document.getElementById('daily_modal');
  var msg = document.getElementById('daily_modal_msg');
  var meta = document.getElementById('daily_modal_meta');
  var filesBox = document.getElementById('daily_modal_files');
  var closeBtn = document.getElementById('daily_modal_close');
  var dateFilter = document.getElementById('daily_date_filter');
  var fileInput = document.getElementById('daily_files');
  var fileList = document.getElementById('daily_file_list');
  var detailsToggle = document.getElementById('task_details_toggle');
  var detailsPanel = document.getElementById('task_details');

  function close() {
    if (modal) modal.hidden = true;
  }

  function renderModalFiles(raw) {
    if (!filesBox) return;
    filesBox.innerHTML = '';
    var files = [];
    try {
      files = JSON.parse(raw || '[]');
    } catch (e) {
      files = [];
    }
    if (!files.length) {
      filesBox.hidden = true;
      return;
    }
    files.forEach(function (file) {
      var href = 'task_file.php?id=' + encodeURIComponent(file.id);
      var link = document.createElement('a');
      if (file.image) {
        link.className = 'tm-attach-image';
        link.href = href + '&view=1';
        link.target = '_blank';
        link.rel = 'noopener';
        var img = document.createElement('img');
        img.src = href + '&view=1';
        img.alt = file.name || 'Image';
        link.appendChild(img);
      } else {
        link.className = 'tm-attach';
        link.href = href;
        link.textContent = file.name || 'Download file';
      }
      filesBox.appendChild(link);
    });
    filesBox.hidden = false;
  }

  document.querySelectorAll('.gm-daily-view-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (meta) meta.textContent = btn.getAttribute('data-meta') || '';
      if (msg) msg.textContent = btn.getAttribute('data-message') || '';
      renderModalFiles(btn.getAttribute('data-files') || '[]');
      if (modal) modal.hidden = false;
    });
  });
  if (closeBtn) closeBtn.addEventListener('click', close);
  if (modal) {
    modal.addEventListener('click', function (e) {
      if (e.target === modal) close();
    });
  }

  if (dateFilter) {
    dateFilter.addEventListener('change', function () {
      var taskId = dateFilter.getAttribute('data-task-id') || '';
      var date = dateFilter.value || '';
      var url = 'task_view.php?id=' + encodeURIComponent(taskId);
      if (date) url += '&date=' + encodeURIComponent(date);
      window.location.href = url;
    });
  }

  if (detailsToggle && detailsPanel) {
    detailsToggle.addEventListener('click', function () {
      var open = detailsToggle.getAttribute('aria-expanded') === 'true';
      detailsToggle.setAttribute('aria-expanded', open ? 'false' : 'true');
      detailsToggle.setAttribute('title', open ? 'Show task details' : 'Hide task details');
      detailsPanel.hidden = open;
      var label = detailsToggle.querySelector('.tm-sr-only');
      if (label) label.textContent = open ? 'Show task details' : 'Hide task details';
    });
  }

  if (fileInput && fileList) {
    fileInput.addEventListener('change', function () {
      fileList.innerHTML = '';
      var files = Array.prototype.slice.call(fileInput.files || []);
      if (!files.length) {
        fileList.hidden = true;
        return;
      }
      files.forEach(function (file) {
        var item = document.createElement('li');
        item.textContent = file.name;
        fileList.appendChild(item);
      });
      fileList.hidden = false;
    });
  }
})();
