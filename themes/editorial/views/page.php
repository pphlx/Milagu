<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var string $blocksHtml */ ?>
<article class="ed-article">
  <h1 class="ed-article-title"><?= $ctx->e($ctx->page['title'] ?? '') ?></h1>
  <?= $blocksHtml ?>
  <div class="ed-prose"><?= (string) ($ctx->page['html'] ?? '') ?></div>
</article>
