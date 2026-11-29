<?php
/** @var string $content */
$u = current_user();
$p = $_GET['p'] ?? 'dashboard';
$flash = flash();
$nav = [
    'dashboard' => ['Command centre', 'M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z'],
    'cases' => ['Case register', 'M4 6h16M4 12h16M4 18h10'],
    'new' => ['New screening', 'M12 5v14M5 12h14'],
];
if (can('admin')) {
    $nav['users'] = ['Users', 'M16 11a4 4 0 1 0-8 0 4 4 0 0 0 8 0zM4 21a8 8 0 0 1 16 0'];
    $nav['audit'] = ['Audit log', 'M9 5h10M9 12h10M9 19h10M5 5h.01M5 12h.01M5 19h.01'];
}
$nav['settings'] = ['System status', 'M12 2v4M12 18v4M4.9 4.9l2.8 2.8M16.3 16.3l2.8 2.8M2 12h4M18 12h4M4.9 19.1l2.8-2.8M16.3 7.7l2.8-2.8'];
$initials = implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim($u['name'] ?? '?')), 0, 2)));
$aiOn = AiAnalyst::configured();
$sanOn = Sanctions::configured();
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#1A1A2E">
<title><?= e($title ?? 'Diligence') ?> · ThinkOTB Diligence</title>
<link rel="icon" href="assets/icon.svg" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800;900&family=JetBrains+Mono:wght@400;500;700&display=swap">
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
    <div class="sys" aria-label="System status">
      <div><span><i class="dot <?= $aiOn ? 'on' : 'off' ?>"></i>AI analyst</span><b><?= $aiOn ? 'ONLINE' : 'OFFLINE' ?></b></div>
      <div><span><i class="dot <?= $sanOn ? 'on' : 'off' ?>"></i>Watchlists</span><b><?= $sanOn ? 'ONLINE' : 'OFF' ?></b></div>
      <div><span><i class="dot on"></i>Web probes</span><b>ONLINE</b></div>
    </div>
    <nav>
      <?php foreach ($nav as $key => [$label, $icon]): ?>
        <a href="<?= url($key) ?>" class="<?= $p === $key || ($key === 'cases' && $p === 'case') ? 'active' : '' ?>">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="<?= $icon ?>"/></svg>
          <?= e($label) ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <button class="kbd-hint" type="button" data-palette>Search anything <span><kbd>Ctrl</kbd> <kbd>K</kbd></span></button>
    <div class="side-foot">
      <div class="me"><span class="avatar"><?= e(strtoupper($initials)) ?></span><div><strong><?= e($u['name'] ?? '') ?></strong><span><?= e(ucfirst($u['role'] ?? '')) ?></span></div></div>
      <form method="post" action="<?= url('logout') ?>"><?= csrf_field() ?><button class="link-btn">Sign out</button></form>
    </div>
  </aside>
  <main class="main">
    <div class="strip">
      <span class="crumbs">THINKOTB://DILIGENCE/<?= e(strtoupper($p)) ?></span>
      <span class="clock" data-clock><?= e(date('D j M Y · H:i:s')) ?></span>
    </div>
    <?= $content ?>
    <footer class="foot">
      <span class="tagline">Consultancy <i>◆</i> Change management <i>◆</i> Leadership <i>◆</i> Advisory</span>
      <span>THINKOTB DILIGENCE v<?= APP_VERSION ?></span>
    </footer>
  </main>
</div>

<div class="toasts" aria-live="polite">
  <?php if ($flash): ?><div class="toast toast-<?= e($flash['type']) ?>" data-autohide><?= e($flash['msg']) ?></div><?php endif; ?>
</div>

<div class="palette" role="dialog" aria-modal="true" aria-label="Search">
  <div class="palette-box">
    <input type="search" placeholder="Search cases, or type a command…" autocomplete="off" aria-label="Search">
    <ul class="palette-list"></ul>
    <div class="palette-foot"><span><kbd>↑</kbd> <kbd>↓</kbd> navigate</span><span><kbd>Enter</kbd> open</span><span><kbd>Esc</kbd> close</span></div>
  </div>
</div>
<script>window.OTB = { canEdit: <?= can('edit') ? 'true' : 'false' ?>, isAdmin: <?= can('admin') ? 'true' : 'false' ?> };</script>
<script src="assets/app.js?v=<?= APP_VERSION ?>"></script>
</body>
</html>
