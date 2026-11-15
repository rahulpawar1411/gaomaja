(function () {
  // पद (डेमो सारखे) — व्यवसाय category वेगळी
  let roles = [
    { code: 'MD', name_full: 'मॅनेजिंग डायरेक्टर (MD)', needs_biz: false },
    { code: 'ED', name_full: 'एक्झिक्युटिव्ह डायरेक्टर (ED)', needs_biz: true },
    { code: 'CC', name_full: 'सर्कल कोऑर्डिनेटर / असिस्टंट डायरेक्टर (CC)', needs_biz: false },
    { code: 'PD', name_full: 'पर्चेस डायरेक्टर (PD)', needs_biz: false },
    { code: 'FD', name_full: 'फिल्ड डायरेक्टर (FD)', needs_biz: false },
    { code: 'UGL', name_full: 'उद्योग ग्रुप लीडर (UGL)', needs_biz: false },
    { code: 'FARMER', name_full: 'शेतकरी उद्योजक / भागीदार (FARMER)', needs_biz: true },
    { code: 'US', name_full: 'उद्योग सखी / लाभार्थी महिला (US)', needs_biz: true },
  ];
  let bizList = [
    { code: 'GOAT', name_mr: 'शेळीपालन' },
    { code: 'POUL', name_mr: 'कुक्कुटपालन' },
    { code: 'DAIRY', name_mr: 'दुग्ध व्यवसाय' },
    { code: 'SHOP', name_mr: 'शॉपी व्यवसाय' },
  ];
  let childrenMap = {};

  const apiPeople = 'api/people.php';

  function el(id) {
    return document.getElementById(id);
  }

  function geoSelected() {
    const order = [
      'region', 'loksabha', 'district', 'vidhansabha', 'taluka',
      'panchayat_samiti', 'zp_circle', 'gram_panchayat', 'village',
    ];
    const out = {};
    order.forEach(function (level) {
      const s = el('sel_' + level);
      out[level] = s && s.value ? s.value : '';
      if (s && s.value && s.selectedIndex >= 0) {
        out[level + '_label'] = s.options[s.selectedIndex].text;
      }
    });
    return out;
  }

  function roleMeta(code) {
    return roles.find(function (r) { return r.code === code; }) || null;
  }

  function bizLabel(code) {
    const b = bizList.find(function (x) { return x.code === code; });
    return b ? b.name_mr : code;
  }

  function fillRoles() {
    const s = el('sel_role');
    if (!s) return;
    s.innerHTML = '<option value="">-- पद निवडा --</option>';
    roles.forEach(function (r) {
      const opt = document.createElement('option');
      opt.value = r.code;
      opt.textContent = r.label || r.name_full || r.code;
      s.appendChild(opt);
    });
  }

  function fillBiz() {
    const s = el('p_biz');
    if (!s) return;
    s.innerHTML = '<option value="">-- निवडा --</option>';
    bizList.forEach(function (b) {
      const opt = document.createElement('option');
      opt.value = b.code;
      opt.textContent = b.name_mr;
      s.appendChild(opt);
    });
  }

  async function loadRolesFromApi() {
    try {
      const res = await fetch(apiPeople + '?action=roles', { headers: { Accept: 'application/json' } });
      const data = await res.json();
      if (data.ok && (data.roles || []).length) {
        roles = data.roles;
        childrenMap = data.children_map || {};
        if ((data.biz || []).length) bizList = data.biz;
        fillRoles();
        fillBiz();
      }
    } catch (e) {
      fillRoles();
      fillBiz();
    }
  }

  function normalizeMobile(v) {
    let d = String(v == null ? '' : v).replace(/\D+/g, '');
    if (d.length >= 12 && d.indexOf('91') === 0) d = d.slice(2);
    if (d.length === 11 && d.charAt(0) === '0') d = d.slice(1);
    return d;
  }

  function formatMobile(v) {
    const d = normalizeMobile(v);
    if (!d) return '';
    return '+91 ' + d;
  }

  function personLabel(p) {
    const role = p.role_full || p.role_name || p.role_code || '';
    const biz = p.biz_code ? ' · ' + bizLabel(p.biz_code) : '';
    const mob = p.mobile ? ' · ' + formatMobile(p.mobile) : '';
    return (p.name || '—') + (role ? ' (' + role + ')' : '') + mob + biz;
  }

  function renderExistingUsers(list) {
    const box = el('existing_users');
    if (!box) return;
    if (!list || !list.length) {
      box.hidden = true;
      box.innerHTML = '';
      return;
    }
    box.hidden = false;
    box.innerHTML =
      '<strong>या गावात आधीचे users (' + list.length + '):</strong>' +
      '<ul class="existing-users-ul">' +
      list.map(function (p) {
        return '<li><b>' + escapeHtml(p.name || '—') + '</b>' +
          (p.role_full || p.role_code ? ' · ' + escapeHtml(p.role_full || p.role_code) : '') +
          (p.mobile ? ' · ' + escapeHtml(formatMobile(p.mobile)) : '') +
          (p.biz_code ? ' · ' + escapeHtml(bizLabel(p.biz_code)) : '') +
          '</li>';
      }).join('') +
      '</ul>';
  }

  function escapeHtml(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function setPeopleEnabled(on) {
    const box = el('people_box');
    if (!box) return;
    box.classList.toggle('is-disabled', !on);
    ['sel_role', 'sel_person', 'btn_add_person', 'p_name', 'p_mobile', 'p_gender', 'p_biz'].forEach(function (id) {
      const n = el(id);
      if (n) n.disabled = !on;
    });
    if (!on) {
      const sp = el('sel_person');
      if (sp) {
        sp.innerHTML = '<option value="">-- आधी गाँव निवडा --</option>';
      }
      el('people_msg').textContent = 'गाँव निवडल्यानंतर पद / व्यवसाय / user निवडा · जोडा';
      renderExistingUsers([]);
    }
  }

  async function loadPeople() {
    const geo = geoSelected();
    const role = el('sel_role').value;
    const sp = el('sel_person');
    if (!geo.village) {
      setPeopleEnabled(false);
      return;
    }
    setPeopleEnabled(true);

    // Village users (names) — role optional for existing list
    let url = apiPeople + '?village=' + encodeURIComponent(geo.village);
    if (role) url += '&role=' + encodeURIComponent(role);

    sp.innerHTML = '<option value="">लोड होत आहे...</option>';
    const res = await fetch(url, { headers: { Accept: 'application/json' } });
    const data = await res.json();
    const allVillage = data.all_village || data.items || [];
    renderExistingUsers(allVillage);

    if (!role) {
      sp.innerHTML = '<option value="">-- आधी पद निवडा --</option>';
      // Still allow picking from all village users by name
      if (allVillage.length) {
        sp.disabled = false;
        allVillage.forEach(function (p) {
          const opt = document.createElement('option');
          opt.value = p.id;
          opt.textContent = personLabel(p);
          sp.appendChild(opt);
        });
        el('people_msg').textContent = 'आधीचे users: ' + allVillage.map(function (p) { return p.name; }).join(', ');
      } else {
        sp.disabled = true;
        el('people_msg').textContent = 'या गावात अजून user नाही — खाली जोडा किंवा पद निवडा.';
      }
      return;
    }

    sp.disabled = false;
    sp.innerHTML = '';
    const ph = document.createElement('option');
    ph.value = '';
    const items = data.items || [];
    if (!data.ok || !items.length) {
      ph.textContent = '-- या पदावर user नाही · खाली जोडा --';
      sp.appendChild(ph);
      el('people_msg').textContent = 'या पदासाठी user नाही. खाली नवीन जोडा.';
      return;
    }
    ph.textContent = '-- निवडा · ' + items.length + ' user (नाव) --';
    sp.appendChild(ph);
    items.forEach(function (p) {
      const opt = document.createElement('option');
      opt.value = p.id;
      opt.textContent = personLabel(p);
      sp.appendChild(opt);
    });
    el('people_msg').textContent =
      'निवडा: ' + items.map(function (p) { return p.name; }).join(', ');
  }

  async function addPerson(e) {
    e.preventDefault();
    const geo = geoSelected();
    if (!geo.village) {
      alert('आधी गाँव निवडा');
      return;
    }
    const role = el('sel_role').value;
    const name = el('p_name').value.trim();
    const mobile = normalizeMobile(el('p_mobile').value || '');
    const gender = el('p_gender').value;
    const biz = el('p_biz') ? el('p_biz').value : '';
    if (!role) {
      alert('पद निवडा');
      return;
    }
    if (!name) {
      alert('नाव लिहा');
      return;
    }
    if (mobile.length !== 10) {
      alert('मोबाईल ठीक 10 अंक लिहा (+91 वेगळे) · आता: ' + mobile.length);
      return;
    }
    el('p_mobile').value = mobile;
    let payload = {
      role_code: role,
      name: name,
      mobile: mobile,
      gender: gender,
      biz_code: biz,
      village_lgd: geo.village,
      village_name: (geo.village_label || '').replace(/^\d+\s*-\s*/, ''),
      region_code: geo.region,
      loksabha_code: geo.loksabha,
      district_code: geo.district,
      vidhansabha_code: geo.vidhansabha,
      taluka_code: geo.taluka,
      panchayat_samiti_code: geo.panchayat_samiti,
      zp_circle_id: geo.zp_circle,
      gram_panchayat_code: geo.gram_panchayat,
    };
    if (window.GM_csrf) {
      payload = window.GM_csrf.withBody(payload);
    }
    const res = await fetch(apiPeople, {
      method: 'POST',
      headers: window.GM_csrf ? window.GM_csrf.headers() : { 'Content-Type': 'application/json', Accept: 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify(payload),
    });
    const data = await res.json();
    if (!data.ok) {
      alert(data.error || 'Save failed');
      return;
    }
    el('p_name').value = '';
    el('p_mobile').value = '';
    if (el('p_biz')) el('p_biz').value = '';
    el('people_msg').textContent = 'Save OK — आता list मधून निवडा';
    await loadPeople();
    if (data.id) {
      el('sel_person').value = String(data.id);
    }
    updateFinal();
  }

  function updateFinal() {
    const box = el('final_selection');
    if (!box) return;
    const geo = geoSelected();
    const roleSel = el('sel_role');
    const personSel = el('sel_person');
    const lines = [];
    if (geo.village) {
      lines.push('<strong>गाँव:</strong> ' + (geo.village_label || geo.village));
    }
    if (roleSel && roleSel.value) {
      lines.push('<strong>पद:</strong> ' + roleSel.options[roleSel.selectedIndex].text);
    }
    if (el('p_biz') && el('p_biz').value) {
      lines.push('<strong>व्यवसाय:</strong> ' + bizLabel(el('p_biz').value));
    }
    if (personSel && personSel.value) {
      lines.push('<strong>नाव / User:</strong> ' + personSel.options[personSel.selectedIndex].text);
    }
    box.innerHTML = lines.length
      ? lines.join('<br>')
      : '<span class="muted">गाँव → पद / व्यवसाय → user (नाव) निवडा</span>';
  }

  window.GaoMajaPeople = {
    onVillageChange: function () {
      const geo = geoSelected();
      if (geo.village) {
        setPeopleEnabled(true);
        el('sel_role').value = '';
        loadPeople();
        updateFinal();
      } else {
        setPeopleEnabled(false);
        updateFinal();
      }
    },
  };

  document.addEventListener('DOMContentLoaded', function () {
    loadRolesFromApi();
    setPeopleEnabled(false);
    el('sel_role').addEventListener('change', function () {
      loadPeople().then(updateFinal);
    });
    el('sel_person').addEventListener('change', updateFinal);
    if (el('p_biz')) el('p_biz').addEventListener('change', updateFinal);
    el('form_add_person').addEventListener('submit', addPerson);
  });
})();
