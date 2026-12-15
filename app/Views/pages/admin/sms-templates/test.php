<?php
/** @var array $templates, bool $configured, array|null $result */
?>
<div class="admin-card" style="margin-bottom:20px; max-width:640px;">
  <div class="admin-card-title" style="margin-bottom:10px;">Test SMS</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:0;">
    Send a real text to any phone number using the live gateway, to confirm SMS is actually working — or to try out
    how a template reads before relying on it. Pick a template to load its wording below, edit the placeholders by
    hand (e.g. replace <code>{name}</code> with a real name), then send.
  </p>
  <a href="/admin/sms-templates" style="font-size:0.8rem;">&larr; Back to templates</a>
</div>

<?php if (!$configured): ?>
  <div class="admin-card" style="margin-bottom:20px; max-width:640px; border-color:var(--admin-pink, #d33);">
    <strong style="color:var(--admin-pink, #d33);">SMS gateway not configured.</strong> No message will actually be
    sent until the API key and sender name are set — it will just be logged. Go ahead and test anyway if you want to
    confirm the logging, but delivery will fail.
  </div>
<?php endif; ?>

<?php if ($result): ?>
  <div class="admin-card" style="margin-bottom:20px; max-width:640px; border-color:<?= $result['ok'] ? 'var(--admin-green)' : 'var(--admin-pink, #d33)' ?>;">
    <?php if ($result['ok']): ?>
      <strong style="color:var(--admin-green);">Sent successfully to <?= e($result['phone']) ?>.</strong> Check that phone for the message.
    <?php else: ?>
      <strong style="color:var(--admin-pink, #d33);">Send failed</strong> for <?= e($result['phone']) ?>.
      <?= $result['configured'] ? 'The gateway rejected it — check the sender name is approved and the wallet has balance.' : 'The SMS gateway is not configured yet.' ?>
    <?php endif; ?>
  </div>
<?php endif; ?>

<div class="admin-card" style="max-width:640px;">
  <form method="post" action="/admin/sms-templates/test">
    <?= csrf_field() ?>

    <div class="field" style="margin-bottom:14px;">
      <label>Load a template (optional)</label>
      <select id="templateSelect">
        <option value="">— Write a custom message —</option>
        <?php foreach ($templates as $t): ?>
          <option value="<?= e($t['body']) ?>"><?= e($t['label']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="field" style="margin-bottom:14px;">
      <label>Phone number</label>
      <input type="text" name="phone" placeholder="07XXXXXXXX or 2547XXXXXXXX" required autocomplete="off">
    </div>

    <div class="field" style="margin-bottom:14px;">
      <label>Message</label>
      <textarea name="message" id="messageBox" rows="4" required style="width:100%; font-family:inherit; font-size:0.85rem; padding:10px; border-radius:8px; background:#11131d; color:#f0f1f7; border:1px solid var(--admin-border, #2a2d3d);">Test message from Ambasa Liner admin.</textarea>
    </div>

    <button type="submit" class="admin-btn">Send Test SMS</button>
  </form>
</div>

<script>
document.getElementById('templateSelect').addEventListener('change', function () {
  if (this.value) {
    document.getElementById('messageBox').value = this.value;
  }
});
</script>
