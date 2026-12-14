/* Jaku – Dekoracje balonowe | main.js (bez bibliotek, ~9 KB) */
(() => {
  'use strict';

  const $ = (s, c = document) => c.querySelector(s);
  const $$ = (s, c = document) => [...c.querySelectorAll(s)];
  const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ---------- Nagłówek i menu mobilne ---------- */
  const header = $('.site-header');
  const toggle = $('.nav-toggle');
  const nav = $('#menu');
  const toTop = $('#to-top');

  const onScroll = () => {
    if (header) header.classList.toggle('is-scrolled', window.scrollY > 8);
    if (toTop) toTop.classList.toggle('is-visible', window.scrollY > 600);
  };
  onScroll();
  window.addEventListener('scroll', onScroll, { passive: true });

  const closeMenu = () => {
    if (!toggle) return;
    toggle.setAttribute('aria-expanded', 'false');
    nav.classList.remove('is-open');
  };
  if (toggle && nav) {
    toggle.addEventListener('click', () => {
      const open = toggle.getAttribute('aria-expanded') === 'true';
      toggle.setAttribute('aria-expanded', String(!open));
      nav.classList.toggle('is-open', !open);
    });
    nav.addEventListener('click', (e) => { if (e.target.closest('a')) closeMenu(); });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && nav.classList.contains('is-open')) { closeMenu(); toggle.focus(); }
    });
    window.addEventListener('resize', () => { if (window.innerWidth > 960) closeMenu(); });
  }

  /* Podświetlanie aktywnej sekcji w menu */
  const navLinks = $$('.nav__link');
  if (navLinks.length && 'IntersectionObserver' in window) {
    const spy = new IntersectionObserver((entries) => {
      entries.forEach((en) => {
        if (!en.isIntersecting) return;
        navLinks.forEach((a) => {
          if (a.getAttribute('href') === `#${en.target.id}`) a.setAttribute('aria-current', 'true');
          else a.removeAttribute('aria-current');
        });
      });
    }, { rootMargin: '-45% 0px -50% 0px' });
    navLinks.forEach((a) => {
      const t = $(a.getAttribute('href'));
      if (t) spy.observe(t);
    });
  }

  /* ---------- Animacje wejścia (tylko elementy poniżej pierwszego ekranu) ---------- */
  if ('IntersectionObserver' in window && !reduceMotion) {
    const revealTargets = $$('.section__head, .occasion, .price, .step, .about__media, .about__text, .faq details, .cta__box, .form-card, .quote__intro');
    const io = new IntersectionObserver((entries) => {
      entries.forEach((en) => {
        if (en.isIntersecting) { en.target.classList.add('is-in'); io.unobserve(en.target); }
      });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.05 });
    revealTargets.forEach((el, i) => {
      if (el.getBoundingClientRect().top < window.innerHeight) return;
      el.classList.add('will-reveal');
      el.style.setProperty('--d', `${((i % 4) * 0.07).toFixed(2)}s`);
      io.observe(el);
    });
  }

  /* ---------- Galeria: filtry, „pokaż więcej”, lightbox ---------- */
  const gallery = $('#gallery');
  if (gallery) {
    const items = $$('.gallery__item', gallery);
    const filterBtns = $$('.filter');
    const moreBtn = $('#gallery-more');
    const countEl = $('#gallery-count');
    const PAGE = 12;
    let limit = PAGE;
    let current = 'all';

    const matching = () => items.filter((li) => current === 'all' || li.dataset.cat === current);

    const render = () => {
      const list = matching();
      items.forEach((li) => { li.hidden = true; });
      list.slice(0, limit).forEach((li) => { li.hidden = false; });
      const shown = Math.min(limit, list.length);
      countEl.textContent = `Wyświetlono ${shown} z ${list.length} realizacji`;
      moreBtn.hidden = list.length <= limit;
    };

    const setFilter = (f) => {
      current = f;
      limit = PAGE;
      filterBtns.forEach((b) => { b.setAttribute('aria-pressed', String(b.dataset.filter === f)); });
      render();
    };

    filterBtns.forEach((b) => { b.addEventListener('click', () => setFilter(b.dataset.filter)); });
    moreBtn.addEventListener('click', () => {
      const firstNew = matching()[limit];
      limit += PAGE;
      render();
      const btn = firstNew && $('.gallery__btn', firstNew);
      if (btn) btn.focus({ preventScroll: true });
    });
    $$('[data-filter-link]').forEach((a) => {
      a.addEventListener('click', () => setFilter(a.dataset.filterLink));
    });
    render();

    /* Lightbox */
    const box = $('#lightbox');
    const boxImg = $('#lightbox-img');
    const boxCap = $('#lightbox-cap');
    const boxCount = $('#lightbox-count');
    let idx = 0;
    let visible = [];

    const show = (i) => {
      idx = (i + visible.length) % visible.length;
      const img = $('img', visible[idx]);
      boxImg.src = img.getAttribute('src').replace('-sm.', '-lg.');
      boxImg.alt = img.alt;
      boxCap.textContent = img.alt;
      boxCount.textContent = `${idx + 1} / ${visible.length}`;
      const nxt = new Image();
      nxt.src = $('img', visible[(idx + 1) % visible.length]).getAttribute('src').replace('-sm.', '-lg.');
    };

    gallery.addEventListener('click', (e) => {
      const btn = e.target.closest('.gallery__btn');
      if (!btn || typeof box.showModal !== 'function') return;
      visible = items.filter((li) => !li.hidden);
      show(visible.indexOf(btn.parentNode));
      box.showModal();
      document.body.style.overflow = 'hidden';
    });
    box.addEventListener('close', () => { document.body.style.overflow = ''; });
    box.addEventListener('click', (e) => {
      if (e.target === box || e.target.classList.contains('lightbox__stage') || e.target.closest('.lightbox__close')) box.close();
      else if (e.target.closest('.lightbox__prev')) show(idx - 1);
      else if (e.target.closest('.lightbox__next')) show(idx + 1);
    });
    box.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowLeft') show(idx - 1);
      else if (e.key === 'ArrowRight') show(idx + 1);
    });
  }

  /* ---------- Formularz wyceny ---------- */
  const form = $('#quote-form');
  if (form) {
    form.noValidate = true;
    const statusEl = $('#form-status');
    const submitBtn = $('#submit-btn');
    const fileInput = $('#f-plik');
    const dz = $('#dropzone');
    const dzIcon = $('#dz-icon');
    const dzTitle = $('#dz-title');
    const dzSub = $('#dz-sub');
    const dateInput = $('#f-data');
    const unknownDate = $('#f-data-nieznana');
    const MAX_FILE = 15 * 1024 * 1024;
    const MAX_FILES = 5;
    const FILE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
    const photosWord = (n) => (n === 1 ? 'zdjęcie' : (n < 5 ? 'zdjęcia' : 'zdjęć'));
    const dzIconHTML = dzIcon.innerHTML;
    const dzSubText = dzSub.textContent;
    let previewURL = null;

    $('#f-ts').value = String(Date.now());

    const pad = (n) => (n < 10 ? `0${n}` : String(n));
    const d = new Date();
    dateInput.min = `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;

    const setError = (field, bad, msg) => {
      const err = $(`#err-${field.id.replace(/^f-/, '')}`);
      field.setAttribute('aria-invalid', String(bad));
      if (err) {
        if (msg) err.textContent = msg;
        err.classList.toggle('is-visible', bad);
      }
      return !bad;
    };

    unknownDate.addEventListener('change', () => {
      dateInput.disabled = unknownDate.checked;
      dateInput.required = !unknownDate.checked;
      if (unknownDate.checked) { dateInput.value = ''; setError(dateInput, false); }
    });

    /* Dodaje https:// do linku wpisanego bez protokołu (np. pin.it/abc) */
    const withScheme = (v) => {
      const t = v.trim();
      return t === '' || /^https?:\/\//i.test(t) ? t : `https://${t}`;
    };
    const linkField = document.getElementById('f-link');
    linkField.addEventListener('blur', () => { linkField.value = withScheme(linkField.value); });

    const validators = {
      'f-imie': (f) => f.value.trim().length >= 2,
      'f-telefon': (f) => {
        const n = f.value.replace(/\D/g, '');
        return /^[\d\s()+-]+$/.test(f.value.trim()) && n.length >= 9 && n.length <= 15;
      },
      'f-email': (f) => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(f.value.trim()),
      'f-okazja': (f) => f.value !== '',
      'f-data': (f) => f.disabled || (f.value !== '' && (!f.min || f.value >= f.min)),
      'f-lokalizacja': (f) => f.value.trim().length >= 2,
      'f-link': (f) => withScheme(f.value) === '' || /^https?:\/\/\S+\.\S+/i.test(withScheme(f.value)),
      'f-plik': (f) => !f.files.length || (f.files.length <= MAX_FILES && [...f.files].every((x) => FILE_TYPES.includes(x.type) && x.size <= MAX_FILE)),
      'f-zgoda': (f) => f.checked
    };

    const validateField = (f) => {
      const fn = validators[f.id];
      return fn ? setError(f, !fn(f)) : true;
    };

    Object.keys(validators).forEach((id) => {
      const f = document.getElementById(id);
      const evt = (f.tagName === 'SELECT' || f.type === 'checkbox' || f.type === 'file' || f.type === 'date') ? 'change' : 'blur';
      f.addEventListener(evt, () => { validateField(f); });
      f.addEventListener('input', () => { if (f.getAttribute('aria-invalid') === 'true') validateField(f); });
    });

    /* Zdjęcie inspiracji: podgląd, usuwanie, drag & drop */
    const resetFile = () => {
      fileInput.value = '';
      if (previewURL) { URL.revokeObjectURL(previewURL); previewURL = null; }
      dz.classList.remove('has-file');
      dzIcon.innerHTML = dzIconHTML;
      dzTitle.textContent = 'Dodaj zdjęcia lub przeciągnij je tutaj';
      dzSub.textContent = dzSubText;
      setError(fileInput, false);
    };
    fileInput.addEventListener('change', () => {
      if (!fileInput.files.length) { resetFile(); return; }
      const files = [...fileInput.files];
      if (!validateField(fileInput)) {
        fileInput.value = '';
        if (previewURL) { URL.revokeObjectURL(previewURL); previewURL = null; }
        dz.classList.remove('has-file');
        return;
      }
      if (previewURL) URL.revokeObjectURL(previewURL);
      previewURL = URL.createObjectURL(files[0]);
      dzIcon.textContent = '';
      const im = new Image();
      im.alt = '';
      im.src = previewURL;
      dzIcon.appendChild(im);
      const n = files.length;
      const totalMB = files.reduce((sum, f) => sum + f.size, 0) / 1048576;
      dzTitle.textContent = n === 1 ? files[0].name : `Wybrano ${n} ${photosWord(n)}`;
      dzSub.textContent = `${totalMB.toFixed(1).replace('.', ',')} MB – gotowe do wysłania`;
      dz.classList.add('has-file');
    });
    $('#dz-clear').addEventListener('click', (e) => { e.preventDefault(); resetFile(); fileInput.focus(); });
    ['dragenter', 'dragover'].forEach((t) => { dz.addEventListener(t, () => { dz.classList.add('is-drag'); }); });
    ['dragleave', 'drop'].forEach((t) => { dz.addEventListener(t, () => { dz.classList.remove('is-drag'); }); });

    /* Zmniejszenie dużych zdjęć przed wysyłką (zdjęcia z telefonu bywają bardzo ciężkie) */
    const shrinkImage = (file) => {
      if (file.size < 1.5 * 1048576 || !window.createImageBitmap) return Promise.resolve(file);
      return createImageBitmap(file).then((bmp) => {
        const max = 1800;
        const scale = Math.min(1, max / Math.max(bmp.width, bmp.height));
        const c = document.createElement('canvas');
        c.width = Math.round(bmp.width * scale);
        c.height = Math.round(bmp.height * scale);
        const ctx = c.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, c.width, c.height);
        ctx.drawImage(bmp, 0, 0, c.width, c.height);
        return new Promise((res) => {
          c.toBlob((blob) => { res(blob && blob.size < file.size ? blob : file); }, 'image/jpeg', 0.85);
        });
      }).catch(() => file);
    };

    const showStatus = (type, text) => {
      statusEl.className = `status is-visible status--${type}`;
      statusEl.textContent = text;
      statusEl.focus();
    };

    const setBusy = (busy) => {
      submitBtn.disabled = busy;
      submitBtn.firstElementChild.textContent = busy ? 'Wysyłanie…' : 'Wyślij zapytanie';
    };

    form.addEventListener('submit', (e) => {
      e.preventDefault();
      statusEl.className = 'status';
      let firstBad = null;
      Object.keys(validators).forEach((id) => {
        const f = document.getElementById(id);
        if (!validateField(f) && !firstBad) firstBad = f;
      });
      if (firstBad) { firstBad.focus(); return; }

      linkField.value = withScheme(linkField.value);
      setBusy(true);
      const fd = new FormData(form);
      const files = [...fileInput.files];
      const prepare = files.length ? Promise.all(files.map((file) => shrinkImage(file).then((blob) => {
        if (blob.size > 8 * 1048576) throw new Error('size');
        return { blob, name: blob === file ? file.name : 'inspiracja.jpg' };
      }))).then((prepared) => {
        fd.delete('inspiracja_plik[]');
        prepared.forEach((it) => { fd.append('inspiracja_plik[]', it.blob, it.name); });
      }) : Promise.resolve();

      prepare.then(() => fetch(form.action, { method: 'POST', body: fd, headers: { 'Accept': 'application/json', 'X-Requested-With': 'fetch' } }))
        .then((r) => r.json().then((j) => ({ ok: r.ok && j.ok, msg: j.message })))
        .then((res) => {
          if (!res.ok) throw new Error(res.msg || 'fail');
          form.reset();
          resetFile();
          unknownDate.dispatchEvent(new Event('change'));
          $('#f-ts').value = String(Date.now());
          showStatus('ok', 'Dziękuję! Zapytanie zostało wysłane. Odpowiem w ciągu 24 godzin na podany e-mail lub telefon.');
        })
        .catch((err) => {
          const m = err && err.message === 'size' ? 'Zdjęcie jest zbyt duże. Wybierz mniejszy plik albo wyślij je w odpowiedzi na maila.' : (err && err.message && err.message !== 'fail' && err.message !== 'Failed to fetch' ? err.message : 'Nie udało się wysłać formularza. Spróbuj ponownie lub zadzwoń: 667 285 016.');
          showStatus('err', m);
        })
        .then(() => { setBusy(false); });
    });

    /* Powrót z wysyłki bez JS (przekierowanie z send.php) */
    const qs = window.location.search;
    if (/[?&]wyslano=1/.test(qs)) showStatus('ok', 'Dziękuję! Zapytanie zostało wysłane. Odpowiem w ciągu 24 godzin.');
    else if (/[?&]blad=1/.test(qs)) showStatus('err', 'Nie udało się wysłać formularza. Spróbuj ponownie lub zadzwoń: 667 285 016.');

    /* Przyciski cennika podpowiadają rodzaj dekoracji w formularzu */
    $$('[data-deco]').forEach((a) => {
      a.addEventListener('click', () => {
        const cb = $$('input[name="dekoracje[]"]', form).find((i) => i.value === a.dataset.deco);
        if (cb) cb.checked = true;
      });
    });
  }

  /* ---------- Zgoda na cookies ---------- */
  const KEY = 'jaku_cookie_consent';
  let banner = null;

  const readConsent = () => {
    try { return JSON.parse(localStorage.getItem(KEY)); } catch (e) { return null; }
  };
  const writeConsent = (c) => {
    try { localStorage.setItem(KEY, JSON.stringify(c)); } catch (e) { /* tryb prywatny */ }
  };

  /* Skrypty zewnętrzne (np. statystyki) dodawaj jako:
     <script type="text/plain" data-consent="analytics" src="..."></script>
     – uruchomią się dopiero po zgodzie użytkownika. */
  const activateScripts = (c) => {
    $$('script[type="text/plain"][data-consent]').forEach((s) => {
      if (!c[s.dataset.consent] || s.dataset.active) return;
      const n = document.createElement('script');
      if (s.src) n.src = s.src; else n.textContent = s.textContent;
      s.dataset.active = '1';
      document.head.appendChild(n);
    });
  };

  /* Ścieżki względne zależą od położenia strony (podstrony mogą leżeć głębiej) */
  const styleLink = $('link[rel="stylesheet"][href$="css/style.css"]');
  const BASE = styleLink ? styleLink.getAttribute('href').slice(0, -'css/style.css'.length) : '';
  const ICONS = `${BASE}img/icons.svg`;

  const buildBanner = () => {
    const el = document.createElement('div');
    el.className = 'cookie';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-labelledby', 'cookie-title');
    el.setAttribute('aria-describedby', 'cookie-desc');
    el.innerHTML = [
      `<h2 class="cookie__title" id="cookie-title"><svg class="icon" aria-hidden="true" focusable="false"><use href="${ICONS}#i-cookie"/></svg>Szanuję Twoją prywatność</h2>`,
      `<p id="cookie-desc">Ta strona korzysta z niezbędnych technologii (np. zapamiętanie wyboru cookies). Za Twoją zgodą mogę też używać plików analitycznych i marketingowych. Szczegóły w <a href="${BASE}polityka-prywatnosci.html#cookies">Polityce prywatności</a>.</p>`,
      '<div class="cookie__prefs" id="cookie-prefs" hidden>',
      '<div class="cookie__row"><div><strong>Niezbędne</strong><span>Zapewniają działanie strony. Zawsze włączone.</span></div><label class="switch"><input type="checkbox" checked disabled aria-label="Niezbędne – zawsze włączone"><i></i></label></div>',
      '<div class="cookie__row"><div><strong>Analityczne</strong><span>Anonimowe statystyki odwiedzin, dzięki którym ulepszam stronę.</span></div><label class="switch"><input type="checkbox" id="ck-analytics" aria-label="Analityczne"><i></i></label></div>',
      '<div class="cookie__row"><div><strong>Marketingowe</strong><span>Dopasowanie treści i reklam do Twoich zainteresowań.</span></div><label class="switch"><input type="checkbox" id="ck-marketing" aria-label="Marketingowe"><i></i></label></div>',
      '</div>',
      '<div class="cookie__actions">',
      '<button type="button" class="btn btn--primary btn--sm" data-ck="all">Akceptuję wszystkie</button>',
      '<button type="button" class="btn btn--ghost btn--sm" data-ck="necessary">Tylko niezbędne</button>',
      '<button type="button" class="btn btn--ghost btn--sm" data-ck="custom" aria-expanded="false" aria-controls="cookie-prefs">Dostosuj</button>',
      '</div>'
    ].join('');
    return el;
  };

  const closeBanner = () => {
    if (banner) { banner.remove(); banner = null; }
  };

  const save = (c) => {
    const prev = readConsent();
    c.necessary = true;
    c.ts = new Date().toISOString();
    writeConsent(c);
    closeBanner();
    activateScripts(c);
    if (prev && ((prev.analytics && !c.analytics) || (prev.marketing && !c.marketing))) window.location.reload();
  };

  const openBanner = (expanded) => {
    if (banner) return;
    banner = buildBanner();
    document.body.appendChild(banner);
    const prefs = $('#cookie-prefs', banner);
    const customBtn = $('[data-ck="custom"]', banner);
    const cur = readConsent() || {};
    $('#ck-analytics', banner).checked = !!cur.analytics;
    $('#ck-marketing', banner).checked = !!cur.marketing;

    const setExpanded = (on) => {
      prefs.hidden = !on;
      customBtn.setAttribute('aria-expanded', String(on));
      customBtn.textContent = on ? 'Zapisz wybór' : 'Dostosuj';
    };
    if (expanded) setExpanded(true);

    banner.addEventListener('click', (e) => {
      const b = e.target.closest('[data-ck]');
      if (!b) return;
      const type = b.dataset.ck;
      if (type === 'all') save({ analytics: true, marketing: true });
      else if (type === 'necessary') save({ analytics: false, marketing: false });
      else if (prefs.hidden) setExpanded(true);
      else save({ analytics: $('#ck-analytics', banner).checked, marketing: $('#ck-marketing', banner).checked });
    });
    banner.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && readConsent()) closeBanner();
    });
    if (expanded) $('#ck-analytics', banner).focus();
  };

  const stored = readConsent();
  if (stored) activateScripts(stored); else openBanner(false);
  $$('[data-cookie-settings]').forEach((b) => {
    b.addEventListener('click', () => openBanner(true));
  });
})();
