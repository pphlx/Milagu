<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var array<string,mixed> $blockData */ ?>
<section class="mn-features">
  <h2 class="mn-section-title"><?= $ctx->e($blockData['title'] ?? '') ?></h2>
  <div class="mn-grid">
    <?php foreach ((array) ($blockData['items'] ?? []) as $item): ?>
      <div class="mn-card">
        <h3><?= $ctx->e($item['title'] ?? '') ?></h3>
        <p><?= $ctx->e($item['body'] ?? '') ?></p>
      </div>
    <?php endforeach; ?>
  </div>
</section>
