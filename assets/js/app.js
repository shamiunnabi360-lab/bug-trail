/* BugTrail — tiny progressive enhancements (the app works without JS) */
(function () {
  'use strict';

  // ---- theme toggle (light/dark, persisted) ----
  (function initTheme() {
    var root = document.documentElement;
    var key = 'bugtrail-theme';
    var saved = localStorage.getItem(key);
    var wantsDark = saved === null ? window.matchMedia('(prefers-color-scheme: dark)').matches : saved === 'dark';
    root.classList.toggle('dark', wantsDark);

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'theme-toggle';
    btn.title = 'Switch theme';
    btn.setAttribute('aria-pressed', String(wantsDark));
    btn.innerHTML = wantsDark ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>' :
      '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/><circle cx="12" cy="12" r="5"/></svg>';
    btn.addEventListener('click', function () {
      var dark = root.classList.toggle('dark');
      localStorage.setItem(key, dark ? 'dark' : 'light');
      btn.setAttribute('aria-pressed', String(dark));
    });
    var sideFoot = document.querySelector('.side-foot');
    if (sideFoot) {
      sideFoot.insertBefore(btn, sideFoot.firstChild);
    }
  })();

  // Confirm consequential actions: <form data-confirm="Are you sure?">
  document.addEventListener('submit', function (ev) {
    var f = ev.target;
    var msg = f && f.getAttribute && f.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) {
      ev.preventDefault();
    }
  });

  // Disable the submit button after the first click to avoid double submits
  document.addEventListener('submit', function (ev) {
    if (ev.defaultPrevented) { return; }
    var btns = ev.target.querySelectorAll('button[type=submit]');
    window.setTimeout(function () {
      btns.forEach(function (b) { b.disabled = true; b.setAttribute('aria-busy', 'true'); });
    }, 0);
  });

  // Copy-to-clipboard for SQL examples: <button data-copy="#id">
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest && ev.target.closest('[data-copy]');
    if (!b) { return; }
    var el = document.querySelector(b.getAttribute('data-copy'));
    if (el && navigator.clipboard) {
      navigator.clipboard.writeText(el.textContent).then(function () {
        var old = b.textContent;
        b.textContent = 'Copied';
        window.setTimeout(function () { b.textContent = old; }, 1200);
      });
    }
  });

  // Re-enable buttons if the page is restored from the back/forward cache
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('button[aria-busy=true]').forEach(function (b) {
      b.disabled = false; b.removeAttribute('aria-busy');
    });
  });
})();
