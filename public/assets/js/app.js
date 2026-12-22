// Capture before the seat picker saves each passenger's details for a redraw.
document.addEventListener('input', event => {
  const field = event.target;
  if (!field.matches?.('input[data-local-mobile]') || event.isComposing ||
      event.inputType?.startsWith('delete')) return;

  const original = field.value;
  const digits = original.replace(/[\s()-]/g, '');
  if (!/^7[0-9]{0,8}$/.test(digits)) return;

  const caret = original.slice(0, field.selectionStart).replace(/[\s()-]/g, '').length;
  field.value = '0' + digits;
  field.setSelectionRange(caret + 1, caret + 1);
}, true);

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

// Each login or setup field can be revealed independently.
document.querySelectorAll('input[type="password"][data-reveal]').forEach(input => {
  const wrapper = document.createElement('span');
  wrapper.className = 'secret-field';
  const button = document.createElement('button');
  button.type = 'button';
  const label = input.labels?.[0]?.textContent || input.getAttribute('aria-label') || input.placeholder;
  const setVisible = visible => {
    input.type = visible ? 'text' : 'password';
    button.textContent = visible ? 'Hide' : 'Show';
    button.setAttribute('aria-label', button.textContent + ' ' + label);
  };
  setVisible(false);
  button.addEventListener('click', () => setVisible(input.type === 'password'));
  input.form?.addEventListener('submit', () => setVisible(false));
  input.closest('details')?.addEventListener('toggle', event => {
    if (!event.target.open) setVisible(false);
  });
  input.before(wrapper);
  wrapper.append(input, button);
});
