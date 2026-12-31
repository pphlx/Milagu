<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var string $blocksHtml */ ?>
<?= $blocksHtml ?>
<section class="md"><?= (string) ($ctx->page['html'] ?? '') ?></section>
