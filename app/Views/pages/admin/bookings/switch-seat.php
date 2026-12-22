<?php
/** @var array $trips, int $fromTripId, int $toTripId, array|null $fromMap, array|null $toMap */
$sameTrip = $fromTripId === $toTripId;
$tripLabel = function (array $t): string {
    return date('d M Y', strtotime($t['travel_date'])) . ' ' . date('H:i', strtotime($t['departure_time']))
        . ' · ' . $t['origin'] . ' → ' . $t['destination'];
};

// Renders one bus diagram (same shape/CSS as every other seat map in the
// app), but tall enough to show the passenger's name right on the seat,
// draggable when that seat can be moved.
$renderBus = function (array $map, bool $allowDrag) {
    $rows = max(1, $map['rows']);
    $cols = max(1, $map['cols']);
    ?>
    <div class="seatbus switchseat-grid">
      <div class="seatbus-body">
        <div class="seatbus-withrows">
          <div class="seatbus-rownums" style="grid-template-rows: repeat(<?= $rows ?>, 54px);">
            <?php for ($r = 1; $r <= $rows; $r++): ?>
              <span style="grid-row:<?= $r ?>;"><?= $r ?></span>
            <?php endfor; ?>
          </div>
          <div class="seatbus-gridwrap">
            <div class="seatbus-front"><span>Front</span></div>
            <div class="seatbus-grid" style="grid-template-columns: repeat(<?= $cols ?>, minmax(60px, 1fr)); grid-template-rows: repeat(<?= $rows ?>, 54px);">
              <?php foreach ($map['seats'] as $seat): ?>
                <?php
                  $occ = $seat['occupant'];
                  $isStaff = $seat['staff'];
                  $canDrag = $allowDrag && $occ && $occ['movable'];
                  $isDropTarget = !$isStaff && !$occ;
                  $status = $isStaff ? 'seatbus-staff' : ($occ ? ($occ['movable'] ? 'seatbus-reserved' : 'seatbus-booked') : 'seatbus-open');
                  $title = $isStaff ? 'Staff only' : ($occ ? $occ['name'].($occ['phone'] ? ' · '.$occ['phone'] : '').($occ['receipt'] ? ' · '.$occ['receipt'] : '') : 'Empty — drop here');
                ?>
                <div class="seatbus-seat <?= $status ?> <?= $seat['vip'] ? 'seatbus-vip' : '' ?> <?= $canDrag ? 'switchseat-movable' : '' ?> <?= $isDropTarget ? 'switchseat-droptarget' : '' ?>"
                     style="grid-column:<?= $seat['col'] + 1 ?>; grid-row:<?= $seat['row'] + 1 ?>;"
                     title="<?= e($title) ?>"
                     <?= $canDrag ? 'draggable="true" data-passenger-id="'.(int)$occ['id'].'" data-passenger-name="'.e($occ['name']).'"' : '' ?>
                     <?= $isDropTarget ? 'data-drop-target="1"' : '' ?>
                     data-seat-number="<?= $seat['number'] ?>"
                     data-trip-id="<?= (int) $map['trip']['id'] ?>">
                  <span class="seatbus-seat-label"><?= e($seat['label']) ?></span>
                  <?php if ($occ): ?><span class="switchseat-name"><?= e($occ['name']) ?></span><?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>
      <div class="seatbus-legend" style="margin-top:10px;">
        <span><i class="seatbus-dot seatbus-reserved"></i> Movable passenger (drag)</span>
        <span><i class="seatbus-dot seatbus-booked"></i> Boarded / unpaid — locked</span>
        <span><i class="seatbus-dot seatbus-open"></i> Empty — drop here</span>
      </div>
    </div>
    <?php
};
?>
<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title" style="margin:0 0 6px;">Switch Seat</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:0 0 16px;">
    Drag a passenger's name off their seat and drop it on an empty one to move them — on the same trip, or onto a
    different trip entirely (a different date, time or destination). The change updates the booking, the reports,
    and the conductor's passenger list immediately.
  </p>

  <?php if (!empty($_GET['switched'])): ?>
    <p style="background:#e6f7ee; color:var(--admin-green); padding:10px 14px; border-radius:8px; font-weight:600; margin:0 0 16px;">
      Seat switched successfully.
    </p>
  <?php endif; ?>

  <form method="get" action="/admin/switch-seat" style="display:flex; gap:16px; flex-wrap:wrap; align-items:flex-end; margin-bottom:6px;">
    <div class="field" style="min-width:260px;">
      <label>From trip (drag passengers off here)</label>
      <select name="from_trip" onchange="this.form.submit()">
        <?php foreach ($trips as $t): ?>
          <option value="<?= (int) $t['id'] ?>" <?= (int) $t['id'] === $fromTripId ? 'selected' : '' ?>><?= e($tripLabel($t)) ?></option>
        <?php endforeach; ?>
      </select>
      <input type="hidden" name="to_trip" value="<?= $toTripId ?>">
    </div>
    <div class="field" style="min-width:260px;">
      <label>To trip (drop them here)</label>
      <select name="to_trip" onchange="this.form.submit()">
        <?php foreach ($trips as $t): ?>
          <option value="<?= (int) $t['id'] ?>" <?= (int) $t['id'] === $toTripId ? 'selected' : '' ?>><?= e($tripLabel($t)) ?><?= (int) $t['id'] === $fromTripId ? ' (same as From — one bus)' : '' ?></option>
        <?php endforeach; ?>
      </select>
      <input type="hidden" name="from_trip" value="<?= $fromTripId ?>">
    </div>
  </form>
