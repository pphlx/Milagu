<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ ?>
<article class="ed-article">
  <a class="ed-back" href="<?= $ctx->e($ctx->routes['blog']) ?>">&larr; Back to Blog</a>
  <h1 class="ed-article-title"><?= $ctx->e($ctx->page['title'] ?? '') ?></h1>
  <?php if (!empty($ctx->page['published_at'])): ?>
    <p class="ed-date">Published <?= $ctx->e(gmdate('F j, Y', strtotime((string) $ctx->page['published_at']) ?: time())) ?></p>
  <?php endif; ?>
  <div class="ed-prose"><?= (string) ($ctx->page['html'] ?? '') ?></div>
</article>
