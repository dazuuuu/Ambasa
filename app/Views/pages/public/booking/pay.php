<?php
/** @var array $passengers, float $total, string $token, string $phone, string|null $error,
    array $routePhones, string $paybill, bool $awaitingApproval */
$routePhones = $routePhones ?? [];
$paybill = $paybill ?? '';
$awaitingApproval = $awaitingApproval ?? false;
$accountName = $passengers[0]['passenger_name'] ?? '';
$accountNameUpper = mb_strtoupper(trim($accountName));
?>
<div class="bk-seatpage">
  <div class="bk-seatcard bk-seatcard-solo">
    <div class="bk-seatcard-main">
      <div class="section-head" style="margin-bottom:10px;">
        <span class="eyebrow">Step 3 of 3</span>
        <h2 style="margin:4px 0;">Payment</h2>
        <p style="margin:0;">
          <?= $awaitingApproval
            ? 'Your payment is being confirmed by the office — you will get an SMS the moment your ticket is approved.'
            : 'Pay via Lipa na M-Pesa below, then tap "I\'ve paid" — the office will confirm and your ticket will be sent by SMS.' ?>
        </p>
      </div>

      <div class="bk-summary" style="margin:14px 0 16px;">
        <?php foreach ($passengers as $p): ?>
          <div class="bk-summary-row">
            <span><?= e($p['passenger_name']) ?> &middot; Seat <?= e($p['seat_label'] ?? $p['seat_number']) ?></span>
            <span>KES <?= money($p['amount']) ?></span>
          </div>
        <?php endforeach; ?>
        <div class="bk-summary-row bk-summary-total">
          <span>Total</span>
          <span>KES <?= money($total) ?></span>
        </div>
      </div>

      <?php if ($awaitingApproval): ?>
        <div class="bk-note" style="text-align:center;">
          <p style="margin:0 0 8px;"><strong>Awaiting office approval.</strong> Quote receipt
            <strong><?= e($passengers[0]['receipt_number']) ?></strong> if you call to confirm.</p>
        </div>
        <?php if ($routePhones): ?>
          <div style="text-align:center; margin-top:10px;">
            <?php foreach ($routePhones as $rp): ?>
              <a href="tel:<?= e(preg_replace('/\s+/', '', $rp['phone'])) ?>" class="btn btn-outline-dark" style="margin:4px 6px; display:inline-block;">
                &#128222; <?= e($rp['phone']) ?><?= $rp['label'] ? ' · '.e($rp['label']) : '' ?>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      <?php else: ?>

        <?php if ($paybill !== ''): ?>
          <div style="text-align:center; margin-bottom:16px;">
            <img src="/assets/img/lipa-na-mpesa.png?v=<?= asset_version('img/lipa-na-mpesa.png') ?>" alt="Lipa na M-Pesa" style="max-width:320px; width:100%; border-radius:10px; border:1px solid var(--color-border);">
          </div>
          <div style="display:flex; gap:14px; flex-wrap:wrap; margin-bottom:16px;">
            <div class="bk-summary" style="flex:1 1 220px; margin:0;">
              <div class="bk-summary-row">
                <span>Paybill number</span>
                <strong style="display:flex; align-items:center; gap:8px;">
                  <?= e($paybill) ?>
                  <button type="button" class="bk-copy-btn" data-copy="<?= e($paybill) ?>" aria-label="Copy paybill number" style="border:1px solid var(--color-border); background:#fff; border-radius:6px; padding:2px 8px; font-size:0.72rem; cursor:pointer; text-transform:none;">Copy</button>
                </strong>
              </div>
              <div class="bk-summary-row">
                <span>Account number</span>
                <strong style="display:flex; align-items:center; gap:8px; white-space:nowrap;">
                  <?= e($accountNameUpper) ?>
                  <button type="button" class="bk-copy-btn" data-copy="<?= e($accountNameUpper) ?>" aria-label="Copy account number" style="border:1px solid var(--color-border); background:#fff; border-radius:6px; padding:2px 8px; font-size:0.72rem; cursor:pointer; text-transform:none;">Copy</button>
                </strong>
              </div>
            </div>
            <?php if ($routePhones): ?>
              <div class="bk-summary" style="flex:1 1 220px; margin:0; text-align:center;">
                <p style="margin:0 0 8px; font-size:0.85rem;">After making payment, kindly call this number to confirm your booking:</p>
                <?php foreach ($routePhones as $rp): ?>
                  <a href="tel:<?= e(preg_replace('/\s+/', '', $rp['phone'])) ?>" class="btn btn-outline-dark" style="margin:4px; display:inline-block;">
                    &#128222; <?= e($rp['phone']) ?><?= $rp['label'] ? ' · '.e($rp['label']) : '' ?>
                  </a>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
          <form method="post" action="/book/pay/<?= e($token) ?>/manual">
            <button type="submit" class="btn btn-accent btn-block">I've paid via Paybill</button>
          </form>
        <?php else: ?>
          <div class="bk-error">Online payment isn't set up yet — please contact the office below to complete your booking.</div>
          <?php if ($routePhones): ?>
            <div class="bk-note" style="margin-top:18px; text-align:center;">
              <?php foreach ($routePhones as $rp): ?>
                <a href="tel:<?= e(preg_replace('/\s+/', '', $rp['phone'])) ?>" class="btn btn-outline-dark" style="margin:4px 6px; display:inline-block;">
                  &#128222; <?= e($rp['phone']) ?><?= $rp['label'] ? ' · '.e($rp['label']) : '' ?>
                </a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
</div>
<script>
document.querySelectorAll('.bk-copy-btn').forEach(function (btn) {
  btn.addEventListener('click', function () {
    navigator.clipboard.writeText(btn.dataset.copy).then(function () {
      var original = btn.textContent;
      btn.textContent = 'Copied';
      setTimeout(function () { btn.textContent = original; }, 1500);
    });
  });
});
</script>
