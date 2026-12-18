<section class="admin-card passenger-sms">
  <h1>Passenger SMS</h1>
  <p>Send one message per phone number. Includes paid or boarded passengers from online and office bookings. Parcel contacts are excluded.</p>
  <?php if ($error): ?><div class="admin-auth-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?php if (!$job): ?>
    <form method="post" action="/admin/passenger-sms">
      <?= csrf_field() ?>
      <div class="field">
        <label for="audience">Recipients</label>
        <select id="audience" name="audience">
          <option value="active">Active trips · scheduled or departed</option>
          <?php if (!$scope): ?><option value="all" <?= ($form['audience'] ?? '')==='all'?'selected':'' ?>>All passengers · all travel dates</option><?php endif; ?>
        </select>
      </div>
      <div class="admin-row admin-row-2">
        <div class="field">
          <label for="smsOffice">Pickup office</label>
          <select id="smsOffice" name="office" required>
            <?php if (!$scope): ?><option value="">Choose office</option><option value="0" <?= (string)($form['office'] ?? '')==='0'?'selected':'' ?>>All offices</option><?php endif; ?>
            <?= office_options($offices, (int)($form['office'] ?? -1)) ?>
          </select>
        </div>
        <div class="field" id="smsDateField">
          <label for="smsDay">Travel date</label>
          <input type="date" name="day" id="smsDay" value="<?= e($form['day'] ?? $today) ?>" required>
        </div>
      </div>
      <p>Bookings without a matching pickup stop use the trip’s departure office.</p>
      <div class="field">
        <label for="passengerMessage">Message</label>
        <textarea id="passengerMessage" name="message" rows="5" maxlength="500" placeholder="Write a travel update…" required><?= e($form['message'] ?? '') ?></textarea>
      </div>
      <button class="admin-btn" name="action" value="preview">Preview recipients</button>
    </form>
    <script>
    (() => {
      const select = document.getElementById('audience');
      function update() {
        const hide = select.value === 'all';
        document.getElementById('smsDateField').hidden = hide;
        document.getElementById('smsDay').disabled = hide;
      }
      select.addEventListener('change',update);
      window.addEventListener('pageshow',update);
      update();
    })();
    </script>
  <?php else: $count=count($job['numbers']); ?>
    <h2><?= e($job['label']) ?></h2>
    <strong><?= number_format($count) ?> unique phone <?= $count===1?'number':'numbers' ?></strong>
    <blockquote><?= nl2br(e($job['message'])) ?></blockquote>
    <form id="smsJob" action="/admin/passenger-sms" method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="token" value="<?= e($job['token']) ?>">
      <?php if ($job['state']==='preview'): ?>
        <p>SMS charges apply. Longer messages may be billed in multiple parts.</p>
        <button class="admin-btn" name="action" value="confirm" onclick="return confirm('Send this SMS to <?= $count ?> phone numbers?')">Send to <?= $count ?></button>
        <button class="admin-logout" name="action" value="edit">Edit message or recipients</button>
      <?php else: ?>
        <progress id="smsProgress" value="<?= $job['cursor'] ?>" max="<?= $count ?>"></progress>
        <p id="smsResult" role="status"><?= $job['cursor'] ?> of <?= $count ?> processed · <?= $job['accepted'] ?> accepted by the provider · <?= $job['cursor']-$job['accepted'] ?> failed</p>
        <?php if ($job['state']==='sending'): ?>
          <p>Keep this page open while sending. If interrupted, reopen Passenger SMS to continue.</p>
          <button class="admin-logout" name="action" value="clear" onclick="return confirm('Stop sending to remaining passengers?')">Stop sending</button>
        <?php else: ?>
          <button class="admin-btn" name="action" value="clear">New message</button>
        <?php endif; ?>
      <?php endif; ?>
    </form>
    <?php if ($job['state']==='sending'): ?>
      <script>
      (async () => {
        const form = document.getElementById('smsJob');
        const progress = document.getElementById('smsProgress');
        const result = document.getElementById('smsResult');
        let stopped = false;
        form.addEventListener('submit',()=>{ stopped = true; });
        try {
          while (!stopped && progress.value < progress.max) {
            const data = new FormData(form);
            data.set('action','next');
            data.set('cursor',progress.value);
            const response = await fetch(form.action,{method:'POST',body:data});
            if (!response.ok || response.redirected) throw new Error();
            const status = await response.json();
            progress.value = status.cursor;
            result.textContent = status.cursor+' of '+progress.max+' processed · '+status.accepted+' accepted · '+(status.cursor-status.accepted)+' failed';
          }
          if (!stopped) location.reload();
        } catch {
          result.textContent += ' · Interrupted. Reload to check progress.';
        }
      })();
      </script>
    <?php endif; ?>
  <?php endif; ?>
</section>
