<?php
$score = $case['trust_score'] !== null ? (int) $case['trust_score'] : null;
$band = risk_band($score);
$cs = json_decode((string) $case['category_scores'], true) ?: [];
$cats = $cs['categories'] ?? [];
$cap = $cs['cap'] ?? null;
$flags = json_decode((string) $case['red_flags'], true) ?: [];
$recs = json_decode((string) $case['recommendations'], true) ?: [];
$sources = json_decode((string) $case['sources'], true) ?: [];
$checklist = $cs['checklist'] ?? [];
$cov = $checklist ? Checklist::coverage($checklist) : null;
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($case['ref']) ?> · Due diligence report · ThinkOTB</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@900&display=swap">
<link rel="stylesheet" href="assets/report.css?v=<?= APP_VERSION ?>">
</head>
<body>
<div class="toolbar no-print"><button onclick="window.print()">Print or save as PDF</button><a href="<?= url('case', ['id' => $case['id']]) ?>">Back to case</a></div>
<article class="page">
  <header class="rhead">
    <div class="logo"><?php $markSize = 40; require APP_DIR . '/views/partials/logo.php'; ?></div>
    <div class="meta">
      <strong>Due Diligence Report</strong>
      <span><?= e($case['ref']) ?> · <?= e(fmt_date($case['last_screened_at'] ?? $case['created_at'])) ?></span>
      <span class="conf">Confidential</span>
    </div>
  </header>

  <section class="subject">
    <p class="eyebrow"><?= e(subject_label($case['subject_type'])) ?></p>
    <h1><?= e($case['name']) ?></h1>
    <p class="facts">
      <?php foreach (array_filter(['Country' => $case['country'], 'Reg. no.' => $case['reg_number'], 'Website' => $case['subject_type'] !== 'website' ? $case['website'] : null, 'DOB' => $case['date_of_birth'], 'Nationality' => $case['nationality'], 'Level' => ucfirst($case['tier'])]) as $k => $v): ?>
        <span><b><?= e($k) ?>:</b> <?= e($v) ?></span>
      <?php endforeach; ?>
    </p>
  </section>

  <section class="verdict band-<?= e($band['key']) ?>">
    <div class="big"><?= $score === null ? '—' : $score . '%' ?><small>Trust Score</small></div>
    <div>
      <h2><?= e($band['label']) ?></h2>
      <?php if ($cap): ?><p class="cap">Capped at <?= (int) $cap['max'] ?>%: <?= e($cap['reason']) ?>.</p><?php endif; ?>
      <p><?= nl2br(e($case['summary'])) ?></p>
      <?php if ($decision): ?><p class="decision"><b>Decision:</b> <?= e(status_label($decision['decision'])) ?> by <?= e($decision['author']) ?> on <?= e(fmt_date($decision['created_at'])) ?>. <?= e($decision['rationale']) ?></p><?php endif; ?>
    </div>
  </section>

  <h2 class="sec">Score breakdown</h2>
  <table class="cats">
    <thead><tr><th>Category</th><th>Weight</th><th>Score</th><th>Assessment</th></tr></thead>
    <tbody>
    <?php foreach ($cats as $c): if (($c['weight'] ?? 0) <= 0) continue; ?>
      <tr><td><?= e($c['label']) ?></td><td><?= (int) $c['weight'] ?>%</td><td class="num band-<?= e(risk_band($c['score'])['key']) ?>"><?= $c['score'] === null ? '—' : (int) $c['score'] . '%' ?></td><td><?= e($c['rationale'] ?? $c['source']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <?php if ($checklist): ?>
  <h2 class="sec">Due diligence checklist</h2>
  <p class="small"><?= $cov['done'] ?> of <?= $cov['total'] ?> checks covered: <?= $cov['clear'] ?> clear, <?= $cov['concern'] ?> concern, <?= $cov['adverse'] ?> adverse, <?= $cov['not_found'] ?> no public information<?= $cov['not_checked'] ? ', ' . $cov['not_checked'] . ' not checked' : '' ?>.</p>
  <table class="checks cl">
    <tbody><?php foreach ($checklist as $it): ?>
      <tr><td class="st cl-<?= e($it['status']) ?>"><?= e(strtoupper(Checklist::statusLabel($it['status']))) ?></td><td><b><?= e($it['label']) ?></b><br><?= e($it['finding']) ?><?php if ($it['sources']): ?><br><span class="src"><?= e(implode(' · ', array_map(fn($u) => parse_url($u, PHP_URL_HOST) ?: $u, array_slice($it['sources'], 0, 3)))) ?></span><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody>
  </table>
  <?php endif; ?>

  <?php if ($flags): ?>
  <h2 class="sec">Red flags</h2>
  <ul class="flags"><?php foreach ($flags as $f): ?><li><span class="sev sev-<?= e($f['severity']) ?>"><?= e(strtoupper($f['severity'])) ?></span> <b><?= e($f['title']) ?>.</b> <?= e($f['detail']) ?></li><?php endforeach; ?></ul>
  <?php endif; ?>

  <?php if ($recs): ?>
  <h2 class="sec">Recommendations</h2>
  <ul class="diamonds"><?php foreach ($recs as $r): ?><li><?= e($r) ?></li><?php endforeach; ?></ul>
  <?php endif; ?>

  <?php if ($checks): ?>
  <h2 class="sec">Automated checks</h2>
  <table class="checks">
    <tbody><?php foreach ($checks as $c): ?>
      <tr><td class="st st-<?= e($c['status']) ?>"><?= e(strtoupper($c['status'])) ?></td><td><b><?= e($c['label']) ?></b><br><?= e($c['summary']) ?></td></tr>
    <?php endforeach; ?></tbody>
  </table>
  <?php endif; ?>

  <?php if ($sources): ?>
  <h2 class="sec">Sources consulted</h2>
  <ol class="sources"><?php foreach (array_slice($sources, 0, 25) as $s): ?><li><?= e($s['title']) ?> <span><?= e($s['url']) ?></span></li><?php endforeach; ?></ol>
  <?php endif; ?>

  <h2 class="sec">Method and limitations</h2>
  <p class="small">The Trust Score (0–100%) combines a structured checklist of due diligence checks suited to the subject type, automated technical checks, sanctions and watchlist screening where configured, and AI-assisted research of public sources, weighted by subject type. Bands: 80–100% low risk, 60–79% moderate, 40–59% elevated, under 40% high. Critical findings cap the score. The assessment reflects information publicly available at the screening date. It is not a legal opinion, a credit rating or a guarantee, and should be read with the analyst's notes and decision.</p>

  <footer class="rfoot">
    <span class="tag">Consultancy <i>◆</i> Change management <i>◆</i> Leadership <i>◆</i> Advisory</span>
    <span>ThinkOTB · 14, St Joseph Square, Qala GSM103, Gozo · info@thinkotb.eu · +356 99288789</span>
  </footer>
</article>
</body>
</html>
