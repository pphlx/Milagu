<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var string $blocksHtml */ ?>
<?= $blocksHtml ?>
<?php if (!empty($ctx->page['html'])): ?>
  <section class="mn-panel mn-prose">
    <?= (string) ($ctx->page['html'] ?? '') ?>
  </section>
<?php endif; ?>
