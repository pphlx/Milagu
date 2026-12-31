<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var array<string,mixed> $blockData */ ?>
<section class="features">
  <h2><?= $ctx->e($blockData['title'] ?? '') ?></h2>
  <div class="feature-grid">
    <?php foreach ((array) ($blockData['items'] ?? []) as $item): ?>
      <div class="feature-card">
        <h3><?= $ctx->e($item['title'] ?? '') ?></h3>
        <p><?= $ctx->e($item['body'] ?? '') ?></p>
      </div>
    <?php endforeach; ?>
  </div>
</section>
