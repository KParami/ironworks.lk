/*
 * IRONWORKS.LK popups (IW-050s): SweetAlert-style dialogs and toasts, our own code, no outside library.
 * Progressive enhancement: every page works the same without JavaScript. Text from the page is only ever
 * placed with textContent (never as HTML). Loaded with the page's CSP nonce.
 */
(function () {
  'use strict';
  var body = document.body;
  var t = {
    ok: body.getAttribute('data-iw-ok') || 'OK',
    yes: body.getAttribute('data-iw-yes') || 'Yes, continue',
    cancel: body.getAttribute('data-iw-cancel') || 'Cancel',
    sure: body.getAttribute('data-iw-sure') || 'Are you sure?',
    sureBody: body.getAttribute('data-iw-sure-body') || '',
    errorTitle: body.getAttribute('data-iw-error-title') || 'Please check',
    close: body.getAttribute('data-iw-close') || 'Close'
  };
  var ICONS = {
    success: '<svg viewBox="0 0 52 52" aria-hidden="true"><circle cx="26" cy="26" r="24"/><path d="M15 27l7 7 15-16"/></svg>',
    error: '<svg viewBox="0 0 52 52" aria-hidden="true"><circle cx="26" cy="26" r="24"/><path d="M18 18l16 16M34 18L18 34"/></svg>',
    warning: '<svg viewBox="0 0 52 52" aria-hidden="true"><circle cx="26" cy="26" r="24"/><path d="M26 14v16"/><circle cx="26" cy="37" r="1.6"/></svg>',
    info: '<svg viewBox="0 0 52 52" aria-hidden="true"><circle cx="26" cy="26" r="24"/><path d="M26 23v14"/><circle cx="26" cy="16" r="1.6"/></svg>'
  };

  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) { e.className = cls; }
    if (text) { e.textContent = text; }
    return e;
  }

  /** Centre dialog. opts: {icon, title, text, confirm, cancel}. Resolves true/false. */
  function dialog(opts) {
    return new Promise(function (resolve) {
      var last = document.activeElement;
      var back = el('div', 'iw-backdrop');
      var box = el('div', 'iw-dialog iw-' + (opts.icon || 'info'));
      box.setAttribute('role', opts.cancel ? 'alertdialog' : 'dialog');
      box.setAttribute('aria-modal', 'true');
      var icon = el('div', 'iw-icon');
      icon.innerHTML = ICONS[opts.icon] || ICONS.info; // fixed markup above, never page text
      var title = el('h2', 'iw-title', opts.title || '');
      title.id = 'iw-title-' + Date.now();
      box.setAttribute('aria-labelledby', title.id);
      box.appendChild(icon);
      box.appendChild(title);
      if (opts.text) { box.appendChild(el('p', 'iw-text', opts.text)); }
      var actions = el('div', 'iw-actions');
      var ok = el('button', 'iw-btn iw-btn-ok', opts.confirm || t.ok);
      ok.type = 'button';
      var cancel = null;
      if (opts.cancel) {
        cancel = el('button', 'iw-btn iw-btn-cancel', opts.cancel);
        cancel.type = 'button';
        actions.appendChild(cancel);
      }
      actions.appendChild(ok);
      box.appendChild(actions);
      back.appendChild(box);
      document.body.appendChild(back);
      requestAnimationFrame(function () { back.classList.add('iw-show'); });
      function done(v) {
        back.classList.remove('iw-show');
        document.removeEventListener('keydown', onKey, true);
        setTimeout(function () { back.remove(); if (last && last.focus) { last.focus(); } }, 160);
        resolve(v);
      }
      function onKey(e) {
        if (e.key === 'Escape') { e.preventDefault(); done(false); }
        if (e.key === 'Tab') { // keep focus inside the dialog
          var f = cancel ? [cancel, ok] : [ok];
          var i = f.indexOf(document.activeElement);
          e.preventDefault();
          f[(i + (e.shiftKey ? f.length - 1 : 1)) % f.length].focus();
        }
      }
      ok.addEventListener('click', function () { done(true); });
      if (cancel) { cancel.addEventListener('click', function () { done(false); }); }
      back.addEventListener('click', function (e) { if (e.target === back) { done(false); } });
      document.addEventListener('keydown', onKey, true);
      (cancel || ok).focus();
    });
  }

  /** Small corner message that goes away by itself. */
  function toast(type, text) {
    var wrap = document.querySelector('.iw-toasts');
    if (!wrap) {
      wrap = el('div', 'iw-toasts');
      wrap.setAttribute('aria-live', 'polite');
      document.body.appendChild(wrap);
    }
    var item = el('div', 'iw-toast iw-' + type);
    var icon = el('span', 'iw-toast-icon');
    icon.innerHTML = ICONS[type] || ICONS.info;
    var msg = el('span', 'iw-toast-text', text);
    var x = el('button', 'iw-toast-x', '×');
    x.type = 'button';
    x.setAttribute('aria-label', t.close);
    item.appendChild(icon);
    item.appendChild(msg);
    item.appendChild(x);
    wrap.appendChild(item);
    requestAnimationFrame(function () { item.classList.add('iw-show'); });
    var timer = setTimeout(hide, 5000);
    function hide() { clearTimeout(timer); item.classList.remove('iw-show'); setTimeout(function () { item.remove(); }, 200); }
    x.addEventListener('click', hide);
  }

  window.IW = { dialog: dialog, toast: toast };

  // 1) Server messages ("Saved.", "Order sent.") → toast. The plain message stays for screen readers and no-JS.
  document.querySelectorAll('[data-iw-flash]').forEach(function (n) {
    toast(n.getAttribute('data-iw-flash') || 'success', n.textContent.trim());
    n.classList.add('iw-flash-done');
  });

  // 2) Form problems sent back by the server → one dialog listing them; the inline messages stay next to the fields.
  var errs = Array.prototype.slice.call(document.querySelectorAll('main .error')).map(function (n) { return n.textContent.trim(); })
    .filter(function (s, i, a) { return s && a.indexOf(s) === i; });
  if (errs.length) {
    dialog({ icon: 'error', title: t.errorTitle, text: errs.slice(0, 4).join('\n') });
  }

  // 3) Actions that cannot easily be undone ask first. Mark a form with data-confirm="question" or let the URL decide.
  var RISKY = /\/(cancel|withdraw|remove|reject|decline|delete|close|end|pause|block|blocks|unpublish)(\/|$|\?)/;
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!(f instanceof HTMLFormElement) || f.dataset.iwConfirmed === '1' || f.method.toLowerCase() !== 'post') { return; }
    var ask = f.getAttribute('data-confirm');
    if (ask === null && !RISKY.test(f.getAttribute('action') || '')) { return; }
    if (f.getAttribute('data-confirm') === 'no') { return; }
    e.preventDefault();
    var btn = e.submitter || null;
    dialog({ icon: 'warning', title: ask || t.sure, text: ask ? '' : t.sureBody, confirm: t.yes, cancel: t.cancel }).then(function (yes) {
      if (!yes) { return; }
      f.dataset.iwConfirmed = '1';
      if (btn && btn.name) { // keep the clicked button's name/value
        var h = document.createElement('input');
        h.type = 'hidden'; h.name = btn.name; h.value = btn.value;
        f.appendChild(h);
      }
      f.submit();
    });
  }, true);

  // Header menus (IW-050v): one open at a time; a click outside or Escape closes them.
  var menus = function () { return document.querySelectorAll('details.menu[open], details.mega[open]'); };
  document.addEventListener('click', function (e) {
    menus().forEach(function (d) { if (!d.contains(e.target)) { d.removeAttribute('open'); } });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { menus().forEach(function (d) { d.removeAttribute('open'); var s = d.querySelector('summary'); if (s) { s.focus(); } }); }
  });

  // Sponsored rail (IW-050z): moves to the next banner every 5 s, loops, stops while hovered or focused,
  // never moves when the visitor asked for reduced motion. Dots and arrows are built here (no inline code).
  document.querySelectorAll('.adrail[data-autoscroll]').forEach(function (rail) {
    var track = rail.querySelector('.adrail-track');
    var cards = track ? track.children : [];
    if (!track || cards.length < 2) { return; }
    rail.classList.add('js');
    var dots = rail.querySelector('.ad-dots');
    for (var k = 0; k < cards.length; k++) { dots.appendChild(document.createElement('i')); }
    var index = function () {
      var best = 0, dist = Infinity;
      for (var k = 0; k < cards.length; k++) { var d = Math.abs(cards[k].offsetLeft - track.offsetLeft - track.scrollLeft); if (d < dist) { dist = d; best = k; } }
      return best;
    };
    var mark = function () { var i = index(); Array.prototype.forEach.call(dots.children, function (d, k) { d.className = k === i ? 'on' : ''; }); };
    var go = function (i) { var n = (i + cards.length) % cards.length; track.scrollTo({ left: cards[n].offsetLeft - track.offsetLeft, behavior: 'smooth' }); };
    var atEnd = function () { return track.scrollLeft + track.clientWidth >= track.scrollWidth - 4; };
    var next = function () { if (atEnd()) { go(0); } else { go(index() + 1); } };
    rail.querySelector('.ad-next').addEventListener('click', next);
    rail.querySelector('.ad-prev').addEventListener('click', function () { go(index() - 1); });
    track.addEventListener('scroll', function () { window.requestAnimationFrame(mark); });
    mark();
    var paused = false;
    ['mouseenter', 'focusin', 'touchstart'].forEach(function (e) { rail.addEventListener(e, function () { paused = true; }, { passive: true }); });
    ['mouseleave', 'focusout'].forEach(function (e) { rail.addEventListener(e, function () { paused = false; }); });
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
    window.setInterval(function () { if (!paused && !document.hidden) { next(); } }, 5000);
  });

  // Step-by-step forms (IW-135): shows one [data-step] at a time, checks the fields of a step before going on,
  // builds a read-only summary from the form (textContent only, never HTML). Without this script every step shows.
  document.querySelectorAll('[data-wizard]').forEach(function (wz) {
    var form = wz.querySelector('form'); var steps = wz.querySelectorAll('[data-step]');
    if (!form || steps.length < 2) { return; }
    wz.classList.add('js');
    var marks = wz.querySelectorAll('.wz-steps li');
    var prev = wz.querySelector('[data-prev]'), next = wz.querySelector('[data-next]'), submit = wz.querySelector('[data-submit]');
    var at = 0;
    var fieldsOf = function (step) { return step.querySelectorAll('input, select, textarea'); };
    var valid = function (step) {
      var ok = true;
      fieldsOf(step).forEach(function (f) { if (ok && f.offsetParent !== null && !f.checkValidity()) { f.reportValidity(); ok = false; } });
      return ok;
    };
    var labelFor = function (f) { var l = f.id ? form.querySelector('label[for="' + f.id + '"]') : null; return l ? l.textContent.trim() : ''; };
    var summary = function () {
      var dl = wz.querySelector('[data-summary]'); if (!dl) { return; }
      while (dl.firstChild) { dl.removeChild(dl.firstChild); }
      var add = function (k, v) { if (!v) { return; } var dt = document.createElement('dt'); dt.textContent = k; var dd = document.createElement('dd'); dd.textContent = v; dl.appendChild(dt); dl.appendChild(dd); };
      for (var i = 0; i < steps.length - 1; i++) {
        var groups = {};
        fieldsOf(steps[i]).forEach(function (f) {
          if (f.type === 'hidden' || f.offsetParent === null && !f.closest('[data-step]')) { return; }
          if (f.type === 'checkbox' || f.type === 'radio') {
            if (!f.checked) { return; }
            var box = f.closest('.chips, .seg, .wz-toggles'); var key = box && box.previousElementSibling ? box.previousElementSibling.textContent.trim() : '';
            var text = (f.closest('label') || f).textContent.trim().split('\n')[0];
            if (box && box.classList.contains('wz-toggles')) { key = text; text = '✓'; }
            groups[key] = groups[key] ? groups[key] + ', ' + text : text; return;
          }
          if (f.tagName === 'SELECT') { if (f.value) { var row = f.closest('[data-row]'); var q = row ? row.querySelector('input[type=number]') : null; add(labelFor(f), f.options[f.selectedIndex].text + (q ? ' × ' + q.value : '')); } return; }
          if (f.type === 'number' && f.closest('[data-row]')) { return; }
          add(labelFor(f), f.value.trim());
        });
        Object.keys(groups).forEach(function (k) { add(k, groups[k]); });
      }
    };
    var show = function (n) {
      at = Math.max(0, Math.min(steps.length - 1, n));
      steps.forEach(function (s, i) { s.classList.toggle('on', i === at); });
      marks.forEach(function (m, i) { m.classList.toggle('on', i === at); m.classList.toggle('done', i < at); });
      prev.hidden = at === 0; next.hidden = at === steps.length - 1; submit.hidden = at !== steps.length - 1;
      if (at === steps.length - 1) { summary(); }
      var top = wz.getBoundingClientRect().top + window.scrollY - 90; if (window.scrollY > top) { window.scrollTo(0, top); }
    };
    next.addEventListener('click', function () { if (valid(steps[at])) { show(at + 1); } });
    prev.addEventListener('click', function () { show(at - 1); });
    marks.forEach(function (m, i) { m.addEventListener('click', function () { if (i < at) { show(i); } }); });
    form.addEventListener('submit', function (e) {
      for (var i = 0; i < steps.length; i++) { show(i); if (!valid(steps[i])) { e.preventDefault(); return; } }
    });
    // Worker rows: show one more row; +/- buttons on the number boxes.
    var addRow = wz.querySelector('[data-add-row]');
    var refreshAdd = function () { if (addRow) { addRow.hidden = !wz.querySelector('[data-row][data-spare]'); } };
    if (addRow) { addRow.addEventListener('click', function () { var r = wz.querySelector('[data-row][data-spare]'); if (r) { r.removeAttribute('data-spare'); var sel = r.querySelector('select'); if (sel) { sel.focus(); } } refreshAdd(); }); refreshAdd(); }
    wz.querySelectorAll('[data-step-by]').forEach(function (b) {
      b.addEventListener('click', function () { var inp = b.parentNode.querySelector('input'); var v = (parseInt(inp.value, 10) || 1) + parseInt(b.getAttribute('data-step-by'), 10); inp.value = Math.max(+inp.min || 1, Math.min(+inp.max || 50, v)); });
    });
    show(0);
  });

  // Filters start folded on phones so the products come first (IW-137).
  if (window.matchMedia && window.matchMedia('(max-width: 900px)').matches) { document.querySelectorAll('details.mt-filters').forEach(function (d) { d.open = false; }); }
  // Compare bar on product lists (IW-137): shows how many are ticked (max 4) and the Compare button.
  document.querySelectorAll('[data-compare]').forEach(function (form) {
    form.classList.add('js');
    var bar = form.querySelector('[data-compare-bar]'), count = form.querySelector('[data-compare-count]');
    var boxes = form.querySelectorAll('input[name="ids[]"]');
    var update = function () {
      var n = 0; boxes.forEach(function (b) { if (b.checked) { n++; } });
      boxes.forEach(function (b) { b.disabled = !b.checked && n >= 4; });
      if (count) { count.textContent = String(n); } if (bar) { bar.classList.toggle('on', n > 0); }
    };
    boxes.forEach(function (b) { b.addEventListener('change', update); }); update();
  });
})();
