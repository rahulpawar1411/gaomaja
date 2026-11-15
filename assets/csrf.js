(function (w) {
  function token() {
    if (w.GM_CSRF) return w.GM_CSRF;
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') || '' : '';
  }

  /** Merge CSRF into JSON body object */
  function withBody(obj) {
    var o = obj && typeof obj === 'object' ? Object.assign({}, obj) : {};
    o._csrf = token();
    return o;
  }

  /** Headers for JSON POST */
  function headers(extra) {
    var h = {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-CSRF-Token': token(),
    };
    if (extra) {
      Object.keys(extra).forEach(function (k) {
        h[k] = extra[k];
      });
    }
    return h;
  }

  w.GM_csrf = { token: token, withBody: withBody, headers: headers };
})(window);
