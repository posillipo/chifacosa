// Bacheca: filtro per tipo e ricerca sulle attività già caricate (nessun dato inviato al server).
(function () {
  var root = document.querySelector('.bd3');
  if (!root) return;
  var chips = root.querySelectorAll('.bd3-chip');
  var search = root.querySelector('.bd3-search');
  var count = root.querySelector('.bd3-count');
  var nomatch = root.querySelector('.bd3-nomatch');
  var filter = 'all';

  function apply() {
    var q = search ? search.value.trim().toLowerCase() : '';
    var total = 0;
    root.querySelectorAll('.bd3-day').forEach(function (day) {
      var visible = 0;
      day.querySelectorAll('.bd3-item').forEach(function (item) {
        var ok = (filter === 'all' || item.getAttribute('data-type') === filter) &&
                 (!q || (item.getAttribute('data-search') || '').indexOf(q) !== -1);
        item.style.display = ok ? '' : 'none';
        if (ok) visible++;
      });
      day.style.display = visible ? '' : 'none';
      total += visible;
    });
    if (count) count.textContent = total + (total === 1 ? ' attività' : ' attività');
    if (nomatch) nomatch.hidden = total !== 0;
  }

  chips.forEach(function (chip) {
    chip.addEventListener('click', function () {
      filter = chip.getAttribute('data-filter');
      chips.forEach(function (c) { c.setAttribute('aria-pressed', c === chip ? 'true' : 'false'); });
      apply();
    });
  });
  if (search) search.addEventListener('input', apply);
  apply();
})();
