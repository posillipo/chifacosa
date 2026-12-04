/* Studio · Primo Piano: dopo il trascinamento rinumera i badge 1, 2, 3… della lista (il salvataggio lo fa studio-kit). */
(function () {
  'use strict';
  var list = document.querySelector('.pnx-list');
  if (!list || !window.MutationObserver) return;
  function renumber() {
    Array.prototype.forEach.call(list.querySelectorAll(':scope > .pnx'), function (row, i) {
      var b = row.querySelector('.kit-num b');
      if (b) b.textContent = String(i + 1);
    });
  }
  new MutationObserver(renumber).observe(list, { childList: true });
})();
