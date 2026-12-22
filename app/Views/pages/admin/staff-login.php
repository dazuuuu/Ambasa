<?php
/** @var string|null $error */
$error = $error ?? null;
?>
<div class="admin-auth-logo">
  <img src="/assets/img/logo-ambasa-liner.png?v=<?= asset_version('img/logo-ambasa-liner.png') ?>" alt="Ambasa Liner">
</div>

<div class="admin-auth-card">
  <h1>Sign In</h1>
  <p><?= $pinMode ? 'Enter your 6-digit PIN.' : 'Enter your username (or email) and your password or PIN.' ?></p>

  <?php if ($error): ?>
    <div class="admin-auth-error"><?= e($error) ?></div>
  <?php endif; ?>

  <?php if (!$pinMode): ?>
  <form method="post" action="/staff/login">
    <?= csrf_field() ?>
    <div class="field">
      <input type="text" name="username" aria-label="Username or email" placeholder="Username or email" value="<?= e($username) ?>"
             autocomplete="username" maxlength="100" autocapitalize="none" spellcheck="false" required autofocus>
    </div>
    <div class="field">
      <input type="password" data-reveal name="password" aria-label="Password or PIN" placeholder="Password or PIN"
             autocomplete="current-password" maxlength="72" required>
    </div>
    <button type="submit" class="admin-btn">Sign In</button>
  </form>
  <?php else: ?>
  <form method="post" action="/staff/login" id="pinLoginForm">
    <?= csrf_field() ?>

    <input type="hidden" name="pin" id="pinValue">
    <input type="text" inputmode="numeric" pattern="\d*" autocomplete="one-time-code" id="pinKeyboardInput"
           style="position:absolute; opacity:0; height:1px; width:1px; pointer-events:none;" autofocus>
    <div class="pin-dial-display" id="pinDisplay" tabindex="0">
      <span class="pin-dot" data-i="0"></span>
      <span class="pin-dot" data-i="1"></span>
      <span class="pin-dot" data-i="2"></span>
      <span class="pin-dot" data-i="3"></span>
      <span class="pin-dot" data-i="4"></span>
      <span class="pin-dot" data-i="5"></span>
    </div>

    <div class="pin-keypad">
      <?php for ($n = 1; $n <= 9; $n++): ?>
        <button type="button" class="pin-key" data-digit="<?= $n ?>"><?= $n ?></button>
      <?php endfor; ?>
      <button type="button" class="pin-key pin-key-clear" data-action="clear">Clear</button>
      <button type="button" class="pin-key" data-digit="0">0</button>
      <button type="button" class="pin-key pin-key-back" data-action="back">&larr;</button>
    </div>

    <button type="submit" class="admin-btn" id="pinSubmit" disabled>Sign In</button>
  </form>
  <?php endif; ?>
</div>

<div class="admin-auth-footer">
  <?php if ($pinMode): ?>
    <a href="/staff/login">Use username and password</a>
  <?php else: ?>
    <a href="/staff/login?mode=pin">Use PIN only</a>
  <?php endif; ?>
  <br><a href="/staff/forgot" style="font-weight:600;">Forgot password?</a>
</div>

<?php if ($pinMode): ?>
<style>
.pin-dial-display { display:flex; gap:10px; justify-content:center; margin: 10px 0 22px; }
.pin-dot { width:14px; height:14px; border-radius:50%; border:2px solid #c4ccdf; background:transparent; transition: background .15s, border-color .15s; }
.pin-dot.filled { background:#3b82f6; border-color:#3b82f6; }
.pin-keypad { display:grid; grid-template-columns: repeat(3, 1fr); gap:10px; margin-bottom: 20px; }
.pin-key { padding:16px 0; border-radius:12px; border:1px solid #e3e7f3; background:#f7f8fc; font-size:1.1rem; font-weight:600; color:#1f2d5a; cursor:pointer; }
.pin-key:hover { background:#eef1fb; }
.pin-key-clear, .pin-key-back { font-size:0.85rem; color:#6b7899; }
</style>

<script>
(function () {
  var digits = [];
  var max = 6;
  var display = document.getElementById('pinDisplay');
  var hiddenInput = document.getElementById('pinValue');
  var submitBtn = document.getElementById('pinSubmit');
  var keyboardInput = document.getElementById('pinKeyboardInput');

  function render() {
    var dots = display.querySelectorAll('.pin-dot');
    dots.forEach(function (dot, i) { dot.classList.toggle('filled', i < digits.length); });
    hiddenInput.value = digits.join('');
    submitBtn.disabled = digits.length !== max;
  }

  document.querySelectorAll('.pin-key').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var action = btn.getAttribute('data-action');
      if (action === 'clear') { digits = []; }
      else if (action === 'back') { digits.pop(); }
      else if (digits.length < max) { digits.push(btn.getAttribute('data-digit')); }
      render();
      keyboardInput.focus();
    });
  });

  // Real keyboard support: a hidden text input, kept focused and in sync
  // with the on-screen dial, catches typed digits/backspace/paste.
  keyboardInput.addEventListener('input', function () {
    var cleaned = keyboardInput.value.replace(/\D/g, '').slice(0, max);
    digits = cleaned.split('');
    keyboardInput.value = cleaned;
    render();
  });

  [display, document.body].forEach(function (el) {
    el.addEventListener('click', function () { keyboardInput.focus(); });
  });

  render();
  keyboardInput.focus();
})();
</script>

<?php endif; ?>
