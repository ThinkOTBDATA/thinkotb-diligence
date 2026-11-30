<?php
$title = 'Setup status';
$items = [
    ['AI research and scoring (Anthropic Claude)', AiAnalyst::configured(), 'Add <code>anthropic.api_key</code> to the config file. Without it, scores use automated checks only.'],
    ['Sanctions and PEP screening (OpenSanctions)', Sanctions::configured(), 'Add <code>opensanctions.api_key</code> to the config file. Commercial use needs an OpenSanctions licence.'],
    ['Directorships and shareholdings of people (UK Companies House)', Appointments::companiesHouseConfigured(), 'Recommended and free. Paste a Companies House API key in the box below so every screening of a person looks up their UK directorships, ownership (PSC) and disqualifications, and UK companies get their officers and owners.'],
    ['Registry records and directors (OpenCorporates)', Registries::openCorporatesConfigured(), 'Optional. Add <code>registries.opencorporates_token</code> to the config file to pull each company\'s registry record and current directors automatically. VAT (EU VIES) and LEI (GLEIF) checks run without a key.'],
    ['Email notifications', Notifier::enabled() && (config('notify.smtp.host') || function_exists('mail')), 'Set <code>notify.smtp</code> in the config file (a mailbox on your domain) so completion emails are delivered reliably.'],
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
  <?php if (can('admin')): ?>
  <form method="post" action="<?= url('settings') ?>" class="form-grid" style="margin:14px 0" autocomplete="off">
    <?= csrf_field() ?><input type="hidden" name="action" value="save_keys">
    <label>Companies House API key <?= Appointments::companiesHouseConfigured() ? '<small class="muted">(saved; paste a new one to replace it)</small>' : '' ?>
      <input name="companies_house_key" type="password" placeholder="e.g. 1a2b3c4d-...." spellcheck="false"></label>
    <label>OpenCorporates API token (optional) <?= Registries::openCorporatesConfigured() ? '<small class="muted">(saved)</small>' : '' ?>
      <input name="opencorporates_token" type="password" spellcheck="false"></label>
    <div class="form-actions"><button class="btn btn-primary">Save keys</button></div>
  </form>
  <form method="post" action="<?= url('settings') ?>" class="form-actions" style="margin:14px 0">
    <?= csrf_field() ?><input type="hidden" name="action" value="test_email">
    <button class="btn">Send me a test email</button>
    <span class="muted small">Sending via <?= config('notify.smtp.host') ? e('SMTP ' . config('notify.smtp.host')) : 'PHP mail()' ?> · completion emails go to the case owner<?= config('notify.emails') ? ' and ' . e(implode(', ', (array) config('notify.emails'))) : '' ?></span>
  </form>
  <?php endif; ?>
  <p class="muted small">Config file: <?= e(config_path() ?? 'missing') ?> · Scoring model: <?= e(AiAnalyst::model()) ?> · Research model: <?= e(AiAnalyst::researchModel()) ?> · Research profile: <?= e(AiAnalyst::profile()['name']) ?><?= config('anthropic.fast_mode', false) ? ' + fast mode' : '' ?> · PHP <?= PHP_VERSION ?></p>
</section>
