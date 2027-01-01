<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var array<string, mixed> $blockData */ ?>
<section style="margin:28px 0">
  <?php if (!empty($blockData['title'])): ?>
    <h2 style="font-size:1.5rem;letter-spacing:-0.02em;margin:0 0 18px"><?= $ctx->e($blockData['title']) ?></h2>
  <?php endif; ?>
  <div class="mg-grid-3" style="margin-top:0">
    <?php foreach (($blockData['items'] ?? []) as $item): ?>
      <div class="mg-card">
        <h3 class="mg-h3"><?= $ctx->e($item['title'] ?? '') ?></h3>
        <p><?= $ctx->e($item['body'] ?? '') ?></p>
      </div>
    <?php endforeach; ?>
  </div>
</section>
