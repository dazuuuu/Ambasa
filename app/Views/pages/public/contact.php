<?php
/** @var string|null $status */
/** @var array $old */
$status = $status ?? null;
$old = $old ?? [];
?>
<section class="hero hero-page">
  <div class="container">
    <div class="breadcrumb"><a href="/">Home</a> &rsaquo; Contact</div>
    <h1>Contact Us</h1>
    <p>Questions about a booking, a route, or a group charter? We're here to help.</p>
  </div>
</section>

<section class="section">
  <div class="container">
    <div class="contact-grid reveal">
      <div>
        <div class="contact-cards">
          <div class="contact-card">
            <div class="icon">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 12-9 12s-9-5-9-12a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
            </div>
            <div>
              <h4>Head Office</h4>
              <p>Ambasa Liner Stage, Mirema Road, Nairobi, Kenya</p>
            </div>
          </div>
          <div class="contact-card">
            <div class="icon">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.8 19.8 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.9.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
            </div>
            <div>
              <h4>Call Us</h4>
              <p>+254 700 111 555 &mdash; Mon to Sun, 6am to 9pm</p>
            </div>
          </div>
          <div class="contact-card">
            <div class="icon">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16v16H4z" stroke="none"/><path d="M22 6l-10 7L2 6"/><rect x="2" y="4" width="20" height="16" rx="2"/></svg>
            </div>
            <div>
              <h4>Email Us</h4>
              <p>info@ambasaliners.com</p>
            </div>
          </div>
        </div>
        <div class="map-frame"></div>
      </div>

      <div class="form-card">
        <h3 style="margin-top:0; text-transform:uppercase;">Send a message</h3>

        <?php if ($status === 'success'): ?>
          <p class="form-status success">Thanks<?= isset($old['name']) && $old['name'] !== '' ? ', ' . e(explode(' ', $old['name'])[0]) : '' ?> &mdash; your message has been received. We'll contact you shortly.</p>
        <?php elseif ($status === 'error'): ?>
          <p class="form-status error">Please fill in your name, a valid phone number (07XXXXXXXX) and a message.</p>
        <?php endif; ?>

        <form id="contactForm" method="post" action="/contact" novalidate>
          <div class="form-row">
            <div class="field">
              <label for="name">Full name</label>
              <input type="text" id="name" name="name" value="<?= old($old, 'name') ?>" required>
            </div>
            <div class="field">
              <label for="phone">Phone number</label>
              <input type="tel" id="phone" name="phone" value="<?= old($old, 'phone') ?>" placeholder="07XXXXXXXX" required>
            </div>
          </div>
          <div class="field">
            <label for="subject">Subject</label>
            <input type="text" id="subject" name="subject" value="<?= old($old, 'subject') ?>" placeholder="Booking question, charter request, etc.">
          </div>
          <div class="field">
            <label for="message">Message</label>
            <textarea id="message" name="message" required><?= old($old, 'message') ?></textarea>
          </div>
          <button type="submit" class="btn btn-accent">Send message</button>
        </form>
      </div>
    </div>
  </div>
</section>
