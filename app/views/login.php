<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign in · ThinkOTB Diligence</title>
<link rel="icon" href="assets/icon.svg" type="image/svg+xml">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;900&display=swap">
<link rel="stylesheet" href="assets/app.css?v=<?= APP_VERSION ?>">
</head>
<body class="auth">
<div class="topbar"></div>
<div class="auth-wrap">
  <div class="auth-panel">
    <div class="auth-brand"><?php $markSize = 48; require APP_DIR . '/views/partials/logo.php'; ?></div>
    <h1>Diligence</h1>
    <p class="muted">Verify companies, individuals and websites. Evidence-led Trust Scores for confident decisions.</p>
    <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="<?= url('login') ?>" class="stack">
      <?= csrf_field() ?>
      <label>Email<input type="email" name="email" required autofocus autocomplete="username" value="<?= e($_POST['email'] ?? '') ?>"></label>
      <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
      <button class="btn btn-primary btn-block">Sign in</button>
    </form>
  </div>
  <div class="auth-side">
    <p class="eyebrow">Think Outside The Box</p>
    <h2>Know who you are dealing with.</h2>
    <ul class="diamonds">
      <li>Sanctions, PEP and adverse media screening</li>
      <li>Website and cyber risk checks</li>
      <li>AI research with cited sources</li>
      <li>Audit-ready reports and decisions</li>
    </ul>
  </div>
</div>
</body>
</html>
