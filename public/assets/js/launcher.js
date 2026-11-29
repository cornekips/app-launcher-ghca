(function () {
  'use strict';

  var input = document.getElementById('app-search');
  var grid = document.getElementById('app-grid');
  if (!input || !grid) {
    return;
  }

  var tiles = Array.prototype.slice.call(grid.querySelectorAll('.app-tile'));

  input.addEventListener('input', function () {
    var query = input.value.trim().toLowerCase();
    tiles.forEach(function (tile) {
      var name = tile.getAttribute('data-name') || '';
      tile.style.display = name.indexOf(query) === -1 ? 'none' : '';
    });
  });
})();
