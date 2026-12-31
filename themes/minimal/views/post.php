<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ ?>
<article class="md">
  <a class="back" href="<?= $ctx->e($ctx->routes['blog']) ?>">&larr; All posts</a>
  <h1><?= $ctx->e($ctx->page['title'] ?? '') ?></h1>
  <?= (string) ($ctx->page['html'] ?? '') ?>
</article>
