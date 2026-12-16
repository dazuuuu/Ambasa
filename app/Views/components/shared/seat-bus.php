<?php
/**
 * Vertical bus seat diagram (2 seats | aisle | 2 seats, "Front" bar at the
 * top, row numbers down the left), shared by the public booking flow and
 * the admin travel list.
 *
 * @var array $layout          From App\Support\BusLayout::decode().
 * @var array $booked          Seat numbers already taken (paid).
 * @var array $reserved        Seat numbers held but not yet paid for — shown orange.
 * @var array $locked          Seat numbers office staff have blocked from sale.
 * @var array $selected        Seat numbers currently selected (interactive mode).
 * @var bool  $interactive     Clickable seats (public booking) vs read-only (admin view).
 * @var bool  $hideStaffSeat   Omit the front "STF" seat entirely (public/customer view).
 * @var string $legend         'top' or 'bottom'.
 */
$layout = $layout ?? ['rows' => 0, 'cols' => 0, 'seats' => []];
$booked = $booked ?? [];
$reserved = $reserved ?? [];
$locked = $locked ?? [];
$selected = $selected ?? [];
$interactive = $interactive ?? false;
$hideStaffSeat = $hideStaffSeat ?? false;
$legend = $legend ?? 'bottom';
$legendMarkup = '<span><i class="seatbus-dot seatbus-booked"></i> Already Booked</span>'
    . '<span><i class="seatbus-dot seatbus-reserved"></i> Reserved</span>'
    . ($interactive ? '<span><i class="seatbus-dot seatbus-selected"></i> Selected seat</span>' : '')
    . '<span><i class="seatbus-dot seatbus-locked"></i> Locked seat</span>'
    . '<span><i class="seatbus-dot seatbus-open"></i> Normal</span>';
$rowCount = (int) $layout['rows'];
?>
<div class="seatbus">
  <?php if ($legend === 'top'): ?>
    <div class="seatbus-legend"><?= $legendMarkup ?></div>
  <?php endif; ?>

  <?php $colTemplate = (int) $layout['cols'] === 5 ? '64px 64px 56px 64px 64px' : 'repeat(' . (int) $layout['cols'] . ', 64px)'; ?>
  <div class="seatbus-body">
    <div class="seatbus-withrows">
      <div class="seatbus-rownums" style="grid-template-rows: repeat(<?= $rowCount ?>, 32px);">
        <?php for ($r = 1; $r <= $rowCount; $r++): ?>
          <span style="grid-row:<?= $r ?>;"><?= $r ?></span>
        <?php endfor; ?>
      </div>

      <div class="seatbus-gridwrap">
        <div class="seatbus-front"><span>Front</span></div>

        <div class="seatbus-grid" style="grid-template-columns: <?= $colTemplate ?>; grid-template-rows: repeat(<?= $rowCount ?>, 32px);">
        <?php foreach ($layout['seats'] as $seat):
          $num = $seat['number'];
          $isStaff = !empty($seat['staff']);
          if ($isStaff && $hideStaffSeat) {
              continue;
          }
          $isBooked = in_array($num, $booked, true);
          $isReserved = in_array($num, $reserved, true);
          $isLocked = in_array($num, $locked, true);
          $isTaken = $isBooked || $isReserved || $isLocked;
          $isSelected = in_array($num, $selected, true);
          $status = $isStaff ? 'seatbus-staff' : ($isSelected ? 'seatbus-selected' : ($isBooked ? 'seatbus-booked' : ($isLocked ? 'seatbus-locked' : ($isReserved ? 'seatbus-reserved' : 'seatbus-open'))));
          $isVip = !empty($seat['vip']);
        ?>
          <button type="button"
                  class="seatbus-seat <?= $status ?> <?= $isVip ? 'seatbus-vip' : '' ?> <?= ($interactive && !$isStaff) ? 'js-seatbus-seat' : '' ?>"
                  style="grid-column:<?= $seat['col'] + 1 ?>; grid-row:<?= $seat['row'] + 1 ?>;"
                  data-seat="<?= $num ?>"
                  <?= ($isStaff || !$interactive || $isTaken) ? 'disabled' : '' ?>>
            <span class="seatbus-seat-label"><?= e($seat['label']) ?></span>
          </button>
        <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

  <?php if ($legend === 'bottom'): ?>
    <div style="margin-top:8px;">
      <p class="seatbus-legend-title">Seat type color representation</p>
      <div class="seatbus-legend"><?= $legendMarkup ?></div>
    </div>
  <?php endif; ?>
</div>
