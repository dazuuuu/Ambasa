<?php
/** @var array $offices, array $errors, array $old, bool $sent */
$old = $old ?? [];
?>
<section class="hero-page">
  <div class="container">
    <div class="breadcrumb"><a href="/">Home</a> &rsaquo; <a href="/parcels">Parcels</a> &rsaquo; Send</div>
    <h1>Send a Parcel</h1>
    <p>Fill this in, then bring the parcel to the office below — staff will weigh, price and book it there.</p>
  </div>
</section>

<section class="section" style="padding-top:26px;">
  <div class="container" style="max-width:640px;">
    <div class="form-card">
      <?php if ($sent): ?>
        <p class="form-status success">Thanks — the office has been notified and is expecting your drop-off. Bring the parcel and your ID.</p>
      <?php else: ?>
        <?php if (!empty($errors)): ?>
          <p class="form-status error"><?php foreach ($errors as $e): ?><?= e($e) ?><br><?php endforeach; ?></p>
        <?php endif; ?>

        <form method="post" action="/parcels/send">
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
              <label>Recipient name</label>
              <input type="text" name="recipient_name" value="<?= old($old, 'recipient_name') ?>" required>
            </div>
            <div class="field">
              <label>Recipient phone</label>
              <input type="text" name="recipient_phone" value="<?= old($old, 'recipient_phone') ?>" required>
            </div>
          </div>
          <div class="field">
            <label>What are you sending?</label>
            <input type="text" name="item" value="<?= old($old, 'item') ?>" placeholder="e.g. Documents, a small box of clothes" required>
          </div>
          <div class="form-row">
            <div class="field">
              <label>Sending to (town/office)</label>
              <input type="text" name="destination" value="<?= old($old, 'destination') ?>" required>
            </div>
            <div class="field">
              <label>Preferred drop-off date</label>
              <input type="date" name="preferred_date" value="<?= old($old, 'preferred_date') ?>" min="<?= e(date('Y-m-d')) ?>">
            </div>
          </div>
          <div class="field">
            <label>Drop-off office</label>
            <select name="office_id" required>
              <option value="">— Choose an office —</option>
              <?php foreach ($offices as $office): ?>
                <option value="<?= (int) $office['id'] ?>"><?= e($office['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <button type="submit" class="btn btn-accent">Submit Request</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</section>
