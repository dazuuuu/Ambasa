<?php $services = $kind === 'services'; ?>
<section class="section <?= $services ? 'section-muted' : '' ?>">
  <div class="container">
    <?php if (!empty($preview)): ?>
      <div class="website-heading">
        <h2><?= $services ? 'Our services' : 'Latest from the blog' ?></h2>
        <a href="/<?= $kind ?>">View all <?= $services ? 'services' : 'posts' ?> →</a>
      </div>
    <?php endif; ?>
    <?php if (!$entries): ?>
      <p><?= $services ? 'Contact our team for service options and current prices.' : 'No articles published yet.' ?></p>
      <a href="/contact">Contact us</a>
    <?php endif; ?>
    <div class="grid-3">
      <?php foreach ($entries as $item): ?>
        <article class="website-card">
          <?php if ($item['image_path']): ?>
            <img loading="lazy" src="<?= e($item['image_path']) ?>" alt="">
          <?php endif; ?>
          <div>
            <?php if ($services): ?>
              <strong>KES <?= number_format($item['price'], 2) ?></strong>
            <?php else: ?>
              <time><?= e(date('j F Y', strtotime($item['published_at']))) ?></time>
            <?php endif; ?>
            <h3><?= e($item['title']) ?></h3>
            <p><?= nl2br(e($item['summary'])) ?><?= !$services && mb_strlen($item['summary']) === 180 ? '…' : '' ?></p>
            <?php if ($services): ?>
              <a href="/contact">Enquire about this service →</a>
            <?php else: ?>
              <a href="/blog/<?= (int) $item['id'] ?>">Read article →</a>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>
