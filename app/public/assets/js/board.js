// Bacheca: filtro per tipo, settore, ricerca e contatori delle sezioni (nessun dato inviato al server).
(function () {
  var root = document.getElementById('bd2');
  if (!root) return;
  var chips = root.querySelectorAll('.bd2-chip');
  var search = root.querySelector('.bd2-search');
  var count = root.querySelector('.bd2-count');
  var empty = root.querySelector('.bd2-empty');
  var filter = 'all';
  var sectorSel = document.getElementById('bd2-sector-filter');
  var sector = 'all';

  function apply() {
    var q = search ? search.value.trim().toLowerCase() : '';
    var total = 0;
    root.querySelectorAll('.bd2-section').forEach(function (sec) {
      var visible = 0;
      sec.querySelectorAll('.bd2-card').forEach(function (card) {
        var ok = (filter === 'all' || card.getAttribute('data-type') === filter) &&
                 (sector === 'all' || card.getAttribute('data-sector') === sector) &&
                 (!q || (card.getAttribute('data-search') || '').indexOf(q) !== -1);
        card.style.display = ok ? '' : 'none';
        if (ok) visible++;
      });
      sec.style.display = visible ? '' : 'none';
      var n = sec.querySelector('.n');
      if (n) n.textContent = visible;
      total += visible;
    });
    if (count) count.textContent = total + (total === 1 ? ' attività visibile' : ' attività visibili');
    if (empty) empty.classList.toggle('show', total === 0);
  }

  chips.forEach(function (chip) {
    chip.addEventListener('click', function () {
      filter = chip.getAttribute('data-filter');
      chips.forEach(function (c) { c.setAttribute('aria-pressed', c === chip ? 'true' : 'false'); });
      apply();
    });
  });
  if (search) search.addEventListener('input', apply);
  if (sectorSel) {
    sector = sectorSel.value;
    sectorSel.addEventListener('change', function () { sector = sectorSel.value; apply(); });
  }
  apply();
})();
