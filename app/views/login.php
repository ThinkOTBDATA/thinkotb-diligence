<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#1A1A2E">
<title>Sign in · ThinkOTB Diligence</title>
<link rel="icon" href="assets/icon.svg" type="image/svg+xml">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800;900&family=JetBrains+Mono:wght@400;500&display=swap">
<link rel="stylesheet" href="assets/app.css?v=<?= APP_VERSION ?>">
</head>
<body class="auth">
<canvas id="net" aria-hidden="true"></canvas>
<div class="topbar"></div>
<div class="auth-wrap">
  <div class="auth-panel reveal">
    <div class="auth-brand"><?php $markSize = 48; $markBox = '#FFFFFF'; $markFill = '#1A1A2E'; require APP_DIR . '/views/partials/mark.php'; ?><span class="wordmark"><span class="w-think on-navy">THINK</span><span class="w-otb">OTB</span></span></div>
    <p class="eyebrow">Secure access</p>
    <h1>Diligence</h1>
    <p class="muted">Verify companies, individuals and websites. Evidence-led Trust Scores for confident decisions.</p>
    <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="<?= url('login') ?>" class="stack">
      <?= csrf_field() ?>
      <label>Email<input type="email" name="email" required autofocus autocomplete="username" value="<?= e($_POST['email'] ?? '') ?>"></label>
      <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
      <button class="btn btn-primary btn-block">Authenticate</button>
    </form>
  </div>
  <div class="auth-side">
    <p class="eyebrow reveal" style="animation-delay:.2s">Think Outside The Box</p>
    <h2 class="reveal" style="animation-delay:.3s">Know who you're <em class="typed" data-typed='["dealing with.","partnering with.","paying.","trusting."]'>dealing with.</em></h2>
    <ul class="diamonds reveal" style="animation-delay:.45s">
      <li>Sanctions, PEP and adverse media screening</li>
      <li>Live website and cyber risk probes</li>
      <li>AI research agent with cited sources</li>
      <li>Audit-ready reports and decisions</li>
    </ul>
  </div>
</div>
<script src="assets/app.js?v=<?= APP_VERSION ?>"></script>
</body>
</html>
