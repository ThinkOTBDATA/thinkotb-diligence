<?php $title = 'Dashboard'; ?>
<header class="page-head">
  <div><p class="eyebrow">Overview</p><h1>Dashboard</h1></div>
  <?php if (can('edit')): ?><a class="btn btn-primary" href="<?= url('new') ?>">New screening</a><?php endif; ?>
</header>

<section class="tiles">
  <div class="tile"><span>Total cases</span><strong><?= (int) ($stats['total'] ?? 0) ?></strong></div>
  <div class="tile"><span>Awaiting decision</span><strong><?= (int) ($stats['open_cases'] ?? 0) ?></strong></div>
  <div class="tile"><span>High risk</span><strong class="<?= ($stats['high_risk'] ?? 0) > 0 ? 'text-red' : '' ?>"><?= (int) ($stats['high_risk'] ?? 0) ?></strong></div>
  <div class="tile"><span>Average Trust Score</span><strong><?= $stats['avg_score'] !== null ? round((float) $stats['avg_score']) . '%' : '—' ?></strong></div>
</section>

<div class="grid-2">
  <section class="card">
    <h2>Risk distribution</h2>
    <?php $total = max(1, array_sum($dist)); $labels = ['low' => 'Low (80–100%)', 'moderate' => 'Moderate (60–79%)', 'elevated' => 'Elevated (40–59%)', 'high' => 'High (under 40%)', 'pending' => 'Pending']; ?>
    <div class="bars">
      <?php foreach ($labels as $k => $l): ?>
        <a class="bar-row" href="<?= url('cases', ['band' => $k]) ?>">
          <span class="bar-label"><?= e($l) ?></span>
          <span class="bar-track"><span class="bar-fill band-<?= $k ?>" style="width:<?= round(100 * $dist[$k] / $total) ?>%"></span></span>
          <span class="bar-n"><?= (int) $dist[$k] ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <div class="type-split">
      <?php foreach (['company' => 'Companies', 'individual' => 'Individuals', 'website' => 'Websites'] as $k => $l): ?>
        <a href="<?= url('cases', ['type' => $k]) ?>"><strong><?= (int) ($byType[$k] ?? 0) ?></strong><span><?= $l ?></span></a>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="card">
    <div class="card-head"><h2>Alerts</h2>
      <?php if ($alerts): ?><form method="post" action="<?= url('alerts') ?>"><?= csrf_field() ?><button class="link-btn">Mark all read</button></form><?php endif; ?>
    </div>
    <?php if (!$alerts): ?><p class="empty">No new alerts. Score drops and critical findings show up here.</p><?php endif; ?>
    <ul class="alerts">
      <?php foreach ($alerts as $a): ?>
        <li class="sev-<?= e($a['severity']) ?>"><a href="<?= url('case', ['id' => $a['case_id']]) ?>"><?= e($a['message']) ?></a><small><?= e(fmt_date($a['created_at'], true)) ?></small></li>
      <?php endforeach; ?>
    </ul>
    <h3 class="mt">Re-screening due in 7 days</h3>
    <?php if (!$due): ?><p class="empty">Nothing due. Turn on monitoring from a case to schedule re-screening.</p><?php endif; ?>
    <ul class="plain">
      <?php foreach ($due as $d): ?><li><a href="<?= url('case', ['id' => $d['id']]) ?>"><?= e($d['name']) ?></a> <small class="muted"><?= e(fmt_date($d['next_review_at'])) ?></small></li><?php endforeach; ?>
    </ul>
  </section>
</div>

<section class="card">
  <div class="card-head"><h2>Recent cases</h2><a href="<?= url('cases') ?>">View all</a></div>
  <?php if (!$recent): ?>
    <div class="empty-big">
      <p>No cases yet. Start by screening a company, an individual or a website.</p>
      <?php if (can('edit')): ?><a class="btn btn-primary" href="<?= url('new') ?>">Start first screening</a><?php endif; ?>
    </div>
  <?php else: ?>
    <?php $list = $recent; require APP_DIR . '/views/partials/case_table.php'; ?>
  <?php endif; ?>
</section>