</div>

<?php if (!$fromMap): ?>
  <div class="admin-card"><p style="color:var(--admin-text-soft);">Could not load that trip's bus layout.</p></div>
<?php else: ?>

<div style="display:flex; gap:20px; flex-wrap:wrap; align-items:flex-start;">
  <div class="admin-card" style="flex:1; min-width:340px;">
    <div class="admin-card-title" style="margin:0 0 10px;"><?= e($tripLabel($fromMap['trip'])) ?><?= $sameTrip ? ' (drag within this bus to swap seats)' : '' ?></div>
    <?php $renderBus($fromMap, true); ?>
  </div>

  <?php if (!$sameTrip): ?>
  <div class="admin-card" style="flex:1; min-width:340px;">
    <div class="admin-card-title" style="margin:0 0 10px;"><?= $toMap ? e($tripLabel($toMap['trip'])) : 'To trip' ?></div>
    <?php if (!$toMap): ?>
      <p style="color:var(--admin-text-soft);">Could not load that trip's bus layout.</p>
    <?php else: ?>
      <?php $renderBus($toMap, false); ?>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<?php endif; ?>

<form id="switchSeatForm" method="post" style="display:none;">
  <?= csrf_field() ?>
  <input type="hidden" name="to_trip_id" id="switchSeatToTrip">
  <input type="hidden" name="from_trip_id" id="switchSeatFromTrip" value="<?= $fromTripId ?>">
  <input type="hidden" name="seat_number" id="switchSeatNumber">
</form>

<script>
(function () {
  var dragged = null;
  document.querySelectorAll('.seatbus-seat[draggable="true"]').forEach(function (el) {
    el.addEventListener('dragstart', function () {
      dragged = el;
      el.classList.add('switchseat-dragging');
    });
    el.addEventListener('dragend', function () {
      el.classList.remove('switchseat-dragging');
    });
  });
  document.querySelectorAll('.seatbus-seat[data-drop-target="1"]').forEach(function (el) {
    el.addEventListener('dragover', function (e) { e.preventDefault(); });
    el.addEventListener('drop', function (e) {
      e.preventDefault();
      if (!dragged) return;
      var name = dragged.getAttribute('data-passenger-name');
      var passengerId = dragged.getAttribute('data-passenger-id');
      var toTrip = el.getAttribute('data-trip-id');
      var seatNumber = el.getAttribute('data-seat-number');
      var seatLabel = el.querySelector('.seatbus-seat-label') ? el.querySelector('.seatbus-seat-label').textContent : seatNumber;
      if (!confirm('Move ' + name + ' to seat ' + seatLabel + '?')) { dragged = null; return; }
      var form = document.getElementById('switchSeatForm');
      form.action = '/admin/switch-seat/' + passengerId;
      document.getElementById('switchSeatToTrip').value = toTrip;
      document.getElementById('switchSeatNumber').value = seatNumber;
      form.submit();
    });
  });
})();
</script>
