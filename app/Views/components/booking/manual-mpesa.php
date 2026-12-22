<fieldset id="manualMpesa" disabled style="display:none;border:0;padding:0;min-width:0">
  <div class="field">
    <label for="mpesaMode">Mpesa mode</label>
    <select id="mpesaMode" name="mpesa_mode" required>
      <option value="">Select mode</option>
      <option value="paybill">Mpesa Paybill</option>
      <option value="agent">Mpesa Agent</option>
    </select>
  </div>
  <div class="field">
    <label for="mpesaReference">M-Pesa payer name or transaction code</label>
    <input type="text" id="mpesaReference" name="mpesa_reference" required maxlength="60"
           autocomplete="off" value="<?= e(is_string($reference ?? null) ? $reference : '') ?>">
  </div>
  <label style="display:flex;gap:8px;align-items:center;margin-bottom:16px">
    <input type="checkbox" name="mpesa_confirmed" value="1" required style="width:auto">
    I have verified receipt of the full M-Pesa payment.
  </label>
</fieldset>
<script>
(() => {
  const fields = document.getElementById('manualMpesa');
  const method = fields.form.elements.payment_method;
  const confirm = fields.querySelector('[type=checkbox]');
  function toggle() {
    const active = method.value === 'mpesa';
    fields.style.display = active ? 'block' : 'none';
    fields.disabled = !active;
    confirm.checked = false;
  }
  method.addEventListener('change',toggle);
  fields.form.addEventListener('input',event => {
    if (event.target!==confirm) confirm.checked = false;
  });
  fields.form.addEventListener('click', event => {
    if (event.target.id==='walkinReserveBtn') fields.disabled = true;
    if (event.target.id==='walkinPayBtn') fields.disabled = method.value !== 'mpesa';
    if (event.target.closest('.js-seatbus-seat')) confirm.checked = false;
  });
  window.addEventListener('pageshow',toggle);
  toggle();
})();
</script>
