(function () {
  /**
   * Strict parent → child cascade:
   * Select A → load only A's children into next dropdown
   * Select B → load only B's children into next … and so on
   */
  const order = [
    'region',
    'loksabha',
    'district',
    'vidhansabha',
    'taluka',
    'panchayat_samiti',
    'zp_circle',
    'gram_panchayat',
    'village',
  ];

  const optionalEmptySkip = {
    panchayat_samiti: true,
    zp_circle: true,
    gram_panchayat: true,
  };

  const labels = {
    region: 'रिजन',
    loksabha: 'लोकसभा',
    district: 'जिल्हा',
    vidhansabha: 'विधानसभा',
    taluka: 'तालुका',
    panchayat_samiti: 'पंचायत समिती',
    zp_circle: 'ZP सर्कल',
    gram_panchayat: 'ग्राम पंचायत',
    village: 'गाव',
  };

  const apiBase = document.body.dataset.api || 'api/children.php';
  const preselect = Object.assign({}, window.GM_CASCADE_PRESELECT || {});
  let reqSeq = 0;
  let restoring = false;

  function el(id) {
    return document.getElementById(id);
  }

  function selected() {
    const out = {};
    order.forEach(function (level) {
      const s = el('sel_' + level);
      out[level] = s && s.value ? s.value : '';
    });
    return out;
  }

  function emitChange() {
    document.dispatchEvent(new CustomEvent('gaomaja:cascade', { detail: selected() }));
  }

  function clearFrom(startIndex) {
    for (let i = startIndex; i < order.length; i++) {
      const s = el('sel_' + order[i]);
      if (!s) continue;
      s.innerHTML = '<option value="">-- Select --</option>';
      s.disabled = true;
      s.classList.remove('is-loading', 'is-empty');
      const wrap = s.closest('.loc-field');
      if (wrap) wrap.classList.remove('is-fetching');
    }
  }

  function fillSelect(level, items, emptyMsg) {
    const s = el('sel_' + level);
    if (!s) return Promise.resolve(false);
    const wrap = fieldWrap(level);
    s.classList.remove('is-loading');
    if (wrap) wrap.classList.remove('is-fetching');
    if (!items || items.length === 0) {
      s.innerHTML = '';
      const ph = document.createElement('option');
      ph.value = '';
      ph.textContent = emptyMsg || '-- Not available in master --';
      s.appendChild(ph);
      s.disabled = true;
      s.classList.add('is-empty');
      return Promise.resolve(false);
    }
    const placeholder = '-- Select · ' + items.length + ' records --';
    const filled = window.GMLazy && typeof window.GMLazy.fillSelect === 'function'
      ? window.GMLazy.fillSelect(s, items, placeholder)
      : Promise.resolve().then(function () {
          s.innerHTML = '';
          const ph = document.createElement('option');
          ph.value = '';
          ph.textContent = placeholder;
          s.appendChild(ph);
          items.forEach(function (item) {
            const opt = document.createElement('option');
            opt.value = item.value;
            opt.textContent = item.label || item.value;
            s.appendChild(opt);
          });
          return true;
        });
    return filled.then(function () {
      s.disabled = false;
      s.classList.remove('is-empty');
      return true;
    });
  }

  function setLoading(level) {
    const s = el('sel_' + level);
    if (!s) return;
    const wrap = fieldWrap(level);
    s.disabled = true;
    s.classList.add('is-loading');
    if (wrap) wrap.classList.add('is-fetching');
    s.innerHTML = '<option value="">Loading...</option>';
  }

  function queryFor(level) {
    const f = selected();
    const params = new URLSearchParams({ level: level });
    order.forEach(function (k) {
      if (f[k]) params.set(k, f[k]);
    });
    return apiBase + '?' + params.toString();
  }

  async function fetchLevel(level, seq) {
    const request = window.GMLazy && typeof window.GMLazy.fetchJson === 'function'
      ? window.GMLazy.fetchJson(queryFor(level))
      : fetch(queryFor(level), { headers: { Accept: 'application/json' } }).then(function (res) { return res.json(); });
    const data = await request;
    if (seq !== reqSeq) return null;
    if (!data.ok) {
      console.error(level, data.error || 'load failed');
      return [];
    }
    return data.items || [];
  }

  async function applyPreselect(level) {
    const want = preselect[level] || '';
    if (!want) return false;
    const s = el('sel_' + level);
    if (!s || s.disabled) return false;
    s.value = want;
    if (s.value !== want) return false;
    preselect[level] = '';
    return true;
  }

  /**
   * Load exactly the next dropdown based on all current selections.
   * If that level is empty and optional, try the following one.
   */
  async function loadNextAfter(fromIndex) {
    const seq = ++reqSeq;
    clearFrom(fromIndex + 1);
    updateResult();

    const parent = el('sel_' + order[fromIndex]);
    if (!parent || !parent.value) return;

    let i = fromIndex + 1;
    while (i < order.length) {
      if (seq !== reqSeq) return;
      const level = order[i];

      setLoading(level);
      const items = await fetchLevel(level, seq);
      if (items === null) return;

      const hasData = await fillSelect(level, items);
      updateResult();

      if (hasData) {
        if (restoring && (await applyPreselect(level))) {
          await loadNextAfter(i);
        }
        return;
      }

      if (optionalEmptySkip[level]) {
        i += 1;
        continue;
      }

      return;
    }
  }

  function fieldWrap(level) {
    const s = el('sel_' + level);
    return s ? s.closest('.loc-field') : null;
  }

  function refreshFieldStates() {
    let selectedCount = 0;
    let currentSet = false;
    order.forEach(function (level) {
      const s = el('sel_' + level);
      const wrap = fieldWrap(level);
      if (!s || !wrap) return;
      wrap.classList.remove('is-current', 'is-done', 'is-wait', 'is-empty-level');
      if (s.value) {
        wrap.classList.add('is-done');
        selectedCount += 1;
        return;
      }
      if (s.classList.contains('is-empty')) {
        wrap.classList.add('is-empty-level');
        return;
      }
      if (!s.disabled && !currentSet) {
        wrap.classList.add('is-current');
        currentSet = true;
        return;
      }
      wrap.classList.add('is-wait');
    });
    const progress = el('loc_progress');
    if (progress) progress.textContent = selectedCount + ' / ' + order.length;
  }

  function updateResult() {
    const box = el('selection_result');
    const chips = [];
    order.forEach(function (level) {
      const s = el('sel_' + level);
      if (s && s.value) {
        const text = s.options[s.selectedIndex].text;
        chips.push('<span class="loc-chip"><em>' + labels[level] + '</em>' + text + '</span>');
      } else if (s && s.classList.contains('is-empty')) {
        chips.push('<span class="loc-chip is-skip"><em>' + labels[level] + '</em>Not in master</span>');
      }
    });
    if (box) {
      box.innerHTML = chips.length
        ? '<div class="loc-path">' + chips.join('') + '</div>'
        : '<span class="muted">Select from Region downward. The selected path will appear here.</span>';
    }
    refreshFieldStates();

    emitChange();

    if (window.GaoMajaPeople && typeof window.GaoMajaPeople.onVillageChange === 'function') {
      window.GaoMajaPeople.onVillageChange();
    }
  }

  order.forEach(function (level, index) {
    const s = el('sel_' + level);
    if (!s) return;
    s.addEventListener('change', function () {
      if (!restoring) {
        Object.keys(preselect).forEach(function (k) {
          preselect[k] = '';
        });
      }
      loadNextAfter(index);
    });
  });

  document.querySelectorAll('form').forEach(function (form) {
    if (!form.querySelector('#sel_region')) return;
    form.addEventListener('submit', function () {
      order.forEach(function (level) {
        const s = el('sel_' + level);
        if (s) s.disabled = false;
      });
    });
  });

  async function resetCascade() {
    Object.keys(preselect).forEach(function (k) {
      preselect[k] = '';
    });
    restoring = false;
    setLoading('region');
    const seq = ++reqSeq;
    clearFrom(1);
    const items = await fetchLevel('region', seq);
    if (items === null) return;
    await fillSelect('region', items);
    updateResult();
  }

  const resetBtn = el('loc_reset');
  if (resetBtn) {
    resetBtn.addEventListener('click', function () {
      resetCascade();
    });
  }

  (async function init() {
    setLoading('region');
    const seq = ++reqSeq;
    const items = await fetchLevel('region', seq);
    if (items === null) return;
    await fillSelect('region', items);
    restoring = true;
    if (await applyPreselect('region')) {
      await loadNextAfter(0);
    } else {
      updateResult();
    }
    restoring = false;
  })();
})();
