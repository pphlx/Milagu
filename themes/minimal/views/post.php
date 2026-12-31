<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ ?>
<article class="mn-article">
  <a class="mn-back" href="<?= $ctx->e($ctx->routes['blog']) ?>">&larr; All posts</a>
  <h1><?= $ctx->e($ctx->page['title'] ?? '') ?></h1>
  <?php if (!empty($ctx->page['published_at'])): ?>
    <p class="mn-date"><?= $ctx->e(gmdate('Y-m-d', strtotime((string) $ctx->page['published_at']) ?: time())) ?></p>
  <?php endif; ?>
  <div class="mn-prose"><?= (string) ($ctx->page['html'] ?? '') ?></div>
</article>
