<?php
/** @var string|null $error */
$error = $error ?? null;
?>
<div class="admin-auth-logo">
  <img src="/assets/img/logo-ambasa-liner.png?v=<?= asset_version('img/logo-ambasa-liner.png') ?>" alt="Ambasa Liner">
</div>

<div class="admin-auth-card">
  <h1>Set Your Password</h1>
  <p>This is your first time signing in — choose a password only you know.</p>

  <?php if ($error): ?>
    <div class="admin-auth-error"><?= e($error) ?></div>
  <?php endif; ?>

  <form method="post" action="/admin/set-password">
    <?= csrf_field() ?>
    <div class="field">
      <svg class="field-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="9" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
      <input type="password" data-reveal name="password" placeholder="New password" minlength="8" required autofocus>
    </div>
    <div class="field">
      <svg class="field-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="9" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
      <input type="password" data-reveal name="password_confirmation" placeholder="Confirm new password" minlength="8" required>
    </div>
    <button type="submit" class="admin-btn">Set Password &amp; Continue</button>
  </form>
</div>
