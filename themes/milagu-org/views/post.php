<?php
declare(strict_types=1);
/** @var \Milagu\Core\Contract\ViewContext $ctx */
/** @var string $blocksHtml */
$related = is_array($ctx->page['related'] ?? null) ? $ctx->page['related'] : [];
$readMinutes = (int) ($ctx->page['read_minutes'] ?? 0);
$authorName = trim((string) ($ctx->page['author_name'] ?? ''));
if ($authorName === '' || str_contains($authorName, '@')) {
    $authorName = (string) ($ctx->site['name'] ?? 'Milagu') . ' Team';
}
$authorInitial = strtoupper(substr($authorName, 0, 1));
$leftLinks = $ctx->menu('sidebar_left');
$rightLinks = $ctx->menu('sidebar_right');
$ctaUrl = !empty($rightLinks[0]['url']) ? $ctx->safeUrl((string) $rightLinks[0]['url']) : '/docs';
?>
<div class="mg-post-shell">
  <div class="mg-container">
    <div class="mg-post-grid">
      <!-- Left Sticky Rail: Auto Table of Contents + Quick Links -->
      <aside class="mg-rail mg-rail-left" aria-label="Article contents and quick links">
        <div class="mg-rail-sticky">
          <div class="mg-toc-box" data-mg-toc-wrap hidden>
            <div class="mg-rail-title">Contents</div>
            <nav class="mg-toc" data-mg-toc aria-label="Table of contents"></nav>
          </div>

          <?php if (!empty($leftLinks)): ?>
            <div class="mg-rail-section">
              <div class="mg-rail-title">Quick Links</div>
              <ul class="mg-rail-links">
                <?php foreach ($leftLinks as $link): ?>
                  <li><a href="<?= $ctx->safeUrl((string) ($link['url'] ?? '#')) ?>"><?= $ctx->e($link['label'] ?? '') ?></a></li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>
        </div>
      </aside>

      <!-- Center Reading Column -->
      <article class="mg-post-main">
        <div class="mg-post-header">
          <a class="mg-back" href="<?= $ctx->e($ctx->routes['blog'] ?? '/blog') ?>">&larr; All Articles</a>
          <h1 class="mg-post-title"><?= $ctx->e($ctx->page['title'] ?? '') ?></h1>
          <?php if (!empty($ctx->page['excerpt'])): ?>
            <p class="mg-post-excerpt"><?= $ctx->e($ctx->page['excerpt']) ?></p>
          <?php endif; ?>
          <div class="mg-post-meta">
            <span><?= $ctx->e($authorName) ?></span>
            <?php if (!empty($ctx->page['published_at'])): ?>
              <span aria-hidden="true">&middot;</span>
              <span><?= $ctx->e(substr((string) $ctx->page['published_at'], 0, 10)) ?></span>
            <?php endif; ?>
            <?php if ($readMinutes > 0): ?>
              <span aria-hidden="true">&middot;</span>
              <span><?= $readMinutes ?> min read</span>
            <?php endif; ?>
          </div>
        </div>

        <?= $blocksHtml ?>

        <div class="mg-prose" data-mg-article-body><?= (string) ($ctx->page['html'] ?? '') ?></div>

        <!-- Author Card -->
        <section class="mg-author-card" aria-label="Post author">
          <div class="mg-author-avatar" aria-hidden="true"><?= $ctx->e($authorInitial) ?></div>
          <div class="mg-author-body">
            <span class="mg-author-label">Post by</span>
            <strong class="mg-author-name"><?= $ctx->e($authorName) ?></strong>
            <p class="mg-author-bio">
              Writing about fast, modular PHP applications, security architecture, and practical self-hosting on <?= $ctx->e($ctx->site['name'] ?? 'Milagu') ?>.
            </p>
          </div>
        </section>

        <!-- Relevant / Related Reads -->
        <?php if (!empty($related)): ?>
          <section class="mg-related" aria-label="Keep learning">
            <div class="mg-related-head">
              <h2>Keep reading</h2>
              <a href="<?= $ctx->e($ctx->routes['blog'] ?? '/blog') ?>">Browse all &rarr;</a>
            </div>
            <div class="mg-related-grid">
              <?php foreach ($related as $rel): ?>
                <a class="mg-related-card" href="/blog/<?= $ctx->e($rel['slug'] ?? '') ?>">
                  <?php if (!empty($rel['published_at'])): ?>
                    <span class="mg-related-date"><?= $ctx->e(substr((string) $rel['published_at'], 0, 10)) ?></span>
                  <?php endif; ?>
                  <h3><?= $ctx->e($rel['title'] ?? '') ?></h3>
                  <?php if (!empty($rel['excerpt'])): ?>
                    <p><?= $ctx->e($rel['excerpt']) ?></p>
                  <?php endif; ?>
                </a>
              <?php endforeach; ?>
            </div>
          </section>
        <?php endif; ?>

        <!-- Newsletter Signup Card (hidden cleanly when disabled in site/.env) -->
        <?php if ($ctx->site['newsletter_enabled'] ?? true): ?>
          <section class="mg-newsletter-card" id="newsletter" aria-label="Newsletter signup">
            <div>
              <h2>Get new posts in your inbox</h2>
              <p>Practical guides on building fast PHP web apps, security updates, and Milagu releases. Zero spam.</p>
            </div>
            <form class="mg-newsletter-form" method="post" action="/newsletter/subscribe">
              <input type="hidden" name="_csrf" value="<?= $ctx->e($ctx->csrf) ?>">
              <input type="hidden" name="source" value="<?= $ctx->e((string) ($ctx->page['slug'] ?? 'blog')) ?>">
              <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="mg-hp" aria-hidden="true">
              <input type="email" name="email" placeholder="you@example.com" required aria-label="Email address">
              <button class="mg-btn mg-btn-highlight" type="submit">Subscribe</button>
            </form>
          </section>
        <?php endif; ?>
      </article>

      <!-- Right Sticky Rail: Configurable Offer/CTA + Quick Links + Ad Slot -->
      <aside class="mg-rail mg-rail-right" aria-label="Featured links and offers">
        <div class="mg-rail-sticky">
          <div class="mg-cta-card">
            <div class="mg-cta-card-title"><?= $ctx->e($ctx->token('blogCtaHeading', 'Build on Milagu')) ?></div>
            <p class="mg-cta-card-body"><?= $ctx->e($ctx->token('blogCtaBody', 'Fast modular PHP apps on shared hosting, Docker, or VPS.')) ?></p>
            <a class="mg-btn mg-btn-highlight mg-btn-sm" style="width:100%" href="<?= $ctaUrl ?>"><?= $ctx->e($ctx->token('blogCtaButton', 'Get Started')) ?></a>
          </div>

          <?php if (!empty($rightLinks)): ?>
            <div class="mg-rail-section">
              <div class="mg-rail-title">Resources</div>
              <ul class="mg-rail-links">
                <?php foreach ($rightLinks as $link): ?>
                  <li><a href="<?= $ctx->safeUrl((string) ($link['url'] ?? '#')) ?>"><?= $ctx->e($link['label'] ?? '') ?></a></li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>

          <div class="mg-ad-slot" data-slot="sidebar_right_ad" aria-label="Sponsored slot">
            <span class="mg-ad-label">Sponsor / Offer Slot</span>
            <p>Reserve this space for ads, newsletter signup, or product offers.</p>
          </div>
        </div>
      </aside>
    </div>
  </div>
</div>
