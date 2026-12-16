<?php
/** @var array $items, array $offices, string $role */
$canPickOffice = $role === 'superadmin' || $role === 'admin';
?>
<div class="admin-card" style="margin-bottom:20px; max-width:620px;">
  <div class="admin-card-title" style="margin-bottom:12px;">Send a Notification</div>

  <?php if (($_GET['error'] ?? '') === 'empty'): ?>
    <div class="admin-auth-error" style="margin-bottom:12px;">Type a message first.</div>
  <?php elseif (($_GET['error'] ?? '') === 'no_office'): ?>
    <div class="admin-auth-error" style="margin-bottom:12px;">Your account isn't assigned to an office.</div>
  <?php elseif (!empty($_GET['sent'])): ?>
    <div style="background:#eefbf1; border:1px solid #bfe8cc; padding:10px 14px; border-radius:8px; margin-bottom:12px; font-size:0.86rem;">Sent.</div>
  <?php endif; ?>

  <form method="post" action="/admin/notifications/send">
    <?= csrf_field() ?>
    <div class="field">
      <label>Send to</label>
      <select name="target" id="notifTarget" onchange="document.getElementById('officePicker').style.display = this.value === 'office_staff' ? 'block' : 'none';">
        <option value="office_staff">Office staff<?= $canPickOffice ? ' (pick office below)' : ' (your office)' ?></option>
        <option value="managers">All managers</option>
      </select>
    </div>

    <?php if ($canPickOffice): ?>
      <div class="field" id="officePicker">
        <label>Office</label>
        <select name="office_id">
          <?php foreach ($offices as $o): ?>
            <option value="<?= (int) $o['id'] ?>"><?= e($o['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php else: ?>
      <div id="officePicker"></div>
    <?php endif; ?>

    <div class="field">
      <label>Message</label>
      <textarea name="message" rows="3" style="width:100%;" required></textarea>
    </div>

    <button type="submit" class="admin-btn">Send</button>
  </form>
</div>

<div class="admin-card">
  <div class="admin-card-title" style="margin-bottom:12px;">Inbox</div>
  <?php if (empty($items)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No notifications yet.</p>
  <?php else: ?>
    <?php foreach ($items as $n): ?>
      <div style="padding:10px 0; border-bottom:1px solid var(--admin-border);">
        <div style="font-size:0.78rem; color:var(--admin-text-soft); margin-bottom:2px;">
          <?= e($n['sender_name']) ?> &middot; <?= e(date('d M Y, H:i', strtotime($n['created_at']))) ?>
        </div>
        <div style="font-size:0.9rem;"><?= nl2br(e($n['message'])) ?></div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
