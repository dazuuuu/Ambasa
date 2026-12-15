<?php
/** @var array $offices, int $sent */
?>
<div class="admin-card" style="margin-bottom:20px; max-width:640px;">
  <div class="admin-card-title" style="margin-bottom:10px;">Send Office Notice / Promotion</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:0;">
    Sends a text to every customer who has ever booked a ticket or sent/received a parcel with us. Use this for
    things like an office being closed for a day, or a seasonal offer.
  </p>
  <a href="/admin/sms-templates" style="font-size:0.8rem;">&larr; Back to templates</a>
</div>

<?php if ($sent > 0): ?>
  <div class="admin-card" style="margin-bottom:20px; max-width:640px; border-color:var(--admin-green);">
    <strong style="color:var(--admin-green);">Sent to <?= (int) $sent ?> customer<?= $sent === 1 ? '' : 's' ?>.</strong>
  </div>
<?php endif; ?>

<div class="admin-card" style="max-width:640px;">
  <form method="post" action="/admin/sms-templates/broadcast" id="broadcastForm" onsubmit="return confirm('This sends a text to every known customer. Are you sure?');">
    <?= csrf_field() ?>

    <div class="field" style="margin-bottom:14px;">
      <label>Type</label>
      <select name="kind" id="kindSelect">
        <option value="office_closed">Office closed notice</option>
        <option value="promotion">Offer / Promotion</option>
      </select>
    </div>

    <div id="officeClosedFields">
      <div class="field" style="margin-bottom:14px;">
        <label>Office</label>
        <select name="office_id">
          <?php foreach ($offices as $o): ?>
            <option value="<?= (int) $o['id'] ?>"><?= e($o['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field" style="margin-bottom:14px;">
        <label>Date closed</label>
        <input type="text" name="date" placeholder="e.g. Friday 12 December" autocomplete="off">
      </div>
    </div>

    <div id="promotionFields" style="display:none;">
      <div class="field" style="margin-bottom:14px;">
        <label>Offer text</label>
        <textarea name="offer_text" rows="3" placeholder="e.g. Travel Nairobi-Moyale this weekend for KES 1,200 only!" style="width:100%; font-family:inherit; font-size:0.85rem; padding:10px; border-radius:8px; background:#11131d; color:#f0f1f7; border:1px solid var(--admin-border, #2a2d3d);"></textarea>
      </div>
    </div>

    <button type="submit" class="admin-btn">Send to all customers</button>
  </form>
</div>

<script>
document.getElementById('kindSelect').addEventListener('change', function () {
  var isClosed = this.value === 'office_closed';
  document.getElementById('officeClosedFields').style.display = isClosed ? '' : 'none';
  document.getElementById('promotionFields').style.display = isClosed ? 'none' : '';
});
</script>
