(function () {
  var loader = document.getElementById('siteLoader');
  if (!loader) return;

  document.body.classList.add('is-loading');

  function hide() {
    loader.classList.add('is-hidden');
    document.body.classList.remove('is-loading');
    window.setTimeout(function () {
      if (loader.parentNode) loader.parentNode.removeChild(loader);
    }, 600);
  }

  var minDelay = 500;
  var start = Date.now();

  window.addEventListener('load', function () {
    var elapsed = Date.now() - start;
    window.setTimeout(hide, Math.max(0, minDelay - elapsed));
  });

  // Safety net: never leave the loader stuck if `load` is delayed indefinitely.
  window.setTimeout(hide, 4000);
})();
