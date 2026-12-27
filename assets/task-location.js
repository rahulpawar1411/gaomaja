(function () {
  var form = document.getElementById('task_create_form');
  if (!form) return;

  var order = [
    'region',
    'loksabha',
    'district',
    'vidhansabha',
    'taluka',
    'panchayat_samiti',
    'zp_circle',
    'gram_panchayat',
    'village'
  ];
  var optionalEmptySkip = {
    panchayat_samiti: true,
    zp_circle: true,
    gram_panchayat: true
  };
  var labels = {
    region: 'Region',
    loksabha: 'Lok Sabha',
    district: 'District',
    vidhansabha: 'Vidhan Sabha',
    taluka: 'Taluka',
    panchayat_samiti: 'Panchayat Samiti',
    zp_circle: 'ZP Circle',
    gram_panchayat: 'Gram Panchayat',
    village: 'Village'
  };
  var apiBase = document.body.dataset.api || 'api/children.php';
  var preselect = Object.assign({}, window.GM_TASK_LOCATION || {});
  var reqSeq = 0;
  var restoring = false;

  function el(level) {
    return document.getElementById('task_sel_' + level);
  }

  function selected() {
    var out = {};
    order.forEach(function (level) {
      var s = el(level);
      out[level] = s && s.value ? s.value : '';
    });
    return out;
  }

  function clearFrom(startIndex) {
    for (var i = startIndex; i < order.length; i++) {
      var s = el(order[i]);
      if (!s) continue;
      s.innerHTML = '<option value="">-- Select ' + labels[order[i]] + ' --</option>';
      s.disabled = true;
      s.classList.remove('is-loading');
    }
  }

  function fillSelect(level, items) {
    var s = el(level);
    if (!s) return Promise.resolve(false);
    s.classList.remove('is-loading');
    if (!items || !items.length) {
      s.innerHTML = '';
      var empty = document.createElement('option');
      empty.value = '';
      empty.textContent = '-- Not available --';
      s.appendChild(empty);
      s.disabled = true;
      return Promise.resolve(false);
    }
    var placeholder = '-- Select ' + labels[level] + ' --';
    var filled = window.GMLazy && typeof window.GMLazy.fillSelect === 'function'
      ? window.GMLazy.fillSelect(s, items, placeholder)
      : Promise.resolve().then(function () {
          s.innerHTML = '';
          var ph = document.createElement('option');
          ph.value = '';
          ph.textContent = placeholder;
          s.appendChild(ph);
          items.forEach(function (item) {
            var opt = document.createElement('option');
            opt.value = item.value;
            opt.textContent = item.label || item.value;
            s.appendChild(opt);
          });
          return true;
        });
    return filled.then(function () {
      s.disabled = false;
      return true;
    });
  }

  function setLoading(level) {
    var s = el(level);
    if (!s) return;
    s.disabled = true;
    s.classList.add('is-loading');
    s.innerHTML = '<option value="">Loading...</option>';
  }

  function queryFor(level) {
    var f = selected();
    var params = new URLSearchParams({ level: level });
    order.forEach(function (k) {
      if (f[k]) params.set(k, f[k]);
    });
    return apiBase + '?' + params.toString();
  }

  function fetchLevel(level, seq) {
    var request = window.GMLazy && typeof window.GMLazy.fetchJson === 'function'
      ? window.GMLazy.fetchJson(queryFor(level))
      : fetch(queryFor(level), { headers: { Accept: 'application/json' } }).then(function (res) { return res.json(); });
    return request.then(function (data) {
        if (seq !== reqSeq) return null;
        if (!data.ok) return [];
        return data.items || [];
      });
  }

  function applyPreselect(level) {
    var want = preselect[level] || '';
    if (!want) return false;
    var s = el(level);
    if (!s || s.disabled) return false;
    s.value = want;
    if (s.value !== want) return false;
    preselect[level] = '';
    return true;
  }

  function updatePath() {
    var box = document.getElementById('task_loc_path');
    if (!box) return;
    var names = [];
    order.forEach(function (level) {
      var s = el(level);
      if (s && s.value && s.selectedIndex >= 0) {
        names.push(s.options[s.selectedIndex].text);
      }
    });
    box.textContent = names.length ? names.join(' → ') : 'No location selected';
  }

  function loadNextAfter(fromIndex) {
    var seq = ++reqSeq;
    clearFrom(fromIndex + 1);
    updatePath();
    var parent = el(order[fromIndex]);
    if (!parent || !parent.value) return Promise.resolve();

    var i = fromIndex + 1;
    function step() {
      if (seq !== reqSeq || i >= order.length) return Promise.resolve();
      var level = order[i];
      setLoading(level);
      return fetchLevel(level, seq).then(function (items) {
        if (items === null) return;
        return fillSelect(level, items).then(function (hasData) {
          updatePath();
          if (hasData) {
            if (restoring && applyPreselect(level)) {
              return loadNextAfter(i);
            }
            return;
          }
          if (optionalEmptySkip[level]) {
            i += 1;
            return step();
          }
        });
      });
    }
    return step();
  }

  order.forEach(function (level, index) {
    var s = el(level);
    if (!s) return;
    s.addEventListener('change', function () {
      if (!restoring) {
        Object.keys(preselect).forEach(function (k) { preselect[k] = ''; });
      }
      loadNextAfter(index);
    });
  });

  form.addEventListener('submit', function () {
    order.forEach(function (level) {
      var s = el(level);
      if (s) s.disabled = false;
    });
  });

  setLoading('region');
  var seq = ++reqSeq;
  fetchLevel('region', seq).then(function (items) {
    if (items === null) return;
    return fillSelect('region', items).then(function () {
      restoring = true;
      if (applyPreselect('region')) {
        return loadNextAfter(0).then(function () {
          restoring = false;
          updatePath();
        });
      }
      restoring = false;
      updatePath();
    });
  });
})();
