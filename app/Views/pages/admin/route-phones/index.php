<?php
/** @var array $routes, array $phones, string $paybill, string $paybillAccount */
?>
<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title">Frontdesk Phone Numbers</div>
  <p style="color:var(--admin-text-soft); font-size:0.88rem; margin:4px 0 0;">
    Attach one or more phone numbers to a route. Once a customer books that route online and reaches
    payment, these numbers appear there as tap-to-call links so they can reach the office handling it.
  </p>
</div>

<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title">Online payment details (Lipa na M-Pesa)</div>
  <p style="color:var(--admin-text-soft); font-size:0.88rem; margin:4px 0 10px;">
    Shown on the online booking payment page for customers paying manually by Paybill, alongside the office phone numbers above.
  </p>
  <form method="post" action="/admin/route-phones/payment-settings" class="admin-row admin-row-2b" style="align-items:flex-end;">
    <?= csrf_field() ?>
    <label class="field">Paybill number
      <input type="text" name="paybill" value="<?= e($paybill) ?>" maxlength="20" placeholder="e.g. 4134087">
    </label>
    <label class="field">Account number / name to quote
      <input type="text" name="account" value="<?= e($paybillAccount) ?>" maxlength="60" placeholder="e.g. your name">
    </label>
    <button type="submit" class="admin-btn">Save</button>
  </form>
</div>

<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title">Add a number</div>
  <form method="post" action="/admin/route-phones" class="admin-row admin-row-2b" style="align-items:flex-end;">
    <?= csrf_field() ?>
    <label class="field">Route
      <select name="route_id" required>
        <option value="">Select a route…</option>
        <?php foreach ($routes as $route): ?>
          <option value="<?= (int) $route['id'] ?>"><?= e($route['origin']) ?> &rarr; <?= e($route['destination']) ?> (<?= e($route['office_name']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="field">Phone number
      <input type="tel" name="phone" required placeholder="07XXXXXXXX" data-local-mobile>
    </label>
    <label class="field">Label (optional)
      <input type="text" name="label" maxlength="100" placeholder="e.g. Frontdesk, Manager">
    </label>
    <button type="submit" class="admin-btn">+ Add number</button>
  </form>
</div>

<?php foreach ($routes as $route): $routeId = (int) $route['id']; $rows = $phones[$routeId] ?? []; ?>
  <div class="admin-card" style="margin-bottom:16px;">
    <div class="admin-card-title" style="margin:0;"><?= e($route['origin']) ?> &rarr; <?= e($route['destination']) ?>
      <span style="font-weight:400; font-size:0.8rem; color:var(--admin-text-soft);"> · <?= e($route['office_name']) ?></span>
    </div>
    <?php if (!$rows): ?>
      <p style="color:var(--admin-text-soft); font-size:0.85rem; margin-top:10px;">No numbers added yet.</p>
    <?php else: ?>
      <div style="margin-top:10px; display:flex; flex-direction:column; gap:8px;">
        <?php foreach ($rows as $row): ?>
          <div style="display:flex; justify-content:space-between; align-items:center; border-top:1px solid var(--admin-border); padding-top:8px;">
            <span style="font-size:0.9rem;"><?= e($row['phone']) ?><?= $row['label'] ? ' · '.e($row['label']) : '' ?></span>
            <form method="post" action="/admin/route-phones/<?= (int) $row['id'] ?>/delete" onsubmit="return confirm('Remove this phone number?');">
              <?= csrf_field() ?>
              <button type="submit" class="admin-logout" style="width:auto; padding:5px 10px; color:var(--admin-red, #d33);">Remove</button>
            </form>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
