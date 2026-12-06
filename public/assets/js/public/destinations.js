(function () {
  var searchInput = document.getElementById('routeSearch');
  var sortSelect = document.getElementById('routeSort');
  var grid = document.getElementById('routeGrid');
  var noResults = document.getElementById('noResults');
  if (!grid) return;

  var cards = Array.prototype.slice.call(grid.querySelectorAll('.route-card'));

  function applyFilters() {
    var query = (searchInput.value || '').trim().toLowerCase();
    var visible = 0;

    cards.forEach(function (card) {
      var matches = !query ||
        card.dataset.from.indexOf(query) !== -1 ||
        card.dataset.to.indexOf(query) !== -1;
      card.style.display = matches ? '' : 'none';
      if (matches) visible += 1;
    });

    noResults.style.display = visible === 0 ? 'block' : 'none';
  }

  function applySort() {
    var mode = sortSelect.value;
    var sorted = cards.slice();

    if (mode === 'price-asc') {
      sorted.sort(function (a, b) { return Number(a.dataset.price) - Number(b.dataset.price); });
    } else if (mode === 'price-desc') {
      sorted.sort(function (a, b) { return Number(b.dataset.price) - Number(a.dataset.price); });
    } else if (mode === 'duration-asc') {
      sorted.sort(function (a, b) { return Number(a.dataset.duration) - Number(b.dataset.duration); });
    }

    sorted.forEach(function (card) { grid.appendChild(card); });
  }

  searchInput.addEventListener('input', applyFilters);
  sortSelect.addEventListener('change', applySort);
})();
