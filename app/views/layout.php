<?php
/** @var string $content */
$u = current_user();
$p = $_GET['p'] ?? 'dashboard';
$flash = flash();
$nav = [
    'dashboard' => ['Dashboard', 'M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z'],
    'cases' => ['Cases', 'M4 6h16M4 12h16M4 18h10'],
    'new' => ['New screening', 'M12 5v14M5 12h14'],
];
if (can('admin')) {
    $nav['users'] = ['Users', 'M16 11a4 4 0 1 0-8 0 4 4 0 0 0 8 0zM4 21a8 8 0 0 1 16 0'];
    $nav['audit'] = ['Audit log', 'M9 5h10M9 12h10M9 19h10M5 5h.01M5 12h.01M5 19h.01'];
}
$nav['settings'] = ['Setup status', 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z'];
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'Diligence') ?> · ThinkOTB Diligence</title>
<link rel="icon" href="assets/icon.svg" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;900&display=swap">
<link rel="stylesheet" href="assets/app.css?v=<?= APP_VERSION ?>">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
</head>
<body>
<div class="topbar"></div>
<div class="shell">
  <aside class="side">
    <a class="brand" href="<?= url() ?>">
      <?php require APP_DIR . '/views/partials/logo_reversed.php'; ?>
      <span class="brand-sub">Diligence</span>
    </a>
    <nav>
      <?php foreach ($nav as $key => [$label, $icon]): ?>
        <a href="<?= url($key) ?>" class="<?= $p === $key || ($key === 'cases' && $p === 'case') ? 'active' : '' ?>">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="<?= $icon ?>"/></svg>
          <?= e($label) ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="side-foot">
      <div class="me"><strong><?= e($u['name'] ?? '') ?></strong><span><?= e(ucfirst($u['role'] ?? '')) ?></span></div>
      <form method="post" action="<?= url('logout') ?>"><?= csrf_field() ?><button class="link-btn">Sign out</button></form>
    </div>
  </aside>
  <main class="main">
    <?php if ($flash): ?>
      <div class="flash flash-<?= e($flash['type']) ?>"><?= e($flash['msg']) ?></div>
    <?php endif; ?>
    <?= $content ?>
    <footer class="foot">
      <span class="tagline">Consultancy <i>◆</i> Change management <i>◆</i> Leadership <i>◆</i> Advisory</span>
      <span>ThinkOTB Diligence v<?= APP_VERSION ?></span>
    </footer>
  </main>
</div>
<script src="assets/app.js?v=<?= APP_VERSION ?>"></script>
</body>
</html>
