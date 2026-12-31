<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ ?>
<section class="prose">
  <h1><?= $ctx->e($ctx->page['title'] ?? 'Error') ?></h1>
  <?= (string) ($ctx->page['html'] ?? '') ?>
</section>
