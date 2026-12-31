<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var array<string,mixed> $blockData */ ?>
<section class="mn-hero">
  <span class="mn-chip">PHP 8.3+ &middot; Ahead-of-Time Compiled &middot; Agent-First</span>
  <h1 class="mn-hero-title"><?= $ctx->e($blockData['heading'] ?? '') ?></h1>
  <p class="mn-hero-sub"><?= $ctx->e($blockData['subheading'] ?? '') ?></p>
  <div class="mn-actions">
    <?php if (!empty($blockData['ctaLabel']) && !empty($blockData['ctaUrl'])): ?>
      <a class="mn-btn mn-btn-primary" href="<?= $ctx->safeUrl($blockData['ctaUrl']) ?>"><?= $ctx->e($blockData['ctaLabel']) ?> &rarr;</a>
    <?php endif; ?>
    <a class="mn-btn mn-btn-ghost" href="<?= $ctx->e($ctx->routes['admin'] ?? '/admin') ?>">Open Admin</a>
  </div>
</section>
