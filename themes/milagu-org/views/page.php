<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var string $blocksHtml */ ?>
<article class="mg-doc-wrap">
  <h1><?= $ctx->e($ctx->page['title'] ?? '') ?></h1>
  <?= $blocksHtml ?>
  <div class="mg-prose"><?= (string) ($ctx->page['html'] ?? '') ?></div>
</article>
