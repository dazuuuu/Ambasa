(function () {
  document.addEventListener('submit', function (e) {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-no-loading')) return;

    const btn = form.querySelector('button[type="submit"]');
    if (!btn || btn.classList.contains('is-loading')) return;

    btn.dataset.originalText = btn.innerHTML;
    btn.classList.add('is-loading');
    btn.innerHTML = '<span class="loader-bar"></span>';
  });
})();
