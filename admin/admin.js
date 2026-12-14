(() => {
  'use strict';

  const csrf = document.currentScript ? document.currentScript.getAttribute('data-csrf') : '';
  const form = document.getElementById('editor');
  const panels = [...document.querySelectorAll('[data-panel]')];
  const tabs = [...document.querySelectorAll('[data-tab]')];
  const tabField = document.querySelector('[data-tab-field]');
  const saveBar = document.querySelector('[data-savebar]');
  const dirtyNote = document.querySelector('[data-dirty]');
  let dirty = false;
  let activity = false;
  let uid = 0;

  const markDirty = () => {
    dirty = true;
    activity = true;
    if (dirtyNote) dirtyNote.hidden = false;
  };

  /* ---------- Zakładki ---------- */
  const showTab = (tabId) => {
    const id = panels.some((p) => p.getAttribute('data-panel') === tabId) ? tabId : panels[0].getAttribute('data-panel');
    panels.forEach((p) => { p.hidden = p.getAttribute('data-panel') !== id; });
    tabs.forEach((t) => {
      const on = t.getAttribute('data-tab') === id;
      t.setAttribute('aria-selected', String(on));
      t.classList.toggle('is-active', on);
    });
    if (tabField && id !== 'konto') tabField.value = id;
    if (saveBar) saveBar.hidden = id === 'konto';
    if (history.replaceState) history.replaceState(null, '', `#${id}`);
    window.scrollTo(0, 0);
  };
  tabs.forEach((t) => { t.addEventListener('click', () => showTab(t.getAttribute('data-tab'))); });
  showTab(decodeURIComponent(location.hash.slice(1)) || (tabField && tabField.value) || 'start');

  /* ---------- Powtarzalne listy ---------- */
  const uniqueIds = (root) => {
    const map = {};
    root.querySelectorAll('[id]').forEach((el) => {
      const n = `${el.id}-${++uid}`;
      map[el.id] = n;
      el.id = n;
    });
    root.querySelectorAll('label[for]').forEach((l) => {
      if (map[l.htmlFor]) l.htmlFor = map[l.htmlFor];
    });
  };

  const addItem = (repeat, extra) => {
    const tpl = repeat.querySelector('template[data-template]');
    const key = `n${Date.now().toString(36)}${++uid}`;
    const holder = document.createElement('div');
    holder.innerHTML = tpl.innerHTML.split('__i__').join(key);
    const node = holder.firstElementChild;
    uniqueIds(node);
    if (extra) extra(node);
    repeat.querySelector('[data-items]').appendChild(node);
    markDirty();
    return node;
  };

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('button');
    if (!btn) return;
    const repeat = btn.closest('[data-repeat]');
    if (btn.hasAttribute('data-add') && repeat) {
      const node = addItem(repeat);
      const first = node.querySelector('input[type="text"], textarea');
      if (first) { first.focus(); first.select(); }
    } else if (btn.hasAttribute('data-remove')) {
      const item = btn.closest('[data-item]');
      if (item && window.confirm('Usunąć tę pozycję? Zmiana zostanie zapisana dopiero po kliknięciu „Zapisz i opublikuj”.')) {
        item.remove();
        markDirty();
      }
    } else if (btn.hasAttribute('data-move')) {
      const it = btn.closest('[data-item]');
      const dir = parseInt(btn.getAttribute('data-move'), 10);
      const sib = dir < 0 ? it.previousElementSibling : it.nextElementSibling;
      if (sib) {
        if (dir < 0) it.parentNode.insertBefore(it, sib); else it.parentNode.insertBefore(sib, it);
        btn.focus();
        markDirty();
      }
    }
  });

  document.addEventListener('submit', (e) => {
    const msg = e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) e.preventDefault();
  });

  /* ---------- Wgrywanie zdjęć ---------- */
  const input = document.querySelector('[data-upload]');
  const status = document.querySelector('[data-upload-status]');
  if (input) {
    input.addEventListener('change', () => {
      const files = [...input.files];
      input.value = '';
      const repeat = input.closest('[data-repeat]');
      let done = 0;
      const failed = [];
      const next = () => {
        if (!files.length) {
          status.textContent = `${done} z ${done + failed.length} zdjęć dodano.${failed.length ? ` Błędy: ${failed.join(' ')}` : ''}${done ? ' Kliknij „Zapisz i opublikuj”, aby pokazać je na stronie.' : ''}`;
          return;
        }
        const f = files.shift();
        status.textContent = `Przetwarzanie: ${f.name} (zostało ${files.length + 1})…`;
        const fd = new FormData();
        fd.append('a', 'upload');
        fd.append('photo', f);
        fd.append('csrf', csrf);
        fetch('./', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf } })
          .then((r) => r.json().catch(() => ({ ok: false, error: 'Błąd serwera.' })))
          .then((j) => {
            if (j.ok) {
              const node = addItem(repeat, (n) => {
                n.querySelector('input[type="hidden"]').value = j.id;
                n.querySelector('img').src = `../img/web/gallery/${j.id}-sm.webp`;
              });
              node.querySelector('input[type="text"]').value = f.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').slice(0, 80);
              done++;
            } else {
              failed.push(`${f.name}: ${j.error}`);
            }
          })
          .catch(() => { failed.push(`${f.name}: brak połączenia.`); })
          .then(next);
      };
      next();
    });
  }

  /* ---------- Obrazy tła (pola „image”) ---------- */
  const setImage = (box, id, src, alt) => {
    box.querySelector('[data-image-id]').value = id;
    box.querySelector('[data-image-preview]').src = `../${src}`;
    if (alt !== null) box.querySelector('[data-image-alt]').value = alt;
    markDirty();
  };

  document.addEventListener('change', (e) => {
    const inp = e.target.closest ? e.target.closest('[data-image-upload]') : null;
    if (!inp || !inp.files.length) return;
    const box = inp.closest('[data-image]');
    const out = box.querySelector('[data-image-status]');
    const f = inp.files[0];
    inp.value = '';
    out.textContent = `Przetwarzanie: ${f.name}…`;
    const fd = new FormData();
    fd.append('a', 'upload');
    fd.append('kind', 'slot');
    fd.append('photo', f);
    fd.append('csrf', csrf);
    fetch('./', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf } })
      .then((r) => r.json().catch(() => ({ ok: false, error: 'Błąd serwera.' })))
      .then((j) => {
        if (j.ok) {
          setImage(box, j.id, j.src, null);
          out.textContent = 'Obraz wybrany. Kliknij „Zapisz i opublikuj”, aby pokazać go na stronie.';
        } else {
          out.textContent = `Błąd: ${j.error}`;
        }
      })
      .catch(() => { out.textContent = 'Błąd: brak połączenia.'; });
  });

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-image-reset]');
    if (!btn) return;
    const box = btn.closest('[data-image]');
    setImage(box, box.getAttribute('data-default-id'), box.getAttribute('data-default-src'), box.getAttribute('data-default-alt'));
    box.querySelector('[data-image-status]').textContent = 'Przywrócono obraz domyślny. Kliknij „Zapisz i opublikuj”, aby zapisać.';
  });

  /* ---------- Niezapisane zmiany i podtrzymanie sesji ---------- */
  if (form) {
    form.addEventListener('input', markDirty);
    form.addEventListener('submit', () => {
      dirty = false;
      const b = form.querySelector('button[type="submit"]');
      if (b) b.disabled = true;
    });
  }
  window.addEventListener('beforeunload', (e) => {
    if (dirty) { e.preventDefault(); e.returnValue = ''; }
  });
  ['keydown', 'click', 'scroll'].forEach((ev) => {
    document.addEventListener(ev, () => { activity = true; }, { passive: true });
  });
  setInterval(() => {
    if (!activity) return;
    activity = false;
    const fd = new FormData();
    fd.append('a', 'ping');
    fd.append('csrf', csrf);
    fetch('./', { method: 'POST', body: fd, credentials: 'same-origin' }).catch(() => {});
  }, 5 * 60 * 1000);
})();
