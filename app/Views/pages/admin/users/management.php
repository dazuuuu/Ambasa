<?php
$descriptions = [
    'superadmin'=>'Full access to the entire system, including user accounts and record cleanup.',
    'admin'=>'Manages daily operations and reports. Cannot create users or access system settings.',
    'manager'=>'Handles bookings, parcels and reporting. Cannot create users, manage the fleet or close trips.',
];
?>
<section class="admin-card" style="max-width:520px">
  <div class="admin-card-title">Add <?= e(ucfirst($lockedType)) ?></div>
  <p><?= e($descriptions[$lockedType]) ?></p>
  <?php foreach ($errors as $error): ?><p class="admin-auth-error"><?= e($error) ?></p><?php endforeach; ?>
  <form method="post" action="/admin/users">
    <?= csrf_field() ?>
    <input type="hidden" name="account_type" value="<?= e($lockedType) ?>">
    <div class="field"><label for="accountName">Full name</label><input id="accountName" name="name" type="text" maxlength="100" required value="<?= old($old,'name') ?>"></div>
    <div class="field"><label for="accountEmail">Login email</label><input id="accountEmail" name="email" type="email" maxlength="150" required value="<?= old($old,'email') ?>"></div>
    <div class="field"><label for="accountPhone">Mobile for OTP and password resets</label><input id="accountPhone" name="phone" type="tel" placeholder="07XXXXXXXX" maxlength="20" required value="<?= old($old,'phone') ?>"></div>
    <p style="color:var(--admin-text-soft);font-size:.87rem">We’ll text a temporary password and sign-in link. They’ll verify their phone, choose a password and can add a photo from My profile.</p>
    <button class="admin-btn">Create <?= e(ucfirst($lockedType)) ?> &amp; send SMS</button>
    <a style="margin-left:12px" href="/admin/users?type=<?= e($lockedType) ?>">Cancel</a>
  </form>
</section>
