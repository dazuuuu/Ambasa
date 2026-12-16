<?php
/** @var array $prefs, bool $isSuperadmin, string $receiptLogoPath, string $contactLines */
?>
<?php if (!empty($_GET['saved'])): ?>
  <div class="admin-card" style="margin-bottom:16px; background:#eefbf1; border-color:#bfe8cc;">
    Saved.
  </div>
<?php endif; ?>

<div class="admin-card" style="margin-bottom:20px; max-width:620px;">
  <div class="admin-card-title" style="margin-bottom:12px;">Printer Setup</div>
  <p style="color:var(--admin-text-soft); font-size:0.84rem; margin:0 0 14px;">
    Choose how receipts print on this account's browser. A thermal printer (80mm roll) is the usual office
    setup; pick A4 if this computer only has a regular printer. Your browser's print dialog still lets you
    pick the actual physical printer each time.
  </p>

  <form method="post" action="/admin/printer-setup" enctype="multipart/form-data">
    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">

    <div class="field">
      <label>Receipt paper size</label>
      <label style="display:block; font-weight:normal; margin:4px 0;">
        <input type="radio" name="printer_paper_size" value="thermal80" <?= $prefs['printer_paper_size'] === 'thermal80' ? 'checked' : '' ?>>
        80mm thermal roll (default)
      </label>
      <label style="display:block; font-weight:normal; margin:4px 0;">
        <input type="radio" name="printer_paper_size" value="a4" <?= $prefs['printer_paper_size'] === 'a4' ? 'checked' : '' ?>>
        A4 / regular printer
      </label>
    </div>

    <div class="field">
      <label style="font-weight:normal;">
        <input type="checkbox" name="printer_auto_print" value="1" <?= $prefs['printer_auto_print'] ? 'checked' : '' ?>>
        Automatically open the print dialog when a receipt page loads
      </label>
    </div>

    <?php if ($isSuperadmin): ?>
      <hr style="margin:18px 0; border-color:var(--admin-border);">
      <div class="admin-card-title" style="font-size:0.95rem; margin-bottom:8px;">Receipt branding (applies to every account)</div>

      <div class="field">
        <label>Current logo</label>
        <div><img src="<?= e($receiptLogoPath) ?>" style="max-width:100px; max-height:100px; display:block; margin:6px 0;"></div>
        <input type="file" name="logo_file" accept=".png,.jpg,.jpeg,.webp">
      </div>

      <div class="field">
        <label>Contact lines printed under the logo</label>
        <textarea name="receipt_contact_lines" rows="2" style="width:100%;"><?= e($contactLines) ?></textarea>
      </div>
    <?php endif; ?>

    <button type="submit" class="admin-btn" style="margin-top:10px;">Save</button>
  </form>
</div>
