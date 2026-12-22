<?php
/** @var string $step 'phone' or 'verify' */
/** @var string|null $error */
$error = $error ?? null;
?>
<div class="admin-auth-logo">
  <img src="/assets/img/logo-ambasa-liner.png?v=<?= asset_version('img/logo-ambasa-liner.png') ?>" alt="Ambasa Liner">
</div>

<div class="admin-auth-card">
  <?php if ($step === 'phone'): ?>
    <h1>Reset Password</h1>
    <p>Enter the phone number on your account. We'll text you a code to reset your password.</p>

    <?php if ($error): ?>
      <div class="admin-auth-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="/staff/forgot">
      <?= csrf_field() ?>
      <div class="field">
        <input type="tel" name="phone" placeholder="07xx xxx xxx" autocomplete="tel" maxlength="20" required autofocus>
      </div>
      <button type="submit" class="admin-btn">Send Code</button>
    </form>
  <?php else: ?>
    <h1>Verify &amp; Reset</h1>
    <p>Enter the 6-digit code we texted you, then choose a new password.</p>

    <?php if ($error): ?>
      <div class="admin-auth-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="/staff/forgot/verify">
      <?= csrf_field() ?>
      <div class="field">
        <svg class="field-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
        <input type="text" name="otp" inputmode="numeric" pattern="\d{6}" maxlength="6" placeholder="6-digit code" required autofocus>
      </div>
      <div class="field">
        <input type="password" data-reveal name="password" placeholder="New password" autocomplete="new-password" maxlength="72" required>
      </div>
      <div class="field">
        <input type="password" data-reveal name="password_confirmation" placeholder="Confirm new password" autocomplete="new-password" maxlength="72" required>
      </div>
      <button type="submit" class="admin-btn">Reset Password</button>
    </form>

    <form method="post" action="/staff/forgot/resend" style="margin-top:10px;">
      <?= csrf_field() ?>
      <button type="submit" class="admin-logout" style="width:100%;">Resend code</button>
    </form>
  <?php endif; ?>
</div>

<div class="admin-auth-footer">
  <a href="/staff/login">Back to sign in</a>
</div>
