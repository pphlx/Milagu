<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var array<string,mixed> $blockData */ ?>
<section class="ed-hero">
  <span class="ed-eyebrow">Modular PHP &middot; Zero Node Runtime</span>
  <h1 class="ed-hero-title"><?= $ctx->e($blockData['heading'] ?? '') ?></h1>
  <p class="ed-hero-sub"><?= $ctx->e($blockData['subheading'] ?? '') ?></p>
  <div class="ed-hero-actions">
    <?php if (!empty($blockData['ctaLabel']) && !empty($blockData['ctaUrl'])): ?>
      <a class="ed-btn ed-btn-primary" href="<?= $ctx->safeUrl($blockData['ctaUrl']) ?>"><?= $ctx->e($blockData['ctaLabel']) ?> &rarr;</a>
    <?php endif; ?>
    <a class="ed-btn ed-btn-secondary" href="<?= $ctx->e($ctx->routes['admin'] ?? '/admin') ?>">Open Admin</a>
  </div>
</section>
