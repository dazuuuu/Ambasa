(function () {
  const seats = document.querySelectorAll('.js-seatbus-seat:not([disabled])');
  const selectedList = document.getElementById('bkSelectedList');
  const totalEl = document.getElementById('bkSelectedTotal');
  const inputsBox = document.getElementById('bkSeatInputs');
  const continueBtn = document.getElementById('bkContinueBtn');
  const fareDestination = document.getElementById('bkFareDestination');
  let fare = window.BK_FARE || 0;
  if (fareDestination) {
    fareDestination.addEventListener('change', function () {
      const option = fareDestination.options[fareDestination.selectedIndex];
      fare = option ? parseFloat(option.getAttribute('data-price')) || 0 : window.BK_FARE || 0;
      render();
    });
  }
  const selected = new Set();

  if (!seats.length) return;

  function money(n) {
    return 'KSh ' + n.toLocaleString('en-KE', {maximumFractionDigits: 2});
  }

  function render() {
    if (selected.size === 0) {
      selectedList.innerHTML = '<span class="bk-summary-empty">No seats selected yet</span>';
      continueBtn.disabled = true;
    } else {
      const chips = [];
      selected.forEach((seat) => {
        const btn = document.querySelector('.js-seatbus-seat[data-seat="' + seat + '"]');
        chips.push('<span class="bk-summary-chip">' + (btn ? btn.textContent.trim() : seat) + '</span>');
      });
      selectedList.innerHTML = chips.join('');
      continueBtn.disabled = false;
    }

    totalEl.textContent = money(selected.size * fare);

    inputsBox.innerHTML = '';
    selected.forEach((seat) => {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'seats[]';
      input.value = seat;
      inputsBox.appendChild(input);
    });
  }

  seats.forEach((btn) => {
    btn.addEventListener('click', () => {
      const seat = parseInt(btn.dataset.seat, 10);
      if (selected.has(seat)) {
        selected.delete(seat);
        btn.classList.remove('seatbus-selected');
        btn.classList.add('seatbus-open');
      } else {
        selected.add(seat);
        btn.classList.remove('seatbus-open');
        btn.classList.add('seatbus-selected');
      }
      btn.setAttribute('aria-label', btn.textContent.trim() + (selected.has(seat) ? ' · Selected' : ' · Open'));
      render();
    });
  });

  render();
})();
