<?php
/** @var array $items, array $offices, string $role */
$canPickOffice = $role === 'superadmin' || $role === 'admin';
?>
<section class="admin-card inbox">
  <div class="admin-card-title">Inbox</div>
  <p id="inboxRefresh" hidden><a class="admin-btn" href="/admin/notifications">Show new notifications</a></p>
  <?php if (!$items): ?><p>You're up to date. New notifications will appear here.</p><?php endif; ?>
  <?php foreach ($items as $n):
    $type = $n['event_type'];
    $title = ['message'=>'Message','departure'=>'Bus departed','confirmed'=>'Ready for collection','collected'=>'Funds collected'][$type]; ?>
    <article class="inbox-row <?= $n['read_at']?'':'fresh' ?>">
      <div>
        <strong><?= $title ?></strong>
        <small><?= e($n['sender_name']) ?> · <?= date('d M Y, H:i',strtotime($n['created_at'])) ?></small>
        <p><?= nl2br(e($n['message'])) ?></p>
        <?php if ($n['sale_date']): ?>
          <a href="/admin/reports?tab=sales_collection&amp;sale_date=<?= e($n['sale_date']) ?>&amp;office_id_report=<?= (int)$n['recipient_office_id'] ?>">View sales collection →</a>
        <?php endif; ?>
      </div>
      <form method="post" action="/admin/notifications/delete">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
        <button type="submit" title="Delete from my inbox">Delete</button>
      </form>
    </article>
  <?php endforeach; ?>
  <?php if ($next): ?><a class="admin-btn" href="?before=<?= $next ?>">Older notifications</a><?php endif; ?>
</section>
<?php if (in_array($role,['admin','superadmin','manager'],true)): ?>
<details class="admin-card inbox" <?= isset($_GET['error']) || isset($_GET['sent']) || isset($_GET['broadcast'])?'open':'' ?>>
  <summary>Send a notification</summary>
  <?php if (($_GET['error'] ?? '') === 'empty'): ?>
    <div class="admin-auth-error" style="margin-bottom:12px;">Type a message first.</div>
  <?php elseif (($_GET['error'] ?? '') === 'no_office'): ?>
    <div class="admin-auth-error" style="margin-bottom:12px;">Your account isn't assigned to an office.</div>
  <?php elseif (isset($_GET['broadcast'])): ?>
    <p role="status">Delivered to <?= (int)$_GET['broadcast'] ?> staff inboxes.</p>
  <?php elseif (!empty($_GET['sent'])): ?>
    <div style="background:#eefbf1; border:1px solid #bfe8cc; padding:10px 14px; border-radius:8px; margin-bottom:12px; font-size:0.86rem;">Sent.</div>
  <?php endif; ?>

  <form method="post" action="/admin/notifications/send"
        onsubmit="return this.elements.target.value !== 'all_staff' || confirm('Send this notification to all other active staff accounts across every office?')">
    <?= csrf_field() ?>
    <div class="field">
      <label>Send to</label>
      <select name="target" id="notifTarget" onchange="document.getElementById('officePicker').style.display = this.value === 'office_staff' ? 'block' : 'none';">
        <option value="office_staff">Office staff<?= $canPickOffice ? ' (pick office below)' : ' (your office)' ?></option>
        <option value="managers">All managers</option>
        <?php if (($_SESSION['admin_role'] ?? '')==='superadmin'): ?>
          <option value="all_staff">All staff · every office</option>
        <?php endif; ?>
      </select>
    </div>

    <?php if ($canPickOffice): ?>
      <div class="field" id="officePicker">
        <label>Office</label>
        <select name="office_id">
          <?= office_options($offices, null) ?>
        </select>
      </div>
    <?php else: ?>
      <div id="officePicker"></div>
    <?php endif; ?>

    <div class="field">
      <label>Message</label>
      <textarea name="message" rows="3" maxlength="500" style="width:100%;" required></textarea>
    </div>

    <button type="submit" class="admin-btn">Send</button>
  </form>
</details>

<?php endif; ?>
