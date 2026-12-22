<section class="admin-card profile-card">
  <h2>Password &amp; PIN</h2>
  <p>You can sign in with any one of your names and either your PIN or password. Changing one leaves the other unchanged.</p>
  <?php if ($error): ?><p role="alert" class="admin-auth-error"><?= e($error) ?></p><?php endif; ?>
  <?php if (isset($_SESSION['credential_notice'])): ?>
    <p role="status"><?= e($_SESSION['credential_notice']) ?></p>
    <?php unset($_SESSION['credential_notice']); ?>
  <?php endif; ?>
  <?php foreach (['password'=>'password','pin'=>'PIN'] as $kind=>$label): ?>
    <?php $pin = $kind === 'pin'; ?>
    <details <?= ($_POST['kind'] ?? 'password') === $kind ? 'open' : '' ?>>
      <summary style="cursor:pointer;padding:14px 0;font-weight:600"><?= $pin ? 'Change PIN' : 'Set or change password' ?></summary>
      <form method="post" action="/admin/credentials">
        <?= csrf_field() ?>
        <input type="hidden" name="kind" value="<?= $kind ?>">
        <div class="field">
          <label for="<?= $kind ?>-current">Current password or PIN</label>
          <input id="<?= $kind ?>-current" type="password" data-reveal name="current" autocomplete="current-password" required>
        </div>
        <?php foreach (['secret'=>'New','confirmation'=>'Confirm new'] as $field=>$title): ?>
          <div class="field">
            <label for="<?= $kind ?>-<?= $field ?>"><?= $title ?> <?= $label ?></label>
            <input id="<?= $kind ?>-<?= $field ?>" type="password" data-reveal name="<?= $field ?>" autocomplete="new-password"
              <?= $pin ? 'inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="6 digits"' : 'minlength="8" maxlength="72" placeholder="At least 8 characters"' ?> required>
          </div>
        <?php endforeach; ?>
        <button class="admin-btn">Save <?= $label ?></button>
      </form>
    </details>
  <?php endforeach; ?>
</section>
