<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var string $blocksHtml */ ?>
<article class="prose">
  <h1><?= $ctx->e($ctx->page['title'] ?? '') ?></h1>
  <?= $blocksHtml ?>
  <?= (string) ($ctx->page['html'] ?? '') ?>
</article>
