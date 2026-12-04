/* Studio · Primo Piano: (1) dopo il trascinamento rinumera i badge; (2) la casella di ricerca apre una tendina con gli
   ultimi caricamenti (immagine, titolo, tipo), con scorrimento infinito, e permette di fissare un elemento al volo. */
(function () {
  'use strict';

  // ---- 1) rinumerazione dopo il trascinamento
  var list = document.querySelector('.pnx-list');
  if (list && window.MutationObserver) {
    new MutationObserver(function () {
      Array.prototype.forEach.call(list.querySelectorAll(':scope > .pnx'), function (row, i) {
        var b = row.querySelector('.kit-num b');
        if (b) b.textContent = String(i + 1);
      });
    }).observe(list, { childList: true });
  }

  // ---- 2) tendina «ultimi caricamenti»
  var input = document.getElementById('fx-q');
  var drop = document.getElementById('fx-drop');
  var items = document.getElementById('fx-list');
  var more = document.getElementById('fx-more');
  if (!input || !drop || !items || !more) return;
  var csrfEl = document.querySelector('input[name=csrf]');
  var csrf = csrfEl ? csrfEl.value : '';
  var offset = 0, loading = false, done = false, loaded = false, observer = null;

  function open() {
    drop.hidden = false;
    input.setAttribute('aria-expanded', 'true');
    if (!loaded) { loadMore(); }
  }
  function close() {
    drop.hidden = true;
    input.setAttribute('aria-expanded', 'false');
  }
  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text !== undefined && text !== null) e.textContent = text;
    return e;
  }
  function row(it) {
    var r = el('div', 'fx-row');
    if (it.cover) {
      var img = el('img', 'fx-img'); img.src = it.cover; img.alt = ''; img.loading = 'lazy'; r.appendChild(img);
    } else {
      r.appendChild(el('span', 'fx-img fx-ph', '•'));
    }
    var body = el('div', 'fx-body');
    body.appendChild(el('span', 'fx-type', it.label + (it.date ? ' · ' + it.date : '')));
    var t = el('b', 'fx-title', it.titolo || '📷 Foto');
    body.appendChild(t);
    r.appendChild(body);
    var act = el('div', 'fx-act');
    if (it.pinned) {
      act.appendChild(el('span', 'stc-status stc-s-grey', 'Già fissato'));
    } else {
      var btn = el('button', 'stc-act primary', 'Fissa');
      btn.type = 'button';
      btn.addEventListener('click', function () { pin(it, btn); });
      act.appendChild(btn);
    }
    r.appendChild(act);
    return r;
  }
  function loadMore() {
    if (loading || done) return;
    loading = true;
    more.hidden = false;
    more.textContent = 'Caricamento…';
    fetch(location.pathname + '?feed=recent&offset=' + offset, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        loaded = true;
        d.items.forEach(function (it) { items.insertBefore(row(it), more); });
        offset = d.next;
        done = !d.more;
        if (!d.items.length && offset === 0) { items.insertBefore(el('div', 'fx-empty', 'Nessun contenuto ancora.'), more); }
        more.hidden = done;
        more.textContent = 'Scorri per vedere altri';
      })
      .catch(function () { more.textContent = 'Errore di caricamento, riprova scorrendo.'; })
      .then(function () { loading = false; });
  }
  function pin(it, btn) {
    btn.disabled = true;
    var fd = new FormData();
    fd.set('csrf', csrf); fd.set('action', 'pin'); fd.set('tipo', it.tipo); fd.set('id', String(it.id)); fd.set('q', '');
    fetch(location.pathname, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function () { location.reload(); })
      .catch(function () { btn.disabled = false; });
  }

  input.addEventListener('focus', open);
  input.addEventListener('click', open);
  document.addEventListener('mousedown', function (e) {
    if (!drop.contains(e.target) && e.target !== input) close();
  });
  input.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });

  // scorrimento infinito: quando la fine dell'elenco entra nella tendina, carica la pagina successiva
  if ('IntersectionObserver' in window) {
    observer = new IntersectionObserver(function (entries) {
      if (entries[0].isIntersecting && !drop.hidden) loadMore();
    }, { root: items, rootMargin: '80px' });
    observer.observe(more);
  }
})();
