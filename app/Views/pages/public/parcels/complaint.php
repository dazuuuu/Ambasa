<?php
/** @var array $offices, array $errors, array $old, bool $sent */
$old = $old ?? [];
?>
<section class="hero-page">
  <div class="container">
    <div class="breadcrumb"><a href="/">Home</a> &rsaquo; <a href="/parcels">Parcels</a> &rsaquo; Complaint</div>
    <h1>Launch a Complaint</h1>
    <p>Tell us what happened — this goes straight to the office concerned, and to head office.</p>
  </div>
</section>

<section class="section" style="padding-top:26px;">
  <div class="container" style="max-width:640px;">
    <div class="form-card">
      <?php if ($sent): ?>
        <p class="form-status success">Thanks — your complaint has been sent to the office and to head office. We'll follow up on the phone number you gave.</p>
      <?php else: ?>
        <?php if (!empty($errors)): ?>
          <p class="form-status error"><?php foreach ($errors as $e): ?><?= e($e) ?><br><?php endforeach; ?></p>
        <?php endif; ?>

        <form method="post" action="/parcels/complaint">
          <?= csrf_field() ?>
          <div class="form-row">
            <div class="field">
              <label>Your name</label>
              <input type="text" name="name" value="<?= old($old, 'name') ?>" required>
            </div>
            <div class="field">
              <label>Your phone</label>
              <input type="text" name="phone" value="<?= old($old, 'phone') ?>" placeholder="07XXXXXXXX" required>
            </div>
          </div>
          <div class="form-row">
            <div class="field">
              <label>Which office is this about?</label>
              <select name="office_id">
                <option value="">— Not office-specific —</option>
                <?php foreach ($offices as $office): ?>
                  <option value="<?= (int) $office['id'] ?>" <?= (int) ($old['office_id'] ?? 0) === (int) $office['id'] ? 'selected' : '' ?>><?= e($office['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label>Parcel code (if this is about a parcel)</label>
              <input type="text" name="parcel_code" value="<?= old($old, 'parcel_code') ?>" placeholder="Optional">
            </div>
          </div>
          <div class="field">
            <label>Subject</label>
            <input type="text" name="subject" value="<?= old($old, 'subject') ?>" required>
          </div>
          <div class="field">
            <label>What happened?</label>
            <textarea name="message" required><?= old($old, 'message') ?></textarea>
          </div>
          <button type="submit" class="btn btn-dark">Submit Complaint</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</section>
