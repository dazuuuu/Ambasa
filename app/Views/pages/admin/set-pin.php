<?php
/** @var string|null $error */
$error = $error ?? null;
?>
<div class="admin-auth-logo">
  <img src="/assets/img/logo-ambasa-liner.png" alt="Ambasa Liner">
</div>

<div class="admin-auth-card">
  <h1>Set Your PIN</h1>
  <p>Choose a new 6-digit PIN for signing in from now on.</p>

  <?php if ($error): ?>
    <div class="admin-auth-error"><?= e($error) ?></div>
  <?php endif; ?>

  <form method="post" action="/staff/set-pin">
    <?= csrf_field() ?>
    <div class="field">
      <input type="password" name="pin" inputmode="numeric" pattern="\d{6}" maxlength="6" placeholder="New 6-digit PIN" required autofocus>
    </div>
    <div class="field">
      <input type="password" name="pin_confirmation" inputmode="numeric" pattern="\d{6}" maxlength="6" placeholder="Confirm PIN" required>
    </div>
    <button type="submit" class="admin-btn">Save PIN</button>
  </form>
</div>
