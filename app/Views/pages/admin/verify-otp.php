<?php
/** @var string|null $error */
$error = $error ?? null;
?>
<div class="admin-auth-logo">
  <img src="/assets/img/logo-ambasa-liner.png?v=<?= asset_version('img/logo-ambasa-liner.png') ?>" alt="Ambasa Liner">
</div>

<div class="admin-auth-card">
  <h1>Verify It's You</h1>
  <p>We've texted a 6-digit code to your phone. Enter it below to continue.</p>

  <?php if ($error): ?>
    <div class="admin-auth-error"><?= e($error) ?></div>
  <?php endif; ?>

  <form method="post" action="/admin/verify-otp">
    <?= csrf_field() ?>
    <div class="field">
      <svg class="field-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
      <input type="text" name="otp" inputmode="numeric" pattern="\d{6}" maxlength="6" placeholder="6-digit code" required autofocus>
    </div>
    <button type="submit" class="admin-btn">Verify</button>
  </form>

  <form method="post" action="/admin/verify-otp/resend" style="margin-top:10px;">
    <?= csrf_field() ?>
    <button type="submit" class="admin-logout" style="width:100%;">Resend code</button>
  </form>
</div>
