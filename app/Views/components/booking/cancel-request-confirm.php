<?php
// Shared "Send cancel request" confirmation modal for frontdesk — a request
// never frees the seat on its own, so this makes that explicit and lets
// staff attach an optional reason before it goes to a manager/admin for
// approval.
?>
<div id="cancelRequestBackdrop" style="display:none; position:fixed; inset:0; background:rgba(11,22,36,0.5); z-index:60; align-items:center; justify-content:center;">
  <div class="admin-card" style="width:100%; max-width:380px;">
    <div style="margin-bottom:12px; font-size:0.95rem; font-weight:700; color:#1b2a3c;">Send cancel request?</div>
    <p style="font-size:0.9rem; margin-bottom:12px;">
      <strong id="cancelRequestName"></strong>, seat <strong id="cancelRequestSeat"></strong> will stay occupied
      until a manager, admin or superadmin approves this request.
    </p>
    <label for="cancelRequestReason" style="display:block; font-size:0.82rem; color:var(--admin-text-soft); margin-bottom:4px;">Reason (optional)</label>
    <textarea id="cancelRequestReason" rows="2" style="width:100%; padding:8px; border:1px solid var(--admin-border); border-radius:6px; font-size:0.85rem; margin-bottom:16px;"></textarea>
    <div style="display:flex; gap:10px;">
      <button type="button" id="cancelRequestYes" class="admin-logout" style="width:auto; padding:10px 18px; color:var(--admin-orange); border-color:var(--admin-orange);">Yes, send request</button>
      <button type="button" id="cancelRequestNo" class="admin-logout" style="width:auto; padding:10px 18px;">Cancel</button>
    </div>
  </div>
</div>
<script>
(function () {
  var backdrop = document.getElementById('cancelRequestBackdrop');
  var nameEl = document.getElementById('cancelRequestName');
  var seatEl = document.getElementById('cancelRequestSeat');
  var reasonEl = document.getElementById('cancelRequestReason');
  var pendingForm = null;

  document.querySelectorAll('.js-cancel-request-form').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (form.dataset.confirmed === '1') return;
      event.preventDefault();
      pendingForm = form;
      nameEl.textContent = form.dataset.passenger || 'This passenger';
      seatEl.textContent = form.dataset.seat || '';
      reasonEl.value = '';
      backdrop.style.display = 'flex';
    });
  });

  document.getElementById('cancelRequestNo').addEventListener('click', function () {
    backdrop.style.display = 'none';
    pendingForm = null;
  });

  document.getElementById('cancelRequestYes').addEventListener('click', function () {
    if (!pendingForm) { backdrop.style.display = 'none'; return; }
    backdrop.style.display = 'none';
    var reasonInput = pendingForm.querySelector('.js-cancel-reason-input');
    if (reasonInput) reasonInput.value = reasonEl.value;
    pendingForm.dataset.confirmed = '1';
    var btn = pendingForm.querySelector('button[type="submit"]');
    if (btn) btn.disabled = true;
    pendingForm.requestSubmit ? pendingForm.requestSubmit() : pendingForm.submit();
  });
})();
</script>
