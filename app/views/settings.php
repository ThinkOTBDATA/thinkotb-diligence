<?php
$title = 'Setup status';
$items = [
    ['AI research and scoring (Anthropic Claude)', AiAnalyst::configured(), 'Add <code>anthropic.api_key</code> to the config file. Without it, scores use automated checks only.'],
    ['Sanctions and PEP screening (OpenSanctions)', Sanctions::configured(), 'Add <code>opensanctions.api_key</code> to the config file. Commercial use needs an OpenSanctions licence.'],
    ['Document storage writable', is_writable(STORAGE_DIR . '/uploads'), 'Make <code>storage/uploads</code> writable (755).'],
    ['HTTPS', (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'), 'Enable Let\'s Encrypt for the subdomain in SiteGround Site Tools > Security > SSL Manager, then turn on HTTPS Enforce.'],
];
$lastCron = @file_get_contents(STORAGE_DIR . '/logs/cron.last');
?>
<header class="page-head reveal"><div><p class="eyebrow">System</p><h1>Setup status</h1></div></header>
<section class="card reveal" style="animation-delay:.1s">
  <ul class="checks">
    <?php foreach ($items as [$label, $ok, $help]): ?>
      <li class="chk-<?= $ok ? 'pass' : 'warn' ?>"><span class="chk-dot"></span><div><strong><?= e($label) ?></strong><p><?= $ok ? 'Ready.' : $help ?></p></div></li>
    <?php endforeach; ?>
    <li class="chk-<?= $lastCron ? 'pass' : 'warn' ?>"><span class="chk-dot"></span><div><strong>Scheduled re-screening (cron)</strong><p><?= $lastCron ? 'Last ran ' . e(fmt_date($lastCron, true)) . '.' : 'Not run yet. Add a cron job in Site Tools > Devs > Cron Jobs: <code>php ' . e(APP_ROOT) . '/cron.php</code> every hour.' ?></p></div></li>
  </ul>
  <p class="muted small">Config file: <?= e(config_path() ?? 'missing') ?> · Model: <?= e(config('anthropic.model', 'claude-opus-5-5')) ?> · Research profile: <?= e(AiAnalyst::profile()['name']) ?><?= config('anthropic.fast_mode', false) ? ' + fast mode' : '' ?> · PHP <?= PHP_VERSION ?></p>
</section>
