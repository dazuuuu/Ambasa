<?php /** @var string $adminName, bool $onlineBookingEnabled, string $googleSiteVerification, string $contactNotifyPhone, string $parcelInquiryPhone */ ?>
<div class="admin-card" style="margin-bottom:20px; max-width:640px;">
  <div class="admin-card-title" style="margin-bottom:10px;">Settings</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:0;">
    Account-wide options. More settings land here over time.
  </p>
</div>

<div class="admin-card" style="margin-bottom:20px; max-width:640px;">
  <div class="admin-card-title" style="margin-bottom:10px;">Online Booking</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:0 0 14px;">
    Turn this off and the public website stops taking online bookings — the "Book Now" menu item becomes
    "Coming Soon" and the booking page explains it's not open yet. Walk-in bookings at the office are never
    affected either way.
  </p>
  <div style="display:flex; align-items:center; justify-content:space-between; gap:16px; padding:14px 16px; background:var(--admin-bg-soft, #f5f7fb); border-radius:10px;">
    <div>
      <strong style="font-size:0.9rem;">Online booking is currently</strong>
      <?php if ($onlineBookingEnabled): ?>
        <span style="color:var(--admin-green); font-weight:700;">ON</span>
      <?php else: ?>
        <span style="color:var(--admin-pink, #d33); font-weight:700;">OFF — showing "Coming Soon"</span>
      <?php endif; ?>
    </div>
    <form method="post" action="/admin/settings/online-booking" onsubmit="return confirm('<?= $onlineBookingEnabled ? 'Turn OFF online booking? The public site will show Coming Soon instead.' : 'Turn ON online booking? Customers will be able to book seats online again.' ?>');">
      <?= csrf_field() ?>
      <input type="hidden" name="enabled" value="<?= $onlineBookingEnabled ? '0' : '1' ?>">
      <button type="submit" class="admin-btn" style="<?= $onlineBookingEnabled ? 'background:var(--admin-pink, #d33); border-color:var(--admin-pink, #d33);' : '' ?>">
        Turn <?= $onlineBookingEnabled ? 'Off' : 'On' ?>
      </button>
    </form>
  </div>
</div>

<div class="admin-card" style="margin-bottom:20px; max-width:640px;">
  <div class="admin-card-title" style="margin-bottom:10px;">Google Search Console</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:0 0 14px;">
    To verify this site in <a href="https://search.google.com/search-console" target="_blank" rel="noopener">Google
    Search Console</a>, add it there with the "HTML tag" method — Google gives you a line like
    <code>&lt;meta name="google-site-verification" content="abc123..." /&gt;</code>. Paste just the
    <code>content</code> value below and save; it goes live on every public page immediately, no redeploy needed.
  </p>
  <?php if (!empty($_GET['saved']) && $_GET['saved'] === 'gsc'): ?>
    <div style="background:rgba(34,197,94,0.1); border:1px solid rgba(34,197,94,0.4); color:var(--admin-green, #22c55e); padding:10px 14px; border-radius:8px; font-size:0.84rem; margin-bottom:14px;">Saved.</div>
  <?php endif; ?>
  <form method="post" action="/admin/settings/google-site-verification">
    <?= csrf_field() ?>
    <div class="field" style="margin-bottom:14px;">
      <label>Verification code (the <code>content</code> value only)</label>
      <input type="text" name="code" value="<?= e($googleSiteVerification) ?>" placeholder="e.g. Abc123Def456...">
    </div>
    <button type="submit" class="admin-btn">Save</button>
  </form>
</div>

<div class="admin-card" style="margin-bottom:20px; max-width:640px;">
  <div class="admin-card-title" style="margin-bottom:10px;">"Send Us a Message" Notifications</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:0 0 14px;">
    When someone submits the Contact page's message form, it's texted to this phone number — along with their
    name, phone number and message — so it reaches you even if nobody's watching email. The sender also gets an
    automatic SMS confirming it was received.
  </p>
  <?php if (!empty($_GET['saved']) && $_GET['saved'] === 'contact'): ?>
    <div style="background:rgba(34,197,94,0.1); border:1px solid rgba(34,197,94,0.4); color:var(--admin-green, #22c55e); padding:10px 14px; border-radius:8px; font-size:0.84rem; margin-bottom:14px;">Saved.</div>
  <?php endif; ?>
  <form method="post" action="/admin/settings/contact-notify-phone">
    <?= csrf_field() ?>
    <div class="field" style="margin-bottom:14px;">
      <label>Phone number to receive these messages</label>
      <input type="tel" name="phone" value="<?= e($contactNotifyPhone) ?>" placeholder="07XXXXXXXX">
    </div>
    <button type="submit" class="admin-btn">Save</button>
  </form>
