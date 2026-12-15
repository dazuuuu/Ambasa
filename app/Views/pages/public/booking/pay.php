<?php
/** @var array $passengers, float $total, string $token, string $phone, bool $mpesaEnabled, bool $simulated, string|null $error */
?>
<div class="bk-seatpage">
  <div class="bk-seatcard bk-seatcard-solo">
    <div class="bk-seatcard-main">
      <div class="section-head" style="margin-bottom:10px;">
        <span class="eyebrow">Step 3 of 3</span>
        <h2 style="margin:4px 0;">Payment</h2>
        <p style="margin:0;">Online bookings are paid instantly by M-Pesa — your seat is confirmed the moment payment clears.</p>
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

      <div id="bkPayError" class="bk-error" style="display:none;"></div>

      <?php if ($simulated): ?>
        <div class="bk-note" style="margin-bottom:14px;">
          Demo mode: M-Pesa below is simulated (no real charge) until live Safaricom credentials are added.
        </div>
      <?php endif; ?>

      <div class="bk-compact-form">
        <div class="bk-field" style="margin-bottom:14px;">
          <label>M-Pesa phone number</label>
          <input type="tel" id="bkPhone" value="<?= e($phone) ?>" placeholder="07XXXXXXXX">
        </div>
      </div>

      <button type="button" class="btn btn-accent btn-block" id="bkStkBtn">Pay KES <?= money($total) ?> with M-Pesa<?= $simulated ? ' (Simulated)' : '' ?></button>
      <p id="bkStkStatus" class="bk-note" style="text-align:center; margin-top:14px;"></p>
    </div>
  </div>
</div>

<script>
document.getElementById('bkStkBtn').addEventListener('click', function () {
  const btn = this;
  const phone = document.getElementById('bkPhone').value.trim();
  const statusEl = document.getElementById('bkStkStatus');
  const errEl = document.getElementById('bkPayError');
  errEl.style.display = 'none';

  if (!/^0[17]\d{8}$/.test(phone)) {
    errEl.textContent = 'Enter a valid phone number, e.g. 07XXXXXXXX.';
    errEl.style.display = 'block';
    return;
  }

  btn.disabled = true;
  btn.dataset.originalText = btn.innerHTML;
  btn.innerHTML = '<span class="loader-bar"></span>';
  statusEl.textContent = 'Sending M-Pesa prompt to ' + phone + ' ...';

  fetch('/book/pay/<?= e($token) ?>/mpesa', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'phone=' + encodeURIComponent(phone),
  })
    .then((r) => r.json())
    .then((data) => {
      if (!data.ok) {
        errEl.textContent = data.error || 'Payment could not be started.';
        errEl.style.display = 'block';
        btn.disabled = false;
        btn.innerHTML = btn.dataset.originalText;
        return;
      }
      statusEl.textContent = 'Check your phone and enter your M-Pesa PIN. Waiting for confirmation...';
      poll();
    })
    .catch(() => {
      errEl.textContent = 'Network error, please try again.';
      errEl.style.display = 'block';
      btn.disabled = false;
      btn.innerHTML = btn.dataset.originalText;
    });

  function poll() {
    let attempts = 0;
    const timer = setInterval(() => {
      attempts++;
      fetch('/book/pay/<?= e($token) ?>/status')
        .then((r) => r.json())
        .then((data) => {
          if (data.status === 'paid') {
            clearInterval(timer);
            window.location.href = '/book/receipts/<?= e($token) ?>';
          } else if (data.status === 'failed' || attempts > 20) {
            clearInterval(timer);
            statusEl.textContent = 'Payment was not completed. Please try again.';
            btn.disabled = false;
            btn.innerHTML = btn.dataset.originalText;
          }
        });
    }, 4000);
  }
});
</script>
