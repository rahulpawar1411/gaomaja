(function () {
  var form = document.getElementById('loc_add_form');
  if (!form) return;

  var levelSel = document.getElementById('add_level');
  var parentBox = document.getElementById('add_parent_summary');
  var eciField = document.getElementById('add_eci_wrap');
  var hqField = document.getElementById('add_hq_wrap');
  var order = [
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
  var labels = {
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
  var parentNeed = {
    region: [],
    loksabha: [],
    district: ['region', 'loksabha'],
    vidhansabha: ['district', 'loksabha'],
    taluka: ['district', 'vidhansabha'],
    panchayat_samiti: ['district', 'taluka'],
    zp_circle: ['district', 'taluka'],
    gram_panchayat: ['district', 'taluka'],
    village: ['district', 'taluka', 'gram_panchayat'],
  };

  function selectedChain() {
    var out = {};
    order.forEach(function (level) {
      var s = document.getElementById('sel_' + level);
      out[level] = s && s.value ? s.value : '';
    });
    return out;
  }

  function fillParents(chain) {
    order.forEach(function (level) {
      var input = document.getElementById('add_parent_' + level);
      if (input) input.value = chain[level] || '';
    });
    renderSummary(chain);
  }

  function renderSummary(chain) {
    if (!parentBox) return;
    var level = levelSel.value;
    var need = parentNeed[level] || [];
    if (!need.length) {
      parentBox.innerHTML = '<span class="muted">No parent location is required for this choice.</span>';
      return;
    }
    var missing = [];
    var chips = [];
    need.forEach(function (p) {
      var code = chain[p] || '';
      var sel = document.getElementById('sel_' + p);
      var text = code && sel && sel.selectedIndex >= 0 ? sel.options[sel.selectedIndex].text : '';
      if (!code) {
        if (p !== 'gram_panchayat') missing.push(labels[p]);
      } else {
        chips.push('<span class="loc-chip"><em>' + labels[p] + '</em>' + (text || code) + '</span>');
      }
    });
    parentBox.innerHTML = chips.length ? '<div class="loc-path">' + chips.join('') + '</div>' : '';
    if (missing.length) {
      parentBox.innerHTML += '<p class="muted" style="margin:8px 0 0">Select ' + missing.join(', ') + ' in Location selection first.</p>';
    } else if (level === 'village' && !(chain.gram_panchayat || '')) {
      parentBox.innerHTML += '<p class="muted" style="margin:8px 0 0">If a Gram Panchayat is selected, the new village will appear under that GP.</p>';
    }
  }

  function syncLevelUi() {
    var level = levelSel.value;
    if (eciField) eciField.hidden = !(level === 'loksabha' || level === 'vidhansabha');
    if (hqField) hqField.hidden = level !== 'region';
    fillParents(selectedChain());
  }

  levelSel.addEventListener('change', syncLevelUi);
  document.addEventListener('gaomaja:cascade', function (e) {
    fillParents(e.detail || selectedChain());
  });
  var useBtn = document.getElementById('add_use_selection');
  if (useBtn) {
    useBtn.addEventListener('click', function () {
      fillParents(selectedChain());
    });
  }
  syncLevelUi();
})();
