<?php
/**
 * Google Translate widget — language persists across pages via cookie + localStorage.
 */
?>
<div class="gm-translate" title="Language / भाषा">
  <div id="google_translate_element"></div>
</div>
<script>
(function () {
  try {
    var lang = localStorage.getItem('gm_lang') || 'mr';
    if (lang !== 'mr' && (lang === 'hi' || lang === 'en')) {
      document.documentElement.classList.add('gm-lang-pending');
      document.cookie = 'googtrans=' + encodeURIComponent('/mr/' + lang) + '; path=/';
    }
  } catch (e) {}
})();
</script>
