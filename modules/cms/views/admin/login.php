<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Sign In — Milagu</title>
  <link rel="stylesheet" href="/admin-assets/admin.css">
  
</head>
<body>
  <div class="mlg-auth-wrap">
    
  <div class="mlg-card mlg-auth-card">
    <div style="display:flex;align-items:center;gap:10px;margin-bottom:20px">
      <span class="mlg-mark" aria-hidden="true">
  <svg width="24" height="24" viewBox="0 0 24 24" fill="none">
    <rect width="24" height="24" rx="7" fill="url(#mlgGrad)"/>
    <circle cx="12" cy="12" r="4.5" fill="#082f49" fill-opacity="0.35"/>
    <circle cx="12" cy="12" r="3" fill="#ffffff"/>
    <circle cx="10.8" cy="10.8" r="1" fill="#7dd3fc"/>
    <defs>
      <linearGradient id="mlgGrad" x1="0" y1="0" x2="24" y2="24" gradientUnits="userSpaceOnUse">
        <stop stop-color="#38bdf8"/>
        <stop offset="1" stop-color="#0284c7"/>
      </linearGradient>
    </defs>
  </svg>
</span>

      <div>
        <div style="font-size:18px;font-weight:700;letter-spacing:-0.02em">Milagu</div>
        <div class="mlg-muted">Admin Console</div>
      </div>
    </div>

    <?php if (!empty($error)): ?>
      <div class="mlg-alert-err"><?php echo htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <form method="post" action="/admin/login">
      <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars((string)$csrf, ENT_QUOTES, 'UTF-8'); ?>">
      <label class="mlg-field">
        <span class="mlg-field-label">Email</span>
        <input class="mlg-input" type="email" name="email" placeholder="you@example.com" required autofocus>
      </label>
      <label class="mlg-field">
        <span class="mlg-field-label">Password</span>
        <input class="mlg-input" type="password" name="password" placeholder="••••••••••" required>
      </label>
      <button class="mlg-btn mlg-btn-primary" type="submit" style="width:100%;padding:10px 14px;margin-top:4px">Sign In</button>
    </form>
  </div>

  </div>
  <script src="/assets/js/bundle.js"></script>
</body>
</html>

