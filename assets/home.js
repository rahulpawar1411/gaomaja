(function () {
  const api = 'api/tasks.php';
  const statusMr = { new: 'नवीन', in_progress: 'सुरू', stuck: 'अडकले', done: 'पूर्ण' };
  const headings = {
    mine: 'माझी कामे',
    given: 'मी दिलेली कामे',
    team: 'टीमची कामे',
    all: 'सर्व कामे',
  };
  let filter = 'mine';

  function el(id) {
    return document.getElementById(id);
  }

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function setTabUi() {
    el('tabs').querySelectorAll('.tab').forEach(function (t) {
      t.classList.toggle('is-on', t.getAttribute('data-filter') === filter);
    });
    const h = el('list_heading');
    if (h) h.textContent = headings[filter] || 'कामांची यादी';
  }

  function renderList(items) {
    const box = el('task_list');
    if (!items.length) {
      if (filter === 'given') {
        box.innerHTML = '<div class="alert ok"><p><strong>अजून दिलेली कामे नाहीत.</strong></p><p>खाली “नवीन काम द्या” भरा — नंतर येथे यादी दिसेल.</p></div>';
      } else if (filter === 'mine') {
        box.innerHTML = '<p class="muted">तुम्हाला अजून काम दिलेले नाही.</p>';
      } else {
        box.innerHTML = '<p class="muted">या यादीत काम नाही.</p>';
      }
      return;
    }
    box.innerHTML = items.map(function (t) {
      const mine = Number(t.assignee_id) === Number(window.GM_HOME.meId);
      const tag = mine
        ? 'तुम्हाला दिले · देणारे: ' + (t.assignor_name || '')
        : ('दिले → ' + (t.assignee_name || '') + (t.assignee_mobile ? ' · +91 ' + String(t.assignee_mobile).replace(/\D+/g, '').slice(-10) : ''));
      return (
        '<a class="task-card" href="task.php?id=' + t.id + '">' +
          '<div class="task-top">' +
            '<strong>#' + t.id + ' · ' + esc(t.title) + '</strong>' +
            '<span class="pill status-' + esc(t.status) + '">' + esc(statusMr[t.status] || t.status) + '</span>' +
          '</div>' +
          '<div class="task-meta">' + esc(tag) +
            (t.due_date ? ' · मुदत ' + esc(t.due_date) : '') +
            (t.assignee_role_full ? ' · ' + esc(t.assignee_role_full) : '') +
          '</div>' +
        '</a>'
      );
    }).join('');
  }

  async function load() {
    setTabUi();
    el('task_list').innerHTML = '<p class="muted">लोड...</p>';
    const res = await fetch(api + '?filter=' + encodeURIComponent(filter), {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
    });
    const data = await res.json();
    if (!data.ok) {
      el('task_list').innerHTML = '<p class="alert err">' + esc(data.error || 'Error') + '</p>';
      return;
    }
    const c = data.counts || {};
    el('c_mine').textContent = c.mine != null ? c.mine : '—';
    if (el('c_given')) el('c_given').textContent = c.given != null ? c.given : '—';
    el('c_new').textContent = c.new != null ? c.new : '—';
    el('c_stuck').textContent = c.stuck != null ? c.stuck : '—';
    renderList(data.items || []);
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
    if (!(data.items || []).length) {
      el('assign_msg').textContent = 'खालील पदावर user नाही — आधी Location वरून जोडा.';
    }
  }

  document.addEventListener('DOMContentLoaded', function () {
    el('tabs').addEventListener('click', function (e) {
      const btn = e.target.closest('[data-filter]');
      if (!btn) return;
      filter = btn.getAttribute('data-filter');
      load();
    });

    const form = el('form_assign');
    if (form) {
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
        el('assign_msg').textContent = 'काम दिले — #' + data.id;
        filter = 'given';
        load();
      });
    }

    load();
  });
})();
