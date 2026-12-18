<?php $attached = $name === 'parcel_price'; ?>
<label for="<?= $name ?>"><?= $attached ? 'Parcel fee' : 'Sending cost' ?> (KES)</label>
<input id="<?= $name ?>" name="<?= $name ?>" type="text" inputmode="decimal" autocomplete="off"
       value="<?= e($value ?? '') ?>" required <?= $attached ? 'disabled' : '' ?>>
<script>
(() => {
  const fee = document.getElementById('<?= $name ?>');
  function validate() {
    const valid = /^\d{1,8}(?:\.\d{1,2})?$/.test(fee.value) && Number(fee.value) >= <?= \App\Services\ParcelPrice::MINIMUM ?>;
    fee.setCustomValidity(fee.value && !valid ? 'Enter a valid parcel price.' : '');
  }
  fee.addEventListener('input', validate);
  fee.addEventListener('change', () => { validate(); fee.reportValidity(); });
  validate();
})();
</script>
