<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var array<string,mixed> $blockData */ ?>
<section class="ed-features">
  <div class="ed-section-head">
    <h2><?= $ctx->e($blockData['title'] ?? '') ?></h2>
  </div>
  <div class="ed-feature-grid">
    <?php foreach ((array) ($blockData['items'] ?? []) as $i => $item): ?>
      <div class="ed-feature-card">
        <span class="ed-feature-num">0<?= (int) $i + 1 ?></span>
        <h3><?= $ctx->e($item['title'] ?? '') ?></h3>
        <p><?= $ctx->e($item['body'] ?? '') ?></p>
      </div>
    <?php endforeach; ?>
  </div>
</section>
