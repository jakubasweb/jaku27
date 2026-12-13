(function () {
  'use strict';

  var csrf = document.currentScript ? document.currentScript.getAttribute('data-csrf') : '';
  var form = document.getElementById('editor');
  var panels = [].slice.call(document.querySelectorAll('[data-panel]'));
  var tabs = [].slice.call(document.querySelectorAll('[data-tab]'));
  var tabField = document.querySelector('[data-tab-field]');
  var saveBar = document.querySelector('[data-savebar]');
  var dirtyNote = document.querySelector('[data-dirty]');
  var dirty = false;
  var activity = false;
  var uid = 0;

  /* ---------- Zakładki ---------- */
  function showTab(id) {
    if (!panels.some(function (p) { return p.getAttribute('data-panel') === id; })) id = panels[0].getAttribute('data-panel');
    panels.forEach(function (p) { p.hidden = p.getAttribute('data-panel') !== id; });
    tabs.forEach(function (t) {
      var on = t.getAttribute('data-tab') === id;
      t.setAttribute('aria-selected', String(on));
      t.classList.toggle('is-active', on);
    });
    if (tabField && id !== 'konto') tabField.value = id;
    if (saveBar) saveBar.hidden = id === 'konto';
    if (history.replaceState) history.replaceState(null, '', '#' + id);
    window.scrollTo(0, 0);
  }
  tabs.forEach(function (t) { t.addEventListener('click', function () { showTab(t.getAttribute('data-tab')); }); });
  showTab(decodeURIComponent(location.hash.slice(1)) || (tabField && tabField.value) || 'start');

  /* ---------- Powtarzalne listy ---------- */
  function uniqueIds(root) {
    var map = {};
    [].forEach.call(root.querySelectorAll('[id]'), function (el) {
      var n = el.id + '-' + (++uid);
      map[el.id] = n;
      el.id = n;
    });
    [].forEach.call(root.querySelectorAll('label[for]'), function (l) {
      if (map[l.htmlFor]) l.htmlFor = map[l.htmlFor];
    });
  }

  function addItem(repeat, extra) {
    var tpl = repeat.querySelector('template[data-template]');
    var key = 'n' + Date.now().toString(36) + (++uid);
    var holder = document.createElement('div');
    holder.innerHTML = tpl.innerHTML.split('__i__').join(key);
    var node = holder.firstElementChild;
    uniqueIds(node);
    if (extra) extra(node);
    repeat.querySelector('[data-items]').appendChild(node);
    markDirty();
    return node;
  }

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('button');
    if (!btn) return;
    var repeat = btn.closest('[data-repeat]');
    if (btn.hasAttribute('data-add') && repeat) {
      var node = addItem(repeat);
      var first = node.querySelector('input[type="text"], textarea');
      if (first) { first.focus(); first.select(); }
    } else if (btn.hasAttribute('data-remove')) {
      var item = btn.closest('[data-item]');
      if (item && window.confirm('Usunąć tę pozycję? Zmiana zostanie zapisana dopiero po kliknięciu „Zapisz i opublikuj”.')) {
        item.remove();
        markDirty();
      }
    } else if (btn.hasAttribute('data-move')) {
      var it = btn.closest('[data-item]');
      var dir = parseInt(btn.getAttribute('data-move'), 10);
      var sib = dir < 0 ? it.previousElementSibling : it.nextElementSibling;
      if (sib) {
        if (dir < 0) it.parentNode.insertBefore(it, sib); else it.parentNode.insertBefore(sib, it);
        btn.focus();
        markDirty();
      }
    }
  });

  document.addEventListener('submit', function (e) {
    var msg = e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) e.preventDefault();
  });

  /* ---------- Wgrywanie zdjęć ---------- */
  var input = document.querySelector('[data-upload]');
  var status = document.querySelector('[data-upload-status]');
  if (input) {
    input.addEventListener('change', function () {
      var files = [].slice.call(input.files);
      input.value = '';
      var repeat = input.closest('[data-repeat]');
      var done = 0;
      var failed = [];
      var next = function () {
        if (!files.length) {
          status.textContent = done + ' z ' + (done + failed.length) + ' zdjęć dodano.' + (failed.length ? ' Błędy: ' + failed.join(' ') : '') + (done ? ' Kliknij „Zapisz i opublikuj”, aby pokazać je na stronie.' : '');
          return;
        }
        var f = files.shift();
        status.textContent = 'Przetwarzanie: ' + f.name + ' (zostało ' + (files.length + 1) + ')…';
        var fd = new FormData();
        fd.append('a', 'upload');
        fd.append('photo', f);
        fd.append('csrf', csrf);
        fetch('./', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf } })
          .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Błąd serwera.' }; }); })
          .then(function (j) {
            if (j.ok) {
              var node = addItem(repeat, function (n) {
                n.querySelector('input[type="hidden"]').value = j.id;
                n.querySelector('img').src = '../img/web/gallery/' + j.id + '-sm.webp';
              });
              node.querySelector('input[type="text"]').value = f.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').slice(0, 80);
              done++;
            } else {
              failed.push(f.name + ': ' + j.error);
            }
          })
          .catch(function () { failed.push(f.name + ': brak połączenia.'); })
          .then(next);
      };
      next();
    });
  }

  /* ---------- Obrazy tła (pola „image”) ---------- */
  function setImage(box, id, src, alt) {
    box.querySelector('[data-image-id]').value = id;
    box.querySelector('[data-image-preview]').src = '../' + src;
    if (alt !== null) box.querySelector('[data-image-alt]').value = alt;
    markDirty();
  }

  document.addEventListener('change', function (e) {
    var inp = e.target.closest ? e.target.closest('[data-image-upload]') : null;
    if (!inp || !inp.files.length) return;
    var box = inp.closest('[data-image]');
    var out = box.querySelector('[data-image-status]');
    var f = inp.files[0];
    inp.value = '';
    out.textContent = 'Przetwarzanie: ' + f.name + '…';
    var fd = new FormData();
    fd.append('a', 'upload');
    fd.append('kind', 'slot');
    fd.append('photo', f);
    fd.append('csrf', csrf);
    fetch('./', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf } })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Błąd serwera.' }; }); })
      .then(function (j) {
        if (j.ok) {
          setImage(box, j.id, j.src, null);
          out.textContent = 'Obraz wybrany. Kliknij „Zapisz i opublikuj”, aby pokazać go na stronie.';
        } else {
          out.textContent = 'Błąd: ' + j.error;
        }
      })
      .catch(function () { out.textContent = 'Błąd: brak połączenia.'; });
  });

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-image-reset]');
    if (!btn) return;
    var box = btn.closest('[data-image]');
    setImage(box, box.getAttribute('data-default-id'), box.getAttribute('data-default-src'), box.getAttribute('data-default-alt'));
    box.querySelector('[data-image-status]').textContent = 'Przywrócono obraz domyślny. Kliknij „Zapisz i opublikuj”, aby zapisać.';
  });

  /* ---------- Niezapisane zmiany i podtrzymanie sesji ---------- */
  function markDirty() {
    dirty = true;
    activity = true;
    if (dirtyNote) dirtyNote.hidden = false;
  }
  if (form) {
    form.addEventListener('input', markDirty);
    form.addEventListener('submit', function () {
      dirty = false;
      var b = form.querySelector('button[type="submit"]');
      if (b) b.disabled = true;
    });
  }
  window.addEventListener('beforeunload', function (e) {
    if (dirty) { e.preventDefault(); e.returnValue = ''; }
  });
  ['keydown', 'click', 'scroll'].forEach(function (ev) {
    document.addEventListener(ev, function () { activity = true; }, { passive: true });
  });
  setInterval(function () {
    if (!activity) return;
    activity = false;
    var fd = new FormData();
    fd.append('a', 'ping');
    fd.append('csrf', csrf);
    fetch('./', { method: 'POST', body: fd, credentials: 'same-origin' }).catch(function () {});
  }, 5 * 60 * 1000);
})();
