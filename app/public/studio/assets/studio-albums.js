/* Studio · Album: in modifica mostra le foto già presenti (le più recenti per prime) sopra il selettore di nuove foto. */
(function () {
  'use strict';
  var dlg = document.getElementById('al-dlg');
  var box = document.getElementById('al-current');
  var grid = document.getElementById('al-current-grid');
  var count = document.getElementById('al-current-count');
  if (!dlg || !box || !grid) return;
  dlg.addEventListener('kit:open', function (e) {
    var photos = (e.detail && Array.isArray(e.detail.photos)) ? e.detail.photos : [];
    grid.textContent = '';
    if (!photos.length) { box.hidden = true; return; }
    photos.forEach(function (src, i) {
      var a = document.createElement('a');
      a.href = src; a.target = '_blank'; a.rel = 'noopener';
      a.className = 'al-current-thumb' + (i === photos.length - 1 ? ' is-cover' : '');
      a.title = i === photos.length - 1 ? 'Copertina' : 'Foto ' + (photos.length - i);
      var img = document.createElement('img');
      img.src = src; img.alt = ''; img.loading = 'lazy';
      a.appendChild(img);
      grid.appendChild(a);
    });
    count.textContent = '(' + photos.length + ')';
    box.hidden = false;
  });
})();
