<?php
/** @var string|null $error */
/** @var string $mode */
$error = $error ?? null;
$mode = $mode ?? 'staff';
$isSuper = $mode === 'superadmin';
$action = $isSuper ? '/admin/superadmin' : '/admin';
$heading = 'Welcome Back';
$copy = $isSuper
    ? 'Superadmin access — enter your credentials to continue.'
    : 'Enter your credentials to access your account.';
?>
<div class="admin-auth-logo">
  <img src="/assets/img/logo-ambasa-liner.png?v=<?= asset_version('img/logo-ambasa-liner.png') ?>" alt="Ambasa Liner">
</div>

<div class="admin-auth-card">
  <h1><?= e($heading) ?></h1>
  <p><?= e($copy) ?></p>

  <?php if ($error): ?>
    <div class="admin-auth-error"><?= e($error) ?></div>
  <?php endif; ?>

  <form method="post" action="<?= e($action) ?>">
    <?= csrf_field() ?>
    <div class="field">
      <svg class="field-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
      <input type="email" id="email" name="email" placeholder="Enter your email" required autofocus>
    </div>
    <div class="field">
      <svg class="field-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="9" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
      <input type="password" data-reveal id="password" name="password" placeholder="Enter your password" required>
    </div>
    <button type="submit" class="admin-btn">Sign In</button>
  </form>
  <p style="text-align:center; margin-top:14px;"><a href="/staff/forgot">Forgot password?</a></p>
</div>

<?php if (!$isSuper): ?>
<div class="admin-auth-footer">
  <a href="/staff/login">Staff sign in</a>
</div>
<?php endif; ?>
