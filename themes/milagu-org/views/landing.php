<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var string $blocksHtml */ ?>
<section class="mg-section" style="border-top:0;padding-top:56px">
  <div class="mg-container">
    <?= $blocksHtml ?>
    <?php if (!empty($ctx->page['html'])): ?>
      <div class="mg-prose" style="max-width:820px">
        <?= (string) ($ctx->page['html'] ?? '') ?>
      </div>
    <?php endif; ?>
  </div>
</section>
