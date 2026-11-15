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

  // Immediate previous level(s) that MUST be selected before this loads
  // (empty-unavailable previous can be skipped for optional rural levels)
  const immediateParent = {
    loksabha: 'region',
    district: 'loksabha',
    vidhansabha: 'district',
    taluka: 'vidhansabha',
    panchayat_samiti: 'taluka',
    zp_circle: 'taluka', // also uses PS if selected
    gram_panchayat: 'zp_circle',
    village: 'gram_panchayat',
  };

  // Urban areas (Mumbai etc.) often have no PS / ZP circle / GP in master.
  // Skip empty ones and continue to next (village can still load from taluka).
  const optionalEmptySkip = {
    panchayat_samiti: true,
    zp_circle: true,
    gram_panchayat: true,
  };

  const labels = {
    region: 'रिजन',
    loksabha: 'लोकसभा',
    district: 'जिला',
    vidhansabha: 'विधानसभा',
    taluka: 'तालुका',
    panchayat_samiti: 'पंचायत_समिति',
    zp_circle: 'सर्कल',
    gram_panchayat: 'ग्रामपंचायत',
    village: 'गाँव',
  };

  const apiBase = document.body.dataset.api || 'api/children.php';
  let reqSeq = 0;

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

  function clearFrom(startIndex) {
    for (let i = startIndex; i < order.length; i++) {
      const s = el('sel_' + order[i]);
      if (!s) continue;
      s.innerHTML = '<option value="">-- निवडा --</option>';
      s.disabled = true;
      s.classList.remove('is-loading', 'is-empty');
    }
  }

  function fillSelect(level, items, emptyMsg) {
    const s = el('sel_' + level);
    if (!s) return false;
    s.classList.remove('is-loading');
    s.innerHTML = '';
    const ph = document.createElement('option');
    ph.value = '';
    if (!items || items.length === 0) {
      ph.textContent = emptyMsg || '-- उपलब्ध नाही (master मध्ये नाही) --';
      s.appendChild(ph);
      s.disabled = true;
      s.classList.add('is-empty');
      return false;
    }
    ph.textContent = '-- निवडा · ' + items.length + ' नोंदी --';
    s.appendChild(ph);
    items.forEach(function (item) {
      const opt = document.createElement('option');
      opt.value = item.value;
      opt.textContent = item.label || item.value;
      s.appendChild(opt);
    });
    s.disabled = false;
    s.classList.remove('is-empty');
    return true;
  }

  function setLoading(level) {
    const s = el('sel_' + level);
    if (!s) return;
    s.disabled = true;
    s.classList.add('is-loading');
    s.innerHTML = '<option value="">लोड होत आहे...</option>';
  }

  function queryFor(level) {
    const f = selected();
    const params = new URLSearchParams({ level: level });
    // Always send FULL previous chain so API filters correctly
    order.forEach(function (k) {
      if (f[k]) params.set(k, f[k]);
    });
    return apiBase + '?' + params.toString();
  }

  async function fetchLevel(level, seq) {
    const res = await fetch(queryFor(level), { headers: { Accept: 'application/json' } });
    if (seq !== reqSeq) return null;
    const data = await res.json();
    if (seq !== reqSeq) return null;
    if (!data.ok) {
      console.error(level, data.error || 'load failed');
      return [];
    }
    return data.items || [];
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

      // Special: ग्रामपंचायत can load after सर्कल OR after तालुका if circle empty
      // village can load after GP OR after circle/taluka if GP empty
      setLoading(level);
      const items = await fetchLevel(level, seq);
      if (items === null) return;

      const hasData = fillSelect(level, items);
      updateResult();

      if (hasData) {
        // Wait for user to pick this level before going further
        return;
      }

      // No data — skip only if optional, else stop chain
      if (optionalEmptySkip[level]) {
        i += 1;
        continue;
      }

      // Non-optional empty: stop (user sees उपलब्ध नाही)
      return;
    }
  }

  function updateResult() {
    const box = el('selection_result');
    if (!box) return;
    const lines = [];
    order.forEach(function (level) {
      const s = el('sel_' + level);
      if (s && s.value) {
        const text = s.options[s.selectedIndex].text;
        lines.push('<strong>' + labels[level] + ':</strong> ' + text);
      } else if (s && s.classList.contains('is-empty')) {
        lines.push('<span class="muted">' + labels[level] + ': master मध्ये नाही (शहरी/रिक्त)</span>');
      }
    });
    box.innerHTML = lines.length
      ? lines.join('<br>')
      : '<span class="muted">रिजन पासून क्रमाने निवडा — प्रत्येक dropdown मागील निवडीनुसार येईल</span>';

    if (window.GaoMajaPeople && typeof window.GaoMajaPeople.onVillageChange === 'function') {
      window.GaoMajaPeople.onVillageChange();
    }
  }

  order.forEach(function (level, index) {
    const s = el('sel_' + level);
    if (!s) return;
    s.addEventListener('change', function () {
      loadNextAfter(index);
    });
  });

  (async function init() {
    setLoading('region');
    const seq = ++reqSeq;
    const items = await fetchLevel('region', seq);
    if (items === null) return;
    fillSelect('region', items);
    updateResult();
  })();
})();
