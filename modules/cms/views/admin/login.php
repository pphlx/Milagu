<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Sign in — Milagu</title>
  <link rel="icon" type="image/svg+xml" href="/admin-assets/favicon.svg" data-active-icon="/admin-assets/favicon.svg" data-inactive-icon="/admin-assets/favicon-inactive.svg">
  <script src="/admin-assets/theme-init.js" is:inline></script>
  <script src="/favicon-sync.js" defer is:inline></script>
  <link rel="stylesheet" href="/admin-assets/admin.css">
  
</head>
<body>
  <div class="mlg-auth-wrap">
    
  <div class="mlg-card mlg-auth-card">
    <div style="display:flex;align-items:center;gap:10px;margin-bottom:22px">
      <span class="mlg-mark" aria-hidden="true" style="display:inline-flex">
  <svg width="24" height="24" viewBox="0 0 24 24" fill="none">
    <rect width="24" height="24" rx="6" fill="var(--primary)"/>
    <circle cx="12" cy="12" r="4.2" fill="var(--primary-ink)" fill-opacity="0.24"/>
    <circle cx="12" cy="12" r="2.6" fill="var(--primary-ink)"/>
  </svg>
</span>

      <div>
        <div style="font-size:16px;font-weight:700;letter-spacing:-0.02em;color:var(--ink)">Milagu</div>
        <div class="mlg-muted">Sign in to your workspace</div>
      </div>
    </div>

    <?php if (!empty($error)): ?>
      <div class="mlg-alert-err"><?php echo htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <form method="post" action="/admin/login">
      <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars((string)$csrf, ENT_QUOTES, 'UTF-8'); ?>">
      <label class="mlg-field">
        <span class="mlg-field-label">Email address</span>
        <input class="mlg-input" type="email" name="email" placeholder="you@example.com" required autofocus>
      </label>
      <label class="mlg-field">
        <span class="mlg-field-label">Password</span>
        <input class="mlg-input" type="password" name="password" placeholder="Enter your password" required>
      </label>
      <button class="mlg-btn mlg-btn-primary" type="submit" style="width:100%;padding:10px 14px;margin-top:6px">Sign in</button>
    </form>
  </div>

  </div>
  <script src="/assets/js/bundle.js"></script>
</body>
</html>

