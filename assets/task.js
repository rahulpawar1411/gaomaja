(function () {
  const api = 'api/tasks.php';
  const id = window.GM_TASK && window.GM_TASK.id;
  const meId = window.GM_TASK && window.GM_TASK.meId;

  function el(x) {
    return document.getElementById(x);
  }

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function photoHtml(path) {
    if (!path) return '';
    const p = String(path).replace(/\\/g, '/');
    if (p.indexOf('..') !== -1 || p.indexOf('uploads/') !== 0) return '';
    return (
      '<a class="note-photo" href="' +
      esc(p) +
      '" target="_blank" rel="noopener">' +
      '<img src="' +
      esc(p) +
      '" alt="नोंद फोटो" loading="lazy">' +
      '</a>'
    );
  }

  function renderUpdates(list) {
    const box = el('updates_list');
    if (!list || !list.length) {
      box.innerHTML = '<p class="muted">अजून दैनिक नोंद नाही.</p>';
      return;
    }
    box.innerHTML = list
      .map(function (u) {
        const mine = Number(u.user_id) === Number(meId);
        const kind = u.update_kind || 'note';
        const cls =
          'msg-bubble' +
          (mine ? ' is-mine' : ' is-theirs') +
          (kind === 'reply' ? ' is-reply' : '');
        const remarks = u.remarks
          ? '<p class="muted" style="margin:6px 0 0;white-space:pre-wrap">' + esc(u.remarks) + '</p>'
          : '';
        return (
          '<article class="' +
          cls +
          '">' +
          '<div class="task-meta"><strong>' +
          esc(u.work_date) +
          '</strong> · ' +
          esc(u.user_name) +
          ' (' +
          esc(u.role_code) +
          ')' +
          (kind === 'reply' ? ' <span class="pill">Reply</span>' : '') +
          '</div>' +
          '<p style="margin:8px 0 0;white-space:pre-wrap">' +
          esc(u.note) +
          '</p>' +
          remarks +
          photoHtml(u.photo_path) +
          '</article>'
        );
      })
      .join('');
    box.scrollTop = box.scrollHeight;
  }

  document.addEventListener('DOMContentLoaded', function () {
    el('form_status').addEventListener('submit', async function (e) {
      e.preventDefault();
      const body = window.GM_csrf
        ? window.GM_csrf.withBody({ action: 'status', id: id, status: el('status').value })
        : { action: 'status', id: id, status: el('status').value };
      const res = await fetch(api, {
        method: 'POST',
        headers: window.GM_csrf
          ? window.GM_csrf.headers()
          : { 'Content-Type': 'application/json', Accept: 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify(body),
      });
      const data = await res.json();
      el('status_msg').textContent = data.ok ? 'OK' : data.error || 'Error';
      if (data.ok) location.reload();
    });

    el('form_daily').addEventListener('submit', async function (e) {
      e.preventDefault();
      const kindEl = el('update_kind');
      const note = el('note').value.trim();
      const photoInput = el('photo');
      const hasPhoto = photoInput && photoInput.files && photoInput.files.length > 0;
      if (!note && !hasPhoto) {
        el('daily_msg').textContent = 'नोंद किंवा फोटो आवश्यक';
        return;
      }

      const fd = new FormData();
      fd.append('action', 'update');
      fd.append('id', String(id));
      fd.append('note', note);
      fd.append('remarks', el('remarks') ? el('remarks').value.trim() : '');
      fd.append('work_date', el('work_date').value);
      fd.append('update_kind', kindEl ? kindEl.value : 'note');
      if (window.GM_csrf) {
        fd.append('_csrf', window.GM_csrf.token());
      }
      if (hasPhoto) {
        fd.append('photo', photoInput.files[0]);
      }

      el('daily_msg').textContent = 'सेव्ह होत आहे…';
      const headers = { Accept: 'application/json' };
      if (window.GM_csrf) {
        headers['X-CSRF-Token'] = window.GM_csrf.token();
      }
      const res = await fetch(api, {
        method: 'POST',
        headers: headers,
        credentials: 'same-origin',
        body: fd,
      });
      const data = await res.json();
      if (!data.ok) {
        el('daily_msg').textContent = data.error || 'Error';
        return;
      }
      el('note').value = '';
      if (el('remarks')) el('remarks').value = '';
      if (photoInput) photoInput.value = '';
      el('daily_msg').textContent = 'नोंद जतन झाली';
      renderUpdates(data.updates || []);
    });
  });
})();
