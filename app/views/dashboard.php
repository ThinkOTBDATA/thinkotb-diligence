<?php
$title = 'Command centre';
$total = (int) ($stats['total'] ?? 0);
$bandMeta = [
    'low' => ['Low risk', '80–100%', '#34c77b'],
    'moderate' => ['Moderate', '60–79%', '#4ea3ff'],
    'elevated' => ['Elevated', '40–59%', '#f0a83a'],
    'high' => ['High risk', '< 40%', '#ff5a48'],
    'pending' => ['Pending', '', '#7b7b96'],
];
$actMax = max(1, max($activity));
$actTotal = array_sum($activity);
// Spark path for the screenings tile
$sp = [];
$i = 0;
foreach ($activity as $n) {
    $sp[] = round($i * 140 / 13, 1) . ',' . round(46 - ($n / $actMax) * 40, 1);
    $i++;
}
?>
<header class="page-head reveal">
  <div><p class="eyebrow">Overview</p><h1>Command centre</h1><p class="muted" style="margin:0">Risk posture across every subject you screen.</p></div>
  <?php if (can('edit')): ?><a class="btn btn-primary" href="<?= url('new') ?>"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 5v14M5 12h14"/></svg>New screening</a><?php endif; ?>
</header>

<section class="tiles">
  <div class="tile reveal" style="animation-delay:.05s"><span class="tile-label">Subjects screened</span><strong data-count="<?= $total ?>">0</strong><span class="tile-foot"><?= (int) ($byType['company'] ?? 0) ?> co · <?= (int) ($byType['individual'] ?? 0) ?> ind · <?= (int) ($byType['website'] ?? 0) ?> web</span></div>
  <div class="tile reveal" style="animation-delay:.12s"><span class="tile-label">Awaiting decision</span><strong data-count="<?= (int) ($stats['open_cases'] ?? 0) ?>">0</strong><span class="tile-foot">review · escalated · errors</span></div>
  <div class="tile reveal" style="animation-delay:.19s"><span class="tile-label">High risk</span><strong class="<?= ($stats['high_risk'] ?? 0) > 0 ? 'text-red' : '' ?>" data-count="<?= (int) ($stats['high_risk'] ?? 0) ?>">0</strong><span class="tile-foot">Trust Score under 40%</span></div>
  <div class="tile reveal" style="animation-delay:.26s"><span class="tile-label">Avg Trust Score</span><strong data-count="<?= $stats['avg_score'] !== null ? round((float) $stats['avg_score']) : 0 ?>" data-suffix="%">0</strong><span class="tile-foot"><?= $actTotal ?> screenings in 14 days</span>
    <svg class="tile-spark" width="140" height="50" viewBox="0 0 140 50"><polyline points="<?= implode(' ', $sp) ?>" fill="none" stroke="#C0392B" stroke-width="2"/></svg></div>
</section>

