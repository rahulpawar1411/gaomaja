(function () {
  const api = 'api/tasks.php';

  function el(id) {
    return document.getElementById(id);
  }

  async function loadAssignees() {
    const sel = el('assignee_id');
    if (!sel) return;
    const res = await fetch(api + '?action=assignees', {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
    });
    const data = await res.json();
    sel.innerHTML = '<option value="">-- निवडा --</option>';
    (data.items || []).forEach(function (p) {
      const opt = document.createElement('option');
      opt.value = p.id;
      opt.textContent = p.name + ' · ' + p.role_code + (p.village_name ? ' · ' + p.village_name : '');
      sel.appendChild(opt);
    });
    if (!(data.items || []).length && el('assign_msg')) {
      el('assign_msg').textContent = 'खालील पदावर user नाही — Location वरून जोडा.';
    }
  }

  document.addEventListener('DOMContentLoaded', function () {
    const form = el('form_assign');
    if (!form) return;
    loadAssignees();
    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      let payload = {
        action: 'create',
        assignee_id: Number(el('assignee_id').value),
        title: el('title').value.trim(),
        detail: el('detail').value.trim(),
        due_date: el('due_date') ? el('due_date').value : '',
        start_date: el('start_date') ? el('start_date').value : '',
        priority: el('priority') ? el('priority').value : 'normal',
      };
      if (!payload.assignee_id || !payload.title) {
        el('assign_msg').textContent = 'User आणि शीर्षक आवश्यक';
        return;
      }
      if (window.GM_csrf) payload = window.GM_csrf.withBody(payload);
      const res = await fetch(api, {
        method: 'POST',
        headers: window.GM_csrf ? window.GM_csrf.headers() : { 'Content-Type': 'application/json', Accept: 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify(payload),
      });
      const data = await res.json();
      if (!data.ok) {
        el('assign_msg').textContent = data.error || 'Failed';
        return;
      }
      el('title').value = '';
      el('detail').value = '';
      el('assign_msg').textContent = 'काम दिले — #' + data.id + ' · यादी refresh करा';
      location.href = 'tasks.php?scope=given';
    });
  });
})();
