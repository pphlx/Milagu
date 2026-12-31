<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ ?>
<article class="prose">
  <p class="eyebrow"><a href="<?= $ctx->e($ctx->routes['blog']) ?>">&larr; Blog</a></p>
  <h1><?= $ctx->e($ctx->page['title'] ?? '') ?></h1>
  <?= (string) ($ctx->page['html'] ?? '') ?>
</article>
