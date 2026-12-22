<?php
/** @var array $staff, int $sent */
$byProfession = [];
foreach ($staff as $s) {
    $label = $s['profession_name'] ?: ($s['profession'] === 'driver' ? 'Driver' : 'Employee');
    $byProfession[$label][] = $s;
}
ksort($byProfession);
?>
<style>
.staff-sms { flex:none; width:100%; max-width:760px; min-width:0 }
.staff-sms h1 { font-size:1.25rem; margin:0 0 6px }
.staff-sms p { color:var(--admin-text-soft); font-size:.875rem; line-height:1.5; margin:6px 0 18px }
.staff-sms .send-result { padding:12px; background:var(--admin-panel-alt); border-left:3px solid var(--admin-blue); color:var(--admin-text) }
.staff-sms textarea { resize:vertical; min-height:100px; font-size:.95rem }
.staff-sms fieldset { border:0; margin:0 0 18px; padding:0; min-width:0 }
.staff-sms legend { padding:0; font-size:.95rem; font-weight:700; margin-bottom:10px }
.staff-sms select { margin-bottom:12px; font-size:.9rem }
.staff-sms .recipient-group { border:1px solid var(--admin-border); border-radius:10px; overflow:hidden }
.staff-sms .recipient-group + .recipient-group { margin-top:14px }
.staff-sms .recipient-row {
  display:grid; grid-template-columns:18px minmax(0,1fr) auto 12rem; gap:12px; align-items:center;
  padding:11px 16px; min-height:48px; cursor:pointer; font-size:.9rem; line-height:1.4;
}
.staff-sms .recipient-row + .recipient-row { border-top:1px solid var(--admin-border) }
.staff-sms .recipient-row span { overflow-wrap:anywhere; font-weight:500 }
.staff-sms .recipient-row small { color:var(--admin-text-soft); font-size:.84rem; font-variant-numeric:tabular-nums; text-align:right; overflow-wrap:anywhere }
.staff-sms .recipient-row input[type=checkbox] {
  width:18px; height:18px; margin:0; padding:0; accent-color:var(--admin-blue); cursor:pointer;
}
.staff-sms .recipient-row input:focus-visible { outline:2px solid var(--admin-blue); outline-offset:3px }
.staff-sms .profession-heading { background:var(--admin-panel-alt) }
.staff-sms .profession-heading span { font-weight:700 }
.staff-sms .recipient-row:hover { background:color-mix(in srgb,var(--admin-blue) 5%,var(--admin-panel)) }
.staff-sms .recipient-row:has(:checked) { background:color-mix(in srgb,var(--admin-blue) 9%,var(--admin-panel)) }
.staff-sms .recipient-row:has(:checked) span { color:var(--admin-blue); font-weight:600 }
.staff-sms .copy-login {
  border:1px solid var(--admin-border); background:var(--admin-panel); color:var(--admin-text-soft);
  font-size:.76rem; padding:4px 9px; border-radius:6px; cursor:pointer; white-space:nowrap;
}
.staff-sms .copy-login:hover { color:var(--admin-blue); border-color:var(--admin-blue) }
.staff-sms .actions { display:flex; align-items:center; gap:12px; flex-wrap:wrap; justify-content:space-between }
.staff-sms output { font-size:.88rem; color:var(--admin-text-soft) }
.staff-sms .message-step { margin-top:18px; border-top:1px solid var(--admin-border); padding-top:18px }
.staff-sms .message-box { position:relative }
.staff-sms .message-box textarea { width:100%; padding-right:110px; box-sizing:border-box }
.staff-sms .send-inline {
  position:absolute; right:10px; bottom:10px; background:#1f9d55; color:#fff; border:0;
  padding:8px 16px; border-radius:7px; font-size:.85rem; font-weight:600; cursor:pointer;
}
.staff-sms .send-inline:hover { background:#188046 }
.staff-sms .send-inline:disabled { background:#9bbfa9; cursor:not-allowed }
@media (max-width:600px) {
  .staff-sms .recipient-row { grid-template-columns:18px minmax(0,1fr); gap:2px 12px; padding:10px 12px }
  .staff-sms .recipient-row input { grid-row:1 / span 2 }
  .staff-sms .recipient-row small { grid-column:2; text-align:left }
  .staff-sms .recipient-row .copy-login { grid-column:2; justify-self:start }
  .staff-sms .profession-heading { grid-template-columns:18px minmax(0,1fr) auto }
  .staff-sms .profession-heading input { grid-row:1 }
  .staff-sms .profession-heading small { grid-column:3 }
}
</style>
<section class="admin-card staff-sms">
  <h1>Message Staff</h1>
  <p>Select a profession to include everyone in it, or choose individual staff members.</p>
  <?php if ($sent >= 0): ?>
    <?php $attempted = (int)($_GET['attempted'] ?? $sent); ?>
    <p class="send-result" role="status">
      <?php if ($attempted): ?>
        <?= $sent ?> of <?= $attempted ?> messages accepted by the SMS provider.
      <?php else: ?>
        Nothing sent. Select recipients with phone numbers and enter a message.
      <?php endif; ?>
    </p>
  <?php endif; ?>
  <form method="post" action="/admin/staff/sms" onsubmit="return confirm(this.elements.namedItem('target')?.value === 'all_staff' ? 'Send a paid SMS to all active staff across every office?' : 'Send this message to everyone selected?')">
    <?= csrf_field() ?>
    <fieldset>
      <legend>Recipients</legend>
      <?php if ($allCount!==null): ?>
        <select name="target" id="staffTarget" aria-label="Recipients">
          <option value="selected">Selected staff</option>
          <option value="all_staff">All staff · every office (<?= $allCount ?> phone numbers)</option>
        </select>
        <p id="allStaffNote" hidden>Each active staff phone number receives one text. Your account is excluded.</p>
      <?php endif; ?>
      <fieldset id="staffSelection" aria-label="Staff by profession">
        <?php foreach ($byProfession as $label => $members): ?>
          <div class="recipient-group">
            <label class="recipient-row profession-heading">
              <input type="checkbox" class="profession-toggle">
              <span><?= e((string)$label) ?></span>
              <small><?= count($members) ?> staff</small>
            </label>
            <?php foreach ($members as $m): ?>
              <label class="recipient-row">
                <input type="checkbox" name="staff_ids[]" value="<?= (int)$m['id'] ?>" class="staff-checkbox">
                <span><?= e(trim($m['first_name'].' '.($m['last_name'] ?? ''))) ?></span>
                <button type="button" class="copy-login" data-url="https://ambasaliners.com/staff/login" title="Copy the staff login link to share with this person">Copy login link</button>
                <small><?= e($m['phone'] ?: 'No phone number') ?></small>
              </label>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
        <?php if (!$byProfession): ?><p>No active staff records found.</p><?php endif; ?>
      </fieldset>
    </fieldset>
    <div class="message-step" id="messageStep" hidden>
      <label for="staffMessage" style="display:block; font-weight:700; font-size:.95rem; margin-bottom:10px">Message</label>
      <div class="message-box">
        <textarea id="staffMessage" name="message" rows="4" placeholder="Write your SMS…" required></textarea>
        <button type="submit" class="send-inline">Send</button>
      </div>
    </div>
    <div class="actions">
      <output id="staffCount" aria-live="polite"></output>
    </div>
  </form>
</section>
<script>
(() => {
  const target = document.getElementById('staffTarget');
  const selection = document.getElementById('staffSelection');
  const messageStep = document.getElementById('messageStep');
  const messageField = document.getElementById('staffMessage');
  const groups = [...selection.querySelectorAll('.recipient-group')].map(group => ({
    toggle: group.querySelector('.profession-toggle'),
    members: [...group.querySelectorAll('.staff-checkbox')]
  }));
  function update() {
    const all = target?.value === 'all_staff';
    selection.hidden = selection.disabled = all;
    if (target) document.getElementById('allStaffNote').hidden = !all;
    let total = 0;
    for (const {toggle, members} of groups) {
      const count = members.filter(member => member.checked).length;
      toggle.checked = count === members.length;
      toggle.indeterminate = count > 0 && count < members.length;
      total += count;
    }
    document.getElementById('staffCount').textContent = all ? 'All staff selected' : total + ' selected';
    const hasRecipients = all || total > 0;
    messageStep.hidden = !hasRecipients;
    messageField.required = hasRecipients;
    if (hasRecipients && document.activeElement !== messageField) messageField.focus({ preventScroll: false });
  }
  for (const {toggle, members} of groups) {
    toggle.addEventListener('change', () => {
      for (const member of members) member.checked = toggle.checked;
    });
  }
  selection.addEventListener('change',update);
  target?.addEventListener('change',update);
  window.addEventListener('pageshow',update);
  for (const btn of document.querySelectorAll('.copy-login')) {
    btn.addEventListener('click', async (e) => {
      e.preventDefault();
      try {
        await navigator.clipboard.writeText(btn.dataset.url);
        const original = btn.textContent;
        btn.textContent = 'Copied!';
        setTimeout(() => { btn.textContent = original; }, 1500);
      } catch {
        prompt('Copy this login link:', btn.dataset.url);
      }
    });
  }
  update();
})();
</script>
