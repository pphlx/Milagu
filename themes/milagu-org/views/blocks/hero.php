<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var array<string, mixed> $blockData */ ?>
<section class="mg-block-hero">
  <h2><?= $ctx->e($blockData['heading'] ?? '') ?></h2>
  <?php if (!empty($blockData['subheading'])): ?>
    <p class="mg-lead"><?= $ctx->e($blockData['subheading']) ?></p>
  <?php endif; ?>
  <?php if (!empty($blockData['ctaLabel']) && !empty($blockData['ctaUrl'])): ?>
    <div style="margin-top:20px">
      <a class="mg-btn mg-btn-primary" href="<?= $ctx->safeUrl((string) $blockData['ctaUrl']) ?>"><?= $ctx->e($blockData['ctaLabel']) ?></a>
    </div>
  <?php endif; ?>
</section>
