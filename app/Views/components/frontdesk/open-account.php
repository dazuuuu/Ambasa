<dialog id="deskAccount" class="admin-card" aria-labelledby="deskAccountTitle" style="max-width:min(450px,92vw);margin:auto;border-radius:14px">
  <h2 id="deskAccountTitle">Open live frontdesk</h2>
  <p>Bookings, messages and changes will be recorded under the selected account.</p>
  <?php if ($operators): ?>
    <form method="post" action="/admin/preview/frontdesk">
      <?= csrf_field() ?>
      <input type="hidden" name="destination" value="/admin/dashboard">
      <div class="field">
        <label for="deskOperator">Frontdesk account</label>
        <select id="deskOperator" name="operator" required>
          <option value="">Choose staff and office</option>
          <?php foreach ($operators as $operator): ?>
            <option value="<?= (int)$operator['id'] ?>"><?= e($operator['name'].' · '.($operator['office'] ?? 'No office')) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button class="admin-btn">Continue to live frontdesk</button>
    </form>
  <?php elseif (($_SESSION['admin_role'] ?? null) === 'superadmin'): ?>
    <a href="/admin/users/create/frontdesk">Create a frontdesk account</a>
  <?php else: ?>
    <p>No active frontdesk staff in your office.</p>
  <?php endif; ?>
  <form method="dialog"><button class="admin-logout">Cancel</button></form>
</dialog>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const desk = document.getElementById('frontdeskWorkspace');
  const dialog = document.getElementById('deskAccount');
  function openAccount(destination) {
    const input = dialog.querySelector('[name="destination"]');
    if (input) input.value = destination;
    dialog.showModal();
  }
  // Read-only pages (schedules, manifests, reports) are safe to just look at
  // while previewing — only an action that would actually record something
  // under an account needs to stop and ask which real account to open.
  function isReadOnly(path) {
    return /^\/admin\/reports(\/|$)/.test(path);
  }
  // "Exit preview" must always actually leave, never pop this same modal —
  // otherwise a stuck preview with no staff accounts to pick traps the
  // viewer with no way out.
  function isExit(path) {
    return path === '/admin/preview/exit' || path === '/admin/dashboard';
  }
  document.getElementById('openLiveDesk')?.addEventListener('click', () => openAccount('/admin/dashboard'));
  desk.addEventListener('click', event => {
    const link = event.target.closest('a[href]');
    if (!link || link.target === '_blank') return;
    if (isReadOnly(link.pathname) || isExit(link.pathname)) return;
    event.preventDefault();
    openAccount(link.pathname + link.search);
  });
  desk.querySelector('.fd-filter')?.addEventListener('submit', event => {
    const action = event.target.getAttribute('action') || window.location.pathname;
    if (isReadOnly(action)) return;
    event.preventDefault();
    openAccount('/admin/dashboard?' + new URLSearchParams(new FormData(event.target)));
  });
});
</script>
