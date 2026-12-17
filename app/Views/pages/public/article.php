<article class="website-article container">
  <a href="/blog">← All articles</a>
  <h1><?= e($post['title']) ?></h1>
  <time><?= e(date('j F Y', strtotime($post['published_at']))) ?></time>
  <?php if ($post['image_path']): ?><img src="<?= e($post['image_path']) ?>" alt=""><?php endif; ?>
  <p><?= nl2br(e($post['body'])) ?></p>
</article>
