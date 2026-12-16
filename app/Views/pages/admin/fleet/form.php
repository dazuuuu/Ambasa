<?php
/** @var array|null $bus, array $errors, array $old, array $drivers, array $crew */
$isEdit = $bus !== null;
$staffName = fn (array $s) => trim($s['first_name'] . ' ' . ($s['last_name'] ?? ''));
$selectedDriver = (int) ($old['driver_staff_id'] ?? $bus['driver_staff_id'] ?? 0);
$selectedCrew = (int) ($old['crew_staff_id'] ?? $bus['crew_staff_id'] ?? 0);
// With no custom layout saved, the bus still uses the real auto-generated
// default (STF seat, paired A/B rows, 5-across back bench) for booking — so
// pre-fill the builder with that exact layout instead of an unrelated seed,
// otherwise this page looked empty/wrong next to what's actually booked.
$existingLayout = $isEdit && $bus['seat_layout']
    ? json_decode($bus['seat_layout'], true)
    : ($isEdit ? \App\Support\BusLayout::generateDefault((int) $bus['total_seats']) : null);
?>
<div class="admin-card">
  <div class="admin-card-title"><?= $isEdit ? 'Edit Bus' : 'Add Bus' ?></div>

  <?php if (!empty($errors)): ?>
    <div class="admin-error" style="margin-bottom:16px;">
      <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="post" action="<?= $isEdit ? '/admin/fleet/' . (int) $bus['id'] : '/admin/fleet' ?>" id="busForm">
    <?= csrf_field() ?>

    <div class="admin-row admin-row-2b">
      <div class="field">
        <label>Bus name</label>
        <input type="text" name="name" value="<?= e($old['name'] ?? $bus['name'] ?? '') ?>" placeholder="e.g. Ambasa Liner — Scania Touring" required>
      </div>
      <div class="field">
        <label>Plate number</label>
        <input type="text" name="plate_number" value="<?= e($old['plate_number'] ?? $bus['plate_number'] ?? '') ?>" placeholder="e.g. KDB 221X" required>
      </div>
    </div>

    <div class="admin-row admin-row-2b">
      <div class="field">
        <label>Driver (real staff only)</label>
        <select name="driver_staff_id">
          <option value="">— None assigned —</option>
          <?php foreach ($drivers as $d): ?>
            <option value="<?= (int) $d['id'] ?>" <?= $selectedDriver === (int) $d['id'] ? 'selected' : '' ?>><?= e($staffName($d)) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (empty($drivers)): ?>
          <p style="color:var(--admin-text-soft); font-size:0.78rem; margin:4px 0 0;">No active drivers yet — <a href="/admin/staff/create">add one on the Staff page</a> first.</p>
        <?php endif; ?>
      </div>
      <div class="field">
        <label>Co-driver / crew (optional, real staff only)</label>
        <select name="crew_staff_id">
          <option value="">— None assigned —</option>
          <?php foreach ($crew as $c): ?>
            <option value="<?= (int) $c['id'] ?>" <?= $selectedCrew === (int) $c['id'] ? 'selected' : '' ?>><?= e($staffName($c)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <hr style="border:none; border-top:1px solid var(--admin-border); margin:22px 0;">

    <div class="admin-card-title" style="margin-bottom:10px;">Seat Labeller</div>
    <p style="color:var(--admin-text-soft); font-size:0.84rem; margin:0 0 16px;">
      Pick the grid size, click a square to toggle it between a seat and an aisle gap, then choose how seats
      should be labelled — or type your own label on each seat in Custom mode.
    </p>

    <div class="admin-row admin-row-3" style="align-items:end;">
      <div class="field">
        <label>Rows</label>
        <input type="number" min="1" max="20" id="slRows" value="11">
      </div>
      <div class="field">
        <label>Columns</label>
        <input type="number" min="1" max="20" id="slCols" value="5">
      </div>
      <div class="field">
        <button type="button" class="admin-btn" id="slBuildGrid" style="width:100%;">Build Grid</button>
      </div>
    </div>
    <p style="color:var(--admin-text-soft); font-size:0.78rem; margin:-6px 0 14px;">
      Standard coach layout is 2 seats, an aisle, then 2 more seats per row — the default 5 columns
      leave column 3 as the aisle. Click column 3 squares to keep them as the gap.
    </p>

    <div class="admin-row admin-row-2b" style="margin-bottom:14px;">
      <div class="field">
        <label>Labelling mode</label>
        <select id="slMode">
          <option value="numbers">Numbers only (1, 2, 3…)</option>
          <option value="letters">Letters only (A, B, C…)</option>
          <option value="mixed">Mixed (row letter + column number, e.g. A1)</option>
          <option value="custom">Custom (type each label yourself)</option>
          <option value="vip">Toggle VIP (click a seat to mark/unmark it VIP)</option>
        </select>
      </div>
      <div class="field">
        <button type="button" class="admin-btn" id="slApplyLabels" style="width:100%;">Apply Labels</button>
      </div>
    </div>

    <p style="color:var(--admin-text-soft); font-size:0.8rem; margin:0 0 10px;">
      Click a square to toggle seat / aisle. In Custom mode, click a seat to edit its label. In VIP mode,
      click a seat to mark or unmark it VIP — leave none marked if every seat is the same price.
    </p>

    <div id="slGridWrap" style="overflow-x:auto; padding:16px; border:2px dashed var(--admin-border); border-radius:14px; margin-bottom:10px;">
      <div id="slGrid" style="display:inline-grid; gap:6px;"></div>
    </div>
    <p id="slCount" style="font-size:0.82rem; color:var(--admin-text-soft); margin:0 0 20px;">0 seats</p>

    <input type="hidden" name="seat_layout_json" id="slJson">
    <button type="submit" class="admin-btn"><?= $isEdit ? 'Save Changes' : 'Create Bus' ?></button>
  </form>
</div>

<script>
(function () {
  const rowsInput = document.getElementById('slRows');
  const colsInput = document.getElementById('slCols');
  const gridEl = document.getElementById('slGrid');
  const countEl = document.getElementById('slCount');
  const modeEl = document.getElementById('slMode');
  const jsonInput = document.getElementById('slJson');
  const form = document.getElementById('busForm');

  // cells[row][col] = { active: bool, label: string, vip: bool }
  let cells = [];

  function buildGrid(rows, cols, seed) {
    cells = [];
    for (let r = 0; r < rows; r++) {
      const rowArr = [];
      for (let c = 0; c < cols; c++) {
        const found = seed ? seed.find((s) => s.row === r && s.col === c) : null;
        rowArr.push(found ? { active: true, label: String(found.label), vip: !!found.vip } : { active: false, label: '', vip: false });
      }
      cells.push(rowArr);
    }
    render();
  }

  function render() {
    gridEl.style.gridTemplateColumns = 'repeat(' + cells[0].length + ', 46px)';
    gridEl.innerHTML = '';
    let seatCount = 0;

    cells.forEach((row, r) => {
      row.forEach((cell, c) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.style.width = '46px';
        btn.style.height = '46px';
        btn.style.borderRadius = '8px';
        btn.style.border = cell.vip ? '3px solid #f59e0b' : 'none';
        btn.style.fontWeight = '800';
        btn.style.fontSize = '0.78rem';
        btn.style.cursor = 'pointer';

        if (cell.active) {
          seatCount++;
          btn.style.background = '#22c55e';
          btn.style.color = '#fff';
          btn.textContent = cell.label || '?';
          btn.addEventListener('click', () => {
            if (modeEl.value === 'custom') {
              const next = prompt('Label for this seat:', cell.label || '');
              if (next !== null && next.trim() !== '') {
                cell.label = next.trim();
                render();
              }
            } else if (modeEl.value === 'vip') {
              cell.vip = !cell.vip;
              render();
            } else {
              cell.active = false;
              render();
            }
          });
        } else {
          btn.style.background = '#e9ecf3';
          btn.style.color = '#8b90a8';
          btn.textContent = '';
          btn.addEventListener('click', () => {
            cell.active = true;
            render();
          });
        }

        gridEl.appendChild(btn);
      });
    });

    countEl.textContent = seatCount + ' seat' + (seatCount === 1 ? '' : 's');
  }

  function applyLabels() {
    const mode = modeEl.value;
    let n = 0;
    cells.forEach((row, r) => {
      row.forEach((cell, c) => {
        if (!cell.active) return;
        n++;
        if (mode === 'numbers') {
          cell.label = String(n);
        } else if (mode === 'letters') {
          cell.label = numToLetters(n);
        } else if (mode === 'mixed') {
          cell.label = (r + 1) + numToLetters(c + 1);
        }
        // 'custom' and 'vip' modes leave existing labels untouched
      });
    });
    render();
  }

  function numToLetters(n) {
    let s = '';
    while (n > 0) {
      const rem = (n - 1) % 26;
      s = String.fromCharCode(65 + rem) + s;
      n = Math.floor((n - 1) / 26);
    }
    return s;
  }

  document.getElementById('slBuildGrid').addEventListener('click', () => {
    const rows = Math.max(1, Math.min(20, parseInt(rowsInput.value, 10) || 2));
    const cols = Math.max(1, Math.min(20, parseInt(colsInput.value, 10) || 1));
    buildGrid(rows, cols, null);
  });

  document.getElementById('slApplyLabels').addEventListener('click', applyLabels);

  form.addEventListener('submit', (e) => {
    const seats = [];
    cells.forEach((row, r) => {
      row.forEach((cell, c) => {
        if (cell.active) {
          seats.push({ row: r, col: c, label: cell.label || String(seats.length + 1), vip: !!cell.vip });
        }
      });
    });

    if (!seats.length) {
      e.preventDefault();
      alert('Build the seat layout before saving: pick a grid size and click squares to mark seats.');
      return;
    }

    jsonInput.value = JSON.stringify({ rows: cells.length, cols: cells[0].length, seats: seats });
  });

  <?php if ($existingLayout): ?>
  rowsInput.value = <?= (int) ($existingLayout['rows'] ?? 11) ?>;
  colsInput.value = <?= (int) ($existingLayout['cols'] ?? 5) ?>;
  buildGrid(<?= (int) ($existingLayout['rows'] ?? 11) ?>, <?= (int) ($existingLayout['cols'] ?? 5) ?>, <?= json_encode($existingLayout['seats'] ?? []) ?>);
  <?php else: ?>
  buildGrid(11, 5, (function () {
    const seed = [];
    let n = 0;
    for (let r = 0; r < 11 && n < 45; r++) {
      [0, 1, 3, 4].forEach((c) => {
        if (n < 45) { n++; seed.push({ row: r, col: c, label: String(n), vip: false }); }
      });
    }
    return seed;
  })());
  <?php endif; ?>
})();
</script>
