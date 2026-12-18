<?php
/** @var array $offices */
$majorOffices = array_filter($offices, static fn ($office) => $office['is_major']);
?>
<div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:16px;">
  <div class="admin-card-title" style="margin:0;">Offices</div>
</div>

<div class="admin-card" id="mainLocations" style="flex:none">
  <div class="admin-card-title">Main locations</div>
  <p style="margin:10px 0 14px"><?= $towns ? e(implode(' · ', $towns)) : 'Add your first location to start creating offices.' ?></p>
  <form method="post" action="/admin/main-locations" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap">
    <?= csrf_field() ?>
    <div class="field" style="margin:0">
      <label for="newLocation">Town or city</label>
      <input id="newLocation" name="name" maxlength="100" required placeholder="e.g. Isiolo">
    </div>
    <button class="admin-btn" type="submit">Add main location</button>
  </form>
</div>

<div class="admin-card" style="margin-bottom:20px;flex:none;">
  <?php if (empty($offices)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No offices yet — add one below.</p>
  <?php else: ?>
    <?php if ($majorOffices): ?>
      <div class="office-locations">
        <strong>Major offices</strong>
        <?php foreach ($majorOffices as $office): ?>
          <a href="/admin/offices/<?= (int) $office['id'] ?>">
            <?php if (!empty($office['main_location'])): ?>
              <strong><?= e($office['main_location']) ?></strong> ·
            <?php endif; ?>
            <?= e($office['name']) ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <form class="office-actions" id="removeOffices" method="post" action="/admin/offices/bulk-delete">
      <?= csrf_field() ?>
      <button class="admin-btn" type="submit" disabled>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
          <path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7m4-7v7"/>
        </svg>
        <span>Delete selected (0)</span>
      </button>
      <small>Offices with linked records will be kept.</small>
    </form>
    <div style="overflow-x:auto;">
    <table class="admin-table">
      <thead>
        <tr>
          <th><input type="checkbox" id="allOffices" aria-label="Select all offices"></th><th>Office</th><th>Type</th><th>Main location</th><th>Street / landmark</th><th>Staff</th><th>Admins</th><th>Passengers</th><th>Collected</th><th>Expenses</th><th>Net</th><th></th>
        </tr>
      </thead>
      <tbody>
        <?php $lastTown=null; foreach ($offices as $o):
            $town=$o['main_location'] ?: 'Location not set';
            if ($town !== $lastTown): ?>
          <tr><th colspan="12" style="background:var(--admin-panel-alt);text-align:left"><?= e($town) ?></th></tr>
          <?php endif; $lastTown=$town; ?>
          <tr>
            <td><input form="removeOffices" type="checkbox" name="office_ids[]" aria-label="Select <?= e($o['name']) ?>" value="<?= (int)$o['id'] ?>"></td>
            <td><a href="/admin/offices/<?= (int) $o['id'] ?>"><?= e($o['name']) ?></a></td>
            <td><?= $o['is_major'] ? '<strong>Major</strong>' : '<span style="color:var(--admin-text-soft);">Small</span>' ?></td>
            <td><?= e($o['main_location'] ?: 'Not set') ?></td>
            <td><?= e($o['location'] ?: '—') ?></td>
            <td><?= (int) $o['staff_count'] ?></td>
            <td><?= (int) $o['admin_count'] ?></td>
            <td><?= (int) $o['passengers'] ?></td>
            <td>KES <?= money($o['collected']) ?></td>
            <td>KES <?= money($o['expenses']) ?></td>
            <td>KES <?= money($o['collected'] - $o['expenses']) ?></td>
            <td><a href="/admin/offices/<?= (int) $o['id'] ?>">View</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
</div>

<div class="admin-card" style="max-width:500px;">
  <div class="admin-card-title" style="margin-bottom:14px;">Add an Office</div>
  <form method="post" action="/admin/offices">
    <?= csrf_field() ?>
    <div class="admin-row admin-row-2b">
      <div class="field">
        <label>Name</label>
        <input type="text" name="name" placeholder="e.g. Mombasa Office" required>
      </div>
      <div class="field">
        <label for="town">Main location (town or city)</label>
        <?= component('admin/shared/location-select', ['towns'=>$towns, 'selected'=>'']) ?>
      </div>
      <div class="field">
        <label>Street / landmark</label>
        <input type="text" name="location" placeholder="e.g. Biashara Street">
      </div>
    </div>
    <div class="field" style="margin-bottom:16px;">
      <label><input type="checkbox" name="is_major" value="1"> Major office (a route origin/destination, e.g. Nairobi, Moyale)</label>
      <p style="color:var(--admin-text-soft); font-size:0.78rem; margin:4px 0 0;">Leave unchecked for a small office that's only a stop along a route.</p>
    </div>
    <button type="submit" class="admin-btn">Add Office</button>
  </form>
</div>

<script>
(() => {
  const form = document.getElementById('removeOffices');
  if (!form) return;
  const all = document.getElementById('allOffices');
  const boxes = [...document.querySelectorAll('[form="removeOffices"]')];
  const button = form.querySelector('button');
  function refresh() {
    const count = boxes.filter(box => box.checked).length;
    all.checked = count === boxes.length;
    all.indeterminate = count > 0 && !all.checked;
    button.disabled = !count;
    button.querySelector('span').textContent = 'Delete selected (' + count + ')';
  }
  all.onchange = () => { boxes.forEach(box => box.checked = all.checked); refresh(); };
  boxes.forEach(box => box.onchange = refresh);
  form.onsubmit = () => confirm('Permanently delete unused offices from the ' + boxes.filter(box => box.checked).length + ' selected? Offices with linked records will be kept.');
  refresh();
})();
</script>
