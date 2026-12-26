/* Overal panels: shared helpers (admin + bot owner panel) */
(function () {
  'use strict';
  // Text in inline scripts is translated by the server; this file uses the small I18N map.
  window.T = function (s) { return (window.I18N && window.I18N[s]) || s; };

  window.api = function (a, body) {
    return fetch('api.php?a=' + encodeURIComponent(a), {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF': window.CSRF || '' },
      body: JSON.stringify(body || {})
    }).then(function (r) { return r.json(); });
  };

  window.toast = function (msg, bad) {
    var t = document.getElementById('toast');
    if (!t) return;
    t.textContent = msg; t.className = 'toast' + (bad ? ' bad' : ''); t.hidden = false;
    clearTimeout(t._h); t._h = setTimeout(function () { t.hidden = true; }, 3800);
  };

  window.copyText = function (btn, txt) {
    var done = function () { toast(T('کپی شد')); };
    (navigator.clipboard ? navigator.clipboard.writeText(txt) : Promise.reject()).then(done).catch(function () {
      var i = document.createElement('textarea'); i.value = txt; document.body.appendChild(i); i.select();
      try { document.execCommand('copy'); } catch (e) {} i.remove(); done();
    });
  };

  // smooth open/close for <details class="acc">
  var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  document.addEventListener('click', function (e) {
    var sum = e.target.closest('details.acc > summary');
    if (!sum || reduce) return;
    var d = sum.parentNode, body = d.querySelector(':scope > .acc-body');
    if (!body || !body.animate) return;
    e.preventDefault();
    if (d._anim) d._anim.cancel();
    if (!d.open) {
      d.open = true;
      var h = body.scrollHeight;
      d._anim = body.animate([{ height: '0px', opacity: 0 }, { height: h + 'px', opacity: 1 }], { duration: 260, easing: 'cubic-bezier(.2,.8,.2,1)' });
      d._anim.onfinish = function () { d._anim = null; };
    } else {
      var h2 = body.scrollHeight;
      d.classList.add('closing');
      d._anim = body.animate([{ height: h2 + 'px', opacity: 1 }, { height: '0px', opacity: 0 }], { duration: 200, easing: 'ease-in' });
      d._anim.onfinish = function () { d.open = false; d.classList.remove('closing'); d._anim = null; };
    }
  });

  // close dialogs when the backdrop is clicked
  document.addEventListener('click', function (e) {
    if (e.target.tagName === 'DIALOG' && e.target.classList.contains('sheet')) e.target.close();
  });
})();

/* colour theme picker: applies at once, then remembers it on the server */
(function () {
  'use strict';
  var root = document.documentElement;
  window.thmSet = function (btn) {
    var q = {};
    if (btn.dataset.t) { root.dataset.theme = btn.dataset.t; q.settheme = btn.dataset.t; }
    if (btn.dataset.m) {
      root.dataset.pref = btn.dataset.m; q.tmode = btn.dataset.m;
      if (btn.dataset.m !== 'auto') root.dataset.mode = btn.dataset.m;
      else if (window.__thmResolve) window.__thmResolve();
    }
    var sel = btn.dataset.t ? '[data-t]' : '[data-m]', val = btn.dataset.t || btn.dataset.m;
    document.querySelectorAll('.thm ' + sel).forEach(function (b) { b.classList.toggle('on', (b.dataset.t || b.dataset.m) === val); });
    var meta = document.querySelector('meta[name=theme-color]');
    if (meta) setTimeout(function () { meta.content = getComputedStyle(document.body).backgroundColor; }, 50);
    fetch(location.pathname + '?' + new URLSearchParams(q), { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).catch(function () {});
  };
  document.addEventListener('click', function (e) {
    document.querySelectorAll('details.thm[open]').forEach(function (d) { if (!d.contains(e.target)) d.open = false; });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') document.querySelectorAll('details.thm[open]').forEach(function (d) { d.open = false; });
  });
})();
