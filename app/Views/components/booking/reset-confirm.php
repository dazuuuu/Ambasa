<?php
// Shared "Reset booking" confirmation modal — a plain browser confirm() is
// too easy to click past (Enter key, muscle memory), which is exactly how a
// real booking got reset twice by mistake. This makes the staff member read
// the passenger's name and seat and make a deliberate second click instead.
?>
<div id="resetConfirmBackdrop" style="display:none; position:fixed; inset:0; background:rgba(11,22,36,0.5); z-index:60; align-items:center; justify-content:center;">
  <div class="admin-card" style="width:100%; max-width:380px;">
    <div style="margin-bottom:12px; font-size:0.95rem; font-weight:700; color:#1b2a3c;">Reset this booking?</div>
    <p style="font-size:0.9rem; margin-bottom:18px;">
      <strong id="resetConfirmName"></strong>, seat <strong id="resetConfirmSeat"></strong> will be freed up for
      someone else to book. The record stays on file and can be undone, but the seat itself may be taken by
      another passenger in the meantime.
    </p>
    <div style="display:flex; gap:10px;">
      <button type="button" id="resetConfirmYes" class="admin-logout" style="width:auto; padding:10px 18px; color:var(--admin-orange); border-color:var(--admin-orange);">Yes, reset this booking</button>
      <button type="button" id="resetConfirmNo" class="admin-logout" style="width:auto; padding:10px 18px;">Cancel</button>
    </div>
  </div>
</div>
<script>
(function () {
  var backdrop = document.getElementById('resetConfirmBackdrop');
  var nameEl = document.getElementById('resetConfirmName');
  var seatEl = document.getElementById('resetConfirmSeat');
  var pendingForm = null;

  document.querySelectorAll('.js-reset-form').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (form.dataset.confirmed === '1') return;
      event.preventDefault();
      pendingForm = form;
      nameEl.textContent = form.dataset.passenger || 'This passenger';
      seatEl.textContent = form.dataset.seat || '';
      backdrop.style.display = 'flex';
    });
  });

  document.getElementById('resetConfirmNo').addEventListener('click', function () {
    backdrop.style.display = 'none';
    pendingForm = null;
  });

  document.getElementById('resetConfirmYes').addEventListener('click', function () {
    if (!pendingForm) { backdrop.style.display = 'none'; return; }
    backdrop.style.display = 'none';
    pendingForm.dataset.confirmed = '1';
    var btn = pendingForm.querySelector('button[type="submit"]');
    if (btn) btn.disabled = true;
    pendingForm.requestSubmit ? pendingForm.requestSubmit() : pendingForm.submit();
  });
})();
</script>
