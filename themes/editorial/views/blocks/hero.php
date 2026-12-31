<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var array<string,mixed> $blockData */ ?>
<section class="hero">
  <h1><?= $ctx->e($blockData['heading'] ?? '') ?></h1>
  <p><?= $ctx->e($blockData['subheading'] ?? '') ?></p>
  <?php if (!empty($blockData['ctaLabel']) && !empty($blockData['ctaUrl'])): ?>
    <a class="cta" href="<?= $ctx->e($blockData['ctaUrl']) ?>"><?= $ctx->e($blockData['ctaLabel']) ?> &rarr;</a>
  <?php endif; ?>
</section>