<div class="grid-3">
  <section class="card reveal" style="animation-delay:.3s">
    <h2>Risk distribution</h2>
    <div class="donut-wrap">
      <div class="donut">
        <svg viewBox="0 0 168 168" width="168" height="168" style="transform:rotate(-90deg)">
          <circle cx="84" cy="84" r="66" stroke="rgba(255,255,255,.06)"/>
          <?php
          $C = 2 * M_PI * 66; $off = 0; $sum = max(1, array_sum($dist));
          foreach ($bandMeta as $k => [$l, $r, $col]):
              $len = $C * $dist[$k] / $sum;
              if ($dist[$k] === 0) continue; ?>
            <circle cx="84" cy="84" r="66" stroke="<?= $col ?>" data-dash="<?= round(max(0, $len - 2), 2) ?> <?= round($C, 2) ?>" stroke-dasharray="0 <?= round($C, 2) ?>" stroke-dashoffset="<?= round(-$off, 2) ?>" style="filter:drop-shadow(0 0 6px <?= $col ?>88)"><title><?= e($l) ?>: <?= $dist[$k] ?></title></circle>
          <?php $off += $len; endforeach; ?>
        </svg>
        <div class="center"><strong data-count="<?= $total ?>">0</strong><span>Cases</span></div>
      </div>
      <ul class="legend">
        <?php foreach ($bandMeta as $k => [$l, $r, $col]): ?>
          <li><a href="<?= url('cases', ['band' => $k]) ?>"><i style="background:<?= $col ?>"></i><?= e($l) ?> <small class="muted"><?= e($r) ?></small><b><?= (int) $dist[$k] ?></b></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </section>

  <section class="card reveal" style="animation-delay:.38s">
    <div class="card-head"><h2>Screening activity</h2><span class="mono muted small">14 days</span></div>
    <div class="activity">
      <?php $j = 0; foreach ($activity as $day => $n): ?>
        <div class="col"><span class="tip"><?= e(date('j M', strtotime($day))) ?> · <?= $n ?></span><span class="bar <?= $n ? '' : 'zero' ?>" style="height:<?= max(3, round(100 * $n / $actMax)) ?>%;animation-delay:<?= 0.4 + $j * 0.04 ?>s"></span><small><?= e(substr(date('D', strtotime($day)), 0, 1)) ?></small></div>
      <?php $j++; endforeach; ?>
    </div>
  </section>

  <section class="card reveal" style="animation-delay:.46s">
    <div class="card-head"><h2>Alerts</h2>
      <?php if ($alerts): ?><form method="post" action="<?= url('alerts') ?>"><?= csrf_field() ?><button class="link-btn">Clear all</button></form><?php endif; ?>
    </div>
    <?php if (!$alerts): ?><p class="empty">All quiet. Score drops and critical findings appear here.</p><?php endif; ?>
    <ul class="alerts">
      <?php foreach ($alerts as $a): ?>
        <li class="sev-<?= e($a['severity']) ?>"><a href="<?= url('case', ['id' => $a['case_id']]) ?>"><?= e($a['message']) ?></a><small><?= e(fmt_date($a['created_at'], true)) ?></small></li>
      <?php endforeach; ?>
    </ul>
    <h3 class="mt">Re-screens due · 7 days</h3>
    <?php if (!$due): ?><p class="empty">Nothing scheduled.</p><?php endif; ?>
    <ul class="plain">
      <?php foreach ($due as $d): ?><li><a href="<?= url('case', ['id' => $d['id']]) ?>"><?= e($d['name']) ?></a> <small class="mono muted"><?= e(fmt_date($d['next_review_at'])) ?></small></li><?php endforeach; ?>
    </ul>
  </section>
</div>

<div class="grid-2 wide-left">
  <section class="card reveal" style="animation-delay:.5s">
    <div class="card-head"><h2>Recent cases</h2><a href="<?= url('cases') ?>">Open register →</a></div>
    <?php if (!$recent): ?>
      <div class="empty-big">
        <p>No cases yet. Screen a company, an individual or a website to get started.</p>
        <?php if (can('edit')): ?><a class="btn btn-primary" href="<?= url('new') ?>">Start first screening</a><?php endif; ?>
      </div>
    <?php else: ?>
      <?php $list = $recent; require APP_DIR . '/views/partials/case_table.php'; ?>
    <?php endif; ?>
  </section>
  <section class="card reveal" style="animation-delay:.58s">
    <div class="card-head"><h2>Intelligence feed</h2><span class="mono muted small"><i class="dot on"></i>live</span></div>
    <?php if (!$feed): ?><p class="empty">Red flags from recent screenings stream in here.</p><?php endif; ?>
    <ul class="feed">
      <?php foreach ($feed as $f): ?>
        <li><a href="<?= url('case', ['id' => $f['case_id']]) ?>"><span><span class="sev sev-<?= e($f['severity']) ?>"><?= e($f['severity']) ?></span></span><span><strong><?= e($f['title']) ?></strong><small><?= e($f['case']) ?> · <?= e(fmt_date($f['at'])) ?></small></span></a></li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>
