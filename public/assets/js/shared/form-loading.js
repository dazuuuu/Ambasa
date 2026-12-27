// Stops a slow/dropped connection from turning one click into several
// duplicate submissions: the first submit locks every submit button in the
// form immediately (synchronously, before the request even goes out), so
// any further clicks before the page actually moves on are ignored outright.
// The lock clears — letting a fresh attempt through — the moment the browser
// shows this page again: back/forward, bfcache restore, or simply because a
// failed/offline request never navigated away in the first place. A timeout
// is a second, independent way out of the same "it failed completely" case,
// for the rarer in-page (fetch/AJAX) submit that never triggers pageshow.
// Opt a form out entirely with data-no-loading, e.g. one that already does
// its own submit-lock handling.
(function () {
  var LOCK_MS = 20000;

  function submitButtons(form) {
    return Array.prototype.slice.call(form.querySelectorAll('button[type="submit"], input[type="submit"]'));
  }

  function unlock(form) {
    if (!form || !form.dataset.submitting) return;
    delete form.dataset.submitting;
    submitButtons(form).forEach(function (btn) {
      btn.disabled = false;
      btn.classList.remove('is-loading');
      if (btn.dataset.originalText !== undefined) {
        btn.innerHTML = btn.dataset.originalText;
        delete btn.dataset.originalText;
      }
    });
    if (form.dataset.submitLockTimer) {
      clearTimeout(Number(form.dataset.submitLockTimer));
      delete form.dataset.submitLockTimer;
    }
  }

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-no-loading')) return;
    // A GET form (search/filter) never records anything — resubmitting it is
    // harmless, so leave those alone rather than add needless friction.
    if ((form.getAttribute('method') || 'get').toLowerCase() === 'get') return;
    // This listener is delegated on document, so — since submit events
    // bubble — it always runs after any listener the form itself attached.
    // A form that intercepts its own first submit to show a confirmation
    // step (preventDefault, then requestSubmit() once the user confirms)
    // already cancelled this particular event; it isn't a real submission
    // attempt yet, so don't lock the form or it blocks the later, real one.
    if (e.defaultPrevented) return;

    if (form.dataset.submitting) {
      // Already recorded a submit for this form that hasn't resolved (page
      // hasn't moved on, hasn't come back via pageshow) — a further click is
      // treated as a duplicate and dropped.
      e.preventDefault();
      return;
    }

    form.dataset.submitting = '1';
    var buttons = submitButtons(form);
    buttons.forEach(function (btn) {
      if (btn.dataset.originalText === undefined) btn.dataset.originalText = btn.innerHTML;
      btn.disabled = true;
      btn.classList.add('is-loading');
      btn.innerHTML = '<span class="loader-bar"></span>';
    });
    form.dataset.submitLockTimer = String(setTimeout(function () { unlock(form); }, LOCK_MS));
  });

  // The page is shown again without a fresh load (back/forward, bfcache, or
  // the browser simply never left because the request failed/dropped) — that
  // is exactly the "it failed completely" case the lock must let through.
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('form[data-submitting]').forEach(unlock);
  });
})();
