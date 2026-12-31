<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var string $blocksHtml */ ?>
<?= $blocksHtml ?>
<article class="prose"><?= (string) ($ctx->page['html'] ?? '') ?></article>
