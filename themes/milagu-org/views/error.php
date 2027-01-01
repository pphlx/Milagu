<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ ?>
<section class="mg-doc-wrap" style="text-align:center;padding:110px 24px">
  <span class="mg-eyebrow">404</span>
  <h1 style="margin-top:14px"><?= $ctx->e($ctx->page['title'] ?? 'Page not found') ?></h1>
  <p style="color:var(--mg-ink-soft);margin:0 auto 24px;max-width:460px">The page you are looking for doesn&rsquo;t exist or may have moved.</p>
  <a class="mg-btn mg-btn-primary" href="<?= $ctx->e($ctx->routes['home'] ?? '/') ?>">Return Home</a>
</section>
