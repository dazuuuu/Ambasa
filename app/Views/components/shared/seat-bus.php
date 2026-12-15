<?php
/**
 * Vertical bus seat diagram (2 seats | aisle | 2 seats, door at the top),
 * shared by the public booking flow and the admin travel list. Status
 * colours are fixed and bright on purpose: this is read by many different
 * kinds of users (customers, office staff).
 *
 * @var array $layout          From App\Support\BusLayout::decode().
 * @var array $booked          Seat numbers already taken (paid).
 * @var array $reserved        Seat numbers held but not yet paid for — shown grey.
 * @var array $selected        Seat numbers currently selected (interactive mode).
 * @var bool  $interactive     Clickable seats (public booking) vs read-only (admin view).
 * @var string $legend         'top' or 'bottom'.
 */
$layout = $layout ?? ['rows' => 0, 'cols' => 0, 'seats' => []];
$booked = $booked ?? [];
$reserved = $reserved ?? [];
$selected = $selected ?? [];
$interactive = $interactive ?? false;
$legend = $legend ?? 'top';
$legendMarkup = '<span><i class="seatbus-dot seatbus-open"></i> Open</span>'
    . '<span><i class="seatbus-dot seatbus-booked"></i> Booked</span>'
    . '<span><i class="seatbus-dot seatbus-reserved"></i> Reserved</span>'
    . ($interactive ? '<span><i class="seatbus-dot seatbus-selected"></i> Selected</span>' : '');
?>
<div class="seatbus">
  <?php if ($legend === 'top'): ?>
    <div class="seatbus-legend"><?= $legendMarkup ?></div>
  <?php endif; ?>

  <div class="seatbus-body">
    <div class="seatbus-door">
      <span>Door</span>
    </div>

    <div class="seatbus-grid" style="grid-template-columns: repeat(<?= (int) $layout['cols'] ?>, 26px); grid-template-rows: repeat(<?= (int) $layout['rows'] ?>, 28px);">
      <?php foreach ($layout['seats'] as $seat):
        $num = $seat['number'];
        $isBooked = in_array($num, $booked, true);
        $isReserved = in_array($num, $reserved, true);
        $isTaken = $isBooked || $isReserved;
        $isSelected = in_array($num, $selected, true);
        $status = $isSelected ? 'seatbus-selected' : ($isBooked ? 'seatbus-booked' : ($isReserved ? 'seatbus-reserved' : 'seatbus-open'));
        $isVip = !empty($seat['vip']);
      ?>
        <button type="button"
                class="seatbus-seat <?= $status ?> <?= $isVip ? 'seatbus-vip' : '' ?> <?= $interactive ? 'js-seatbus-seat' : '' ?>"
                style="grid-column:<?= $seat['col'] + 1 ?>; grid-row:<?= $seat['row'] + 1 ?>;"
                data-seat="<?= $num ?>"
                <?= (!$interactive || $isTaken) ? 'disabled' : '' ?>>
          <span class="seatbus-seat-back"></span>
          <span class="seatbus-seat-label"><?= e($seat['label']) ?></span>
        </button>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if ($legend === 'bottom'): ?>
    <div class="seatbus-legend"><?= $legendMarkup ?></div>
  <?php endif; ?>
</div>
