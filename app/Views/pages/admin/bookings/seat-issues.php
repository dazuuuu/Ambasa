<?php /** @var array $problems */ ?>
<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title" style="margin:0 0 6px;">Seat Issues</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:0 0 16px;">
    Passengers listed here don't actually hold a real seat right now — usually because a trip's bus was swapped
    while they were already booked. For each one, either give them a real seat, or remove them from the trip.
    Removing never deletes their booking — their name, phone, receipt and payment stay on file permanently; the
    booking is just marked removed instead of active.
  </p>

  <?php if (!empty($_GET['fixed'])): ?>
    <p style="background:#e6f7ee; color:var(--admin-green); padding:10px 14px; border-radius:8px; font-weight:600; margin:0 0 16px;">Seat assigned.</p>
  <?php endif; ?>
  <?php if (!empty($_GET['removed'])): ?>
    <p style="background:#fde8e8; color:#8a1f1f; padding:10px 14px; border-radius:8px; font-weight:600; margin:0 0 16px;">Passenger removed from the trip. Their record is kept on file.</p>
  <?php endif; ?>

  <?php if (!$problems): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No seat problems right now — everyone booked holds a real, unique seat.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table class="admin-table">
        <thead><tr><th>Passenger</th><th>Phone</th><th>Receipt</th><th>Trip</th><th>Current seat</th><th>Problem</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($problems as $p): ?>
            <tr>
              <td><?= e($p['passenger_name']) ?></td>
              <td><?= e($p['phone'] ?: '—') ?></td>
              <td><?= e($p['receipt_number'] ?: '—') ?></td>
              <td><?= e($p['trip_label']) ?></td>
              <td><?= e($p['seat_label'] ?: $p['seat_number']) ?></td>
              <td>
                <span style="color:<?= $p['reason'] === 'conflict' ? '#8a1f1f' : ($p['reason'] === 'relabeled' ? '#2158ba' : '#b96a28') ?>; font-weight:600;">
                  <?= match ($p['reason']) { 'conflict' => 'Seat conflict', 'relabeled' => 'Seat label outdated', default => 'No real seat' } ?>
                </span>
                <div style="font-size:0.76rem; color:var(--admin-text-soft); max-width:260px;"><?= e($p['explanation']) ?></div>
              </td>
              <td style="white-space:nowrap;">
                <?php if ($p['reason'] === 'relabeled'): ?>
                  <form method="post" action="/admin/seat-issues/<?= (int) $p['id'] ?>/assign" style="display:inline-block; margin-right:6px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="seat_number" value="<?= (int) $p['seat_number'] ?>">
                    <button type="submit" class="admin-btn" style="width:auto; padding:6px 12px; font-size:0.78rem;">Fix label</button>
                  </form>
                <?php else: ?>
                <details style="display:inline-block; margin-right:6px;">
                  <summary class="admin-btn" style="display:inline-block; width:auto; padding:6px 12px; font-size:0.78rem; cursor:pointer;">Give a seat</summary>
                  <form method="post" action="/admin/seat-issues/<?= (int) $p['id'] ?>/assign"
                        style="margin-top:8px; display:flex; gap:6px; align-items:center;"
                        onsubmit="return confirm('Give <?= e($p['passenger_name']) ?> this seat?');">
                    <?= csrf_field() ?>
                    <input type="number" name="seat_number" placeholder="Seat number" required min="1"
                           style="width:120px; padding:6px 8px; border:1px solid var(--admin-border); border-radius:4px;">
                    <button type="submit" class="admin-btn" style="width:auto; padding:6px 12px; font-size:0.78rem;">Assign</button>
                  </form>
                  <p style="font-size:0.72rem; color:var(--admin-text-soft); margin:6px 0 0; max-width:220px;">
                    Use the bus's internal seat number (not the letter) — check Switch Seat or Travel List for this trip to see which numbers are free.
                  </p>
                </details>
                <?php endif; ?>
                <details style="display:inline-block;">
                  <summary class="admin-logout" style="display:inline-block; width:auto; padding:6px 12px; font-size:0.78rem; cursor:pointer; color:var(--admin-pink); border-color:var(--admin-pink);">Remove</summary>
                  <form method="post" action="/admin/seat-issues/<?= (int) $p['id'] ?>/remove"
                        style="margin-top:8px; display:flex; gap:6px; align-items:center;"
                        onsubmit="return confirm('Remove <?= e($p['passenger_name']) ?> from this trip? Their booking record is kept, just marked removed.');">
                    <?= csrf_field() ?>
                    <input type="text" name="reason" placeholder="Reason (optional)" maxlength="255"
                           style="width:160px; padding:6px 8px; border:1px solid var(--admin-border); border-radius:4px;">
                    <button type="submit" class="admin-logout" style="width:auto; padding:6px 12px; font-size:0.78rem; color:var(--admin-pink); border-color:var(--admin-pink);">Confirm remove</button>
                  </form>
                </details>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr><th colspan="7" style="text-align:right;">Total issues: <?= count($problems) ?></th></tr>
        </tfoot>
      </table>
    </div>
  <?php endif; ?>
</div>
