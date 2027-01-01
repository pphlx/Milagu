<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var string $blocksHtml */ ?>
<?php if (!empty($ctx->page['fullBleed'])): ?>
<section class="mg-app-bleed">
  <?= $blocksHtml ?>
  <?= (string) ($ctx->page['html'] ?? '') ?>
</section>
<?php elseif (!empty($ctx->page['wide'])): ?>
<section class="mg-app-wrap">
  <?= $blocksHtml ?>
  <?= (string) ($ctx->page['html'] ?? '') ?>
</section>
<?php else: ?>
<article class="mg-doc-wrap">
  <h1><?= $ctx->e($ctx->page['title'] ?? '') ?></h1>
  <?= $blocksHtml ?>
  <div class="mg-prose"><?= (string) ($ctx->page['html'] ?? '') ?></div>
</article>
<?php endif; ?>