</div>

<div class="admin-card" style="margin-bottom:20px; max-width:640px;">
  <div class="admin-card-title" style="margin-bottom:10px;">Parcel Inquiry Number</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:0 0 14px;">
    Shown at the end of every parcel SMS (booked, arrived, ready for pickup) as the number customers can call to
    inquire about their parcel.
  </p>
  <?php if (!empty($_GET['saved']) && $_GET['saved'] === 'parcel'): ?>
    <div style="background:rgba(34,197,94,0.1); border:1px solid rgba(34,197,94,0.4); color:var(--admin-green, #22c55e); padding:10px 14px; border-radius:8px; font-size:0.84rem; margin-bottom:14px;">Saved.</div>
  <?php endif; ?>
  <form method="post" action="/admin/settings/parcel-inquiry-phone">
    <?= csrf_field() ?>
    <div class="field" style="margin-bottom:14px;">
      <label>Inquiry phone number</label>
      <input type="tel" name="phone" value="<?= e($parcelInquiryPhone) ?>" placeholder="07XXXXXXXX">
    </div>
    <button type="submit" class="admin-btn">Save</button>
  </form>
</div>

<?php if (($_GET['reset'] ?? '') === 'done'): ?>
  <div class="admin-card" style="margin-bottom:20px; max-width:640px; border-color:var(--admin-green);">
    <strong style="color:var(--admin-green);">Reset complete.</strong> Offices, routes, buses, staff, and every
    booking/parcel/expense have been wiped. Admin accounts were kept — go to
    <a href="/admin/offices">Offices</a> to start setting up for real.
  </div>
<?php elseif (($_GET['error'] ?? '') === 'confirm_mismatch'): ?>
  <div class="admin-auth-error" style="max-width:640px; margin-bottom:20px;">
    You didn't type the confirmation phrase exactly — nothing was deleted.
  </div>
<?php elseif (($_GET['error'] ?? '') === 'reset_failed'): ?>
  <div class="admin-auth-error" style="max-width:640px; margin-bottom:20px;">
    The reset failed partway through and was rolled back — nothing was deleted. Try again, or check the server logs.
  </div>
<?php endif; ?>

<div class="admin-card" style="max-width:640px; border-color:var(--admin-pink, #d33);">
  <div class="admin-card-title" style="margin-bottom:10px; color:var(--admin-pink, #d33);">Danger zone — Full Reset</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:0 0 14px;">
    Deletes every office, route (and its stops/bus rotation), bus, staff member, trip, trip passenger, parcel, and
    expense — a completely blank operational slate. <strong>Admin accounts, SMS settings and payment settings are
    not touched.</strong> This cannot be undone — there is no backup button here. Only do this when you're ready to
    set the system up with the real client's offices, routes and fleet.
  </p>
  <form method="post" action="/admin/settings/reset" id="resetForm" onsubmit="return confirm('This permanently deletes every office, route, bus, staff member and booking. Are you absolutely sure?');">
    <?= csrf_field() ?>
    <div class="field" style="margin-bottom:14px;">
      <label>Type <strong>RESET EVERYTHING</strong> to confirm</label>
      <input type="text" name="confirm" id="resetConfirmInput" autocomplete="off" required>
    </div>
    <button type="submit" class="admin-btn" id="resetSubmitBtn" style="background:var(--admin-pink, #d33); border-color:var(--admin-pink, #d33);" disabled>Reset Everything</button>
  </form>
</div>

<script>
document.getElementById('resetConfirmInput').addEventListener('input', function () {
  document.getElementById('resetSubmitBtn').disabled = this.value !== 'RESET EVERYTHING';
});
</script>
