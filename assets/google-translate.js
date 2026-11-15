(function () {
  'use strict';

  var STORAGE_KEY = 'gm_lang';
  var PAGE_LANG = 'mr';
  var ALLOWED = { mr: 1, hi: 1, en: 1 };
  var loadingTimer = null;
  var ready = false;

  function getSavedLang() {
    try {
      var v = localStorage.getItem(STORAGE_KEY) || '';
      return ALLOWED[v] ? v : PAGE_LANG;
    } catch (e) {
      return PAGE_LANG;
    }
  }

  function saveLang(lang) {
    if (!ALLOWED[lang]) lang = PAGE_LANG;
    try {
      localStorage.setItem(STORAGE_KEY, lang);
    } catch (e) {}
  }

  function setGoogTransCookie(lang) {
    var host = location.hostname;
    var expireClear = 'Thu, 01 Jan 1970 00:00:00 GMT';
    var paths = ['/', ''];
    var domains = ['', host, '.' + host];

    function clearAll() {
      domains.forEach(function (d) {
        var domainPart = d ? '; domain=' + d : '';
        document.cookie =
          'googtrans=; expires=' + expireClear + '; path=/' + domainPart;
        document.cookie =
          'googtrans=; expires=' + expireClear + '; path=' + domainPart;
      });
    }

    clearAll();
    if (!lang || lang === PAGE_LANG) {
      return;
    }
    var val = '/' + PAGE_LANG + '/' + lang;
    document.cookie = 'googtrans=' + encodeURIComponent(val) + '; path=/';
    if (host && host.indexOf('.') !== -1) {
      document.cookie =
        'googtrans=' + encodeURIComponent(val) + '; path=/; domain=.' + host;
    }
  }

  function ensureOverlay() {
    var el = document.getElementById('gm-lang-loading');
    if (el) return el;
    el = document.createElement('div');
    el.id = 'gm-lang-loading';
    el.className = 'gm-lang-loading';
    el.setAttribute('hidden', '');
    el.innerHTML =
      '<div class="gm-lang-loading-card">' +
      '<div class="gm-lang-spinner" aria-hidden="true"></div>' +
      '<p class="gm-lang-loading-text">भाषा लागू होत आहे… / Applying language…</p>' +
      '</div>';
    document.body.appendChild(el);
    return el;
  }

  function showLoading(msg) {
    var el = ensureOverlay();
    var text = el.querySelector('.gm-lang-loading-text');
    if (text && msg) text.textContent = msg;
    el.removeAttribute('hidden');
    document.body.classList.add('gm-lang-busy');
    if (loadingTimer) clearTimeout(loadingTimer);
    loadingTimer = setTimeout(hideLoading, 8000);
  }

  function hideLoading() {
    var el = document.getElementById('gm-lang-loading');
    if (el) el.setAttribute('hidden', '');
    document.body.classList.remove('gm-lang-busy');
    document.documentElement.classList.remove('gm-lang-pending');
    if (loadingTimer) {
      clearTimeout(loadingTimer);
      loadingTimer = null;
    }
  }

  function getCombo() {
    return document.querySelector('.goog-te-combo');
  }

  function currentComboLang() {
    var combo = getCombo();
    if (!combo || !combo.value) return PAGE_LANG;
    return combo.value;
  }

  function applyCombo(lang) {
    var combo = getCombo();
    if (!combo) return false;
    var target = lang === PAGE_LANG ? '' : lang;
    if (combo.value === target || (lang === PAGE_LANG && !combo.value)) {
      return true;
    }
    combo.value = target;
    combo.dispatchEvent(new Event('change'));
    return true;
  }

  function waitUntilTranslated(lang, done) {
    var tries = 0;
    var max = 40;
    function tick() {
      tries++;
      var combo = getCombo();
      var ok = false;
      if (combo) {
        if (lang === PAGE_LANG) {
          ok = !combo.value || combo.value === PAGE_LANG || combo.value === '';
        } else {
          ok = combo.value === lang;
        }
      }
      if (document.body.classList.contains('translated-ltr') || document.body.classList.contains('translated-rtl')) {
        if (lang !== PAGE_LANG) ok = true;
      }
      if (ok || tries >= max) {
        done(ok);
        return;
      }
      setTimeout(tick, 150);
    }
    tick();
  }

  function bindCombo() {
    var combo = getCombo();
    if (!combo || combo.getAttribute('data-gm-bound')) return;
    combo.setAttribute('data-gm-bound', '1');
    combo.addEventListener('change', function () {
      var lang = combo.value || PAGE_LANG;
      if (!ALLOWED[lang]) lang = PAGE_LANG;
      saveLang(lang);
      setGoogTransCookie(lang);
      showLoading(
        lang === 'hi'
          ? 'हिंदी लागू हो रही है…'
          : lang === 'en'
            ? 'Applying English…'
            : 'मराठी लागू होत आहे…'
      );
      waitUntilTranslated(lang, function () {
        hideLoading();
      });
    });
  }

  function restoreSavedLanguage() {
    var lang = getSavedLang();
    setGoogTransCookie(lang);
    if (lang === PAGE_LANG) {
      hideLoading();
      return;
    }
    showLoading(
      lang === 'hi' ? 'हिंदी लागू हो रही है…' : 'Applying English…'
    );
    var attempts = 0;
    function tryApply() {
      attempts++;
      bindCombo();
      if (applyCombo(lang) || attempts > 30) {
        waitUntilTranslated(lang, function () {
          hideLoading();
          ready = true;
        });
        return;
      }
      setTimeout(tryApply, 200);
    }
    tryApply();
  }

  /** Keep language when clicking internal links */
  function bindNavPersist() {
    document.addEventListener(
      'click',
      function (e) {
        var a = e.target.closest('a[href]');
        if (!a) return;
        var href = a.getAttribute('href') || '';
        if (!href || href.charAt(0) === '#' || href.indexOf('javascript:') === 0) return;
        if (/^(https?:|mailto:|tel:)/i.test(href) && href.indexOf(location.host) === -1) return;
        var lang = getSavedLang();
        setGoogTransCookie(lang);
      },
      true
    );
  }

  window.googleTranslateElementInit = function () {
    if (!window.google || !google.translate) return;
    new google.translate.TranslateElement(
      {
        pageLanguage: PAGE_LANG,
        includedLanguages: 'mr,hi,en',
        layout: google.translate.TranslateElement.InlineLayout.SIMPLE,
        autoDisplay: false,
      },
      'google_translate_element'
    );
    setTimeout(function () {
      bindCombo();
      restoreSavedLanguage();
    }, 300);
  };

  function boot() {
    ensureOverlay();
    bindNavPersist();
    var lang = getSavedLang();
    if (lang !== PAGE_LANG) {
      setGoogTransCookie(lang);
      showLoading(
        lang === 'hi' ? 'हिंदी लागू हो रही है…' : 'Applying English…'
      );
    }
    if (document.getElementById('google-translate-script')) return;
    var s = document.createElement('script');
    s.id = 'google-translate-script';
    s.async = true;
    s.src =
      'https://translate.google.com/translate_a/element.js?cb=googleTranslateElementInit';
    s.onerror = function () {
      hideLoading();
    };
    document.body.appendChild(s);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
