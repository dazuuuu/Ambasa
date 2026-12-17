// PHP owns routing. Keep native navigation, form payloads and history intact.
(() => {
  const bar = document.createElement('div');
  bar.setAttribute('role', 'progressbar');
  bar.setAttribute('aria-label', 'Loading page');
  bar.style.cssText = 'position:fixed;inset:0 0 auto;height:3px;z-index:2147483647;' +
    'background:#16b887;pointer-events:none;transform-origin:left;transform:scaleX(.28)';

  let timeout;
  let pendingForm;
  let busyButton;

  function reset() {
    clearTimeout(timeout);
    bar.remove();
    bar.getAnimations?.().forEach(animation => animation.cancel());
    if (busyButton) {
      busyButton.removeAttribute('aria-busy');
      busyButton.style.cursor = previousCursor;
    }
    busyButton = pendingForm = null;
  }

  let previousCursor;
  function start() {
    if (!bar.isConnected) {
      document.body.append(bar);
      if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        bar.animate?.([{transform: 'scaleX(.12)'}, {transform: 'scaleX(.94)'}],
          {duration: 1800, easing: 'ease-out', fill: 'forwards'});
      }
    }
    // Navigation can be cancelled or turn into a file download.
    clearTimeout(timeout);
    timeout = setTimeout(reset, 15000);
  }

  function sameWindow(target) {
    return !target || target.toLowerCase() === '_self';
  }

  window.addEventListener('click', event => {
    if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey ||
        event.shiftKey || event.altKey) return;
    const link = event.target.closest?.('a[href]');
    if (!link || !sameWindow(link.target) || link.hasAttribute('download') ||
        link.hasAttribute('data-no-loading')) return;
    const url = new URL(link.href, location.href);
    if (url.origin !== location.origin || url.pathname === location.pathname && url.search === location.search ||
        /\.(csv|xlsx?|pdf|zip)$/i.test(url.pathname)) return;
    start();
  });

  window.addEventListener('submit', event => {
    const form = event.target;
    const button = event.submitter;
    if (event.defaultPrevented || !(form instanceof HTMLFormElement) ||
        form.hasAttribute('data-no-loading') || button?.hasAttribute('data-no-loading') ||
        !sameWindow(button?.getAttribute('formtarget') ?? form.target) ||
        (button?.getAttribute('formmethod') || form.method).toLowerCase() === 'dialog') return;

    if (pendingForm === form) {
      event.preventDefault();
      return;
    }
    reset();
    pendingForm = form;
    // Disabling a named submitter would strip its value from the request.
    if (button && !button.hasAttribute('aria-busy')) {
      busyButton = button;
      previousCursor = button.style.cursor;
      button.style.cursor = 'progress';
      button.setAttribute('aria-busy', 'true');
    }
    start();
  });

  window.addEventListener('pagehide', reset);
  window.addEventListener('pageshow', reset);
  window.addEventListener('keydown', event => {
    if (event.key === 'Escape') reset();
  });
})();
