<?php
$title = $case['name'];
$score = $case['trust_score'] !== null ? (int) $case['trust_score'] : null;
$band = risk_band($score);
$cs = json_decode((string) $case['category_scores'], true) ?: [];
$cats = $cs['categories'] ?? [];
$cap = $cs['cap'] ?? null;
$checklist = $cs['checklist'] ?? [];
$cov = $checklist ? Checklist::coverage($checklist) : null;
$flags = json_decode((string) $case['red_flags'], true) ?: [];
$recs = json_decode((string) $case['recommendations'], true) ?: [];
$sources = json_decode((string) $case['sources'], true) ?: [];
$running = in_array($case['status'], ['queued', 'screening'], true);
$fields = array_filter([
    'Reference' => $case['ref'],
    'Country' => $case['country'],
    'Registration no.' => $case['reg_number'],
    'Website' => $case['subject_type'] !== 'website' ? $case['website'] : null,
    'Date of birth' => $case['date_of_birth'],
    'Nationality' => $case['nationality'],
    ($case['subject_type'] === 'individual' ? 'Role' : ($case['subject_type'] === 'website' ? 'Operator' : 'Industry')) => $case['role_or_industry'],
    'Email' => $case['email'],
    'Lawful basis' => $case['lawful_basis'],
    'Level' => ucfirst($case['tier']),
    'Owner' => $case['owner_name'],
    'Last screened' => $case['last_screened_at'] ? fmt_date($case['last_screened_at'], true) : null,
    'Next re-screen' => $case['next_review_at'] ? fmt_date($case['next_review_at']) : null,
    'Retain until' => $case['retention_until'] ? fmt_date($case['retention_until']) : null,
]);
?>
<header class="page-head reveal">
  <div>
    <p class="eyebrow"><a href="<?= url('cases') ?>">Cases</a> <i>◆</i> <?= e(subject_label($case['subject_type'])) ?></p>
    <h1><?= e($case['name']) ?></h1>
    <span class="status status-<?= e($case['status']) ?>"><?= e(status_label($case['status'])) ?></span>
  </div>
  <div class="head-actions">
    <?php if (!$running && $score !== null): ?><a class="btn" href="<?= url('report', ['id' => $case['id']]) ?>" target="_blank">Report / PDF</a><?php endif; ?>
    <?php if (can('edit') && !$running): ?><button class="btn" data-run="<?= (int) $case['id'] ?>">Re-screen</button><?php endif; ?>
  </div>
</header>

<?php if ($running): ?>
  <section class="card scanner reveal" data-scanner="<?= (int) $case['id'] ?>" data-status="<?= e($case['status']) ?>" data-autorun="<?= $autorun ? (int) $case['id'] : '' ?>">
    <div class="radar-scope">
      <span class="blip" style="left:64%;top:30%"></span><span class="blip" style="left:28%;top:62%;animation-delay:.9s"></span><span class="blip" style="left:70%;top:70%;animation-delay:1.7s"></span>
      <span class="pct" data-pct>0%</span>
    </div>
    <div>
      <div class="scan-head"><h2>Live screening</h2><button type="button" class="link-btn" data-alerts hidden>Turn on completion alerts</button><span class="elapsed" data-elapsed>00:00</span></div>
      <div class="scan-stage" data-stage>Initialising screening</div>
      <div class="progress"><span data-bar></span></div>
      <div class="terminal" data-log><div><span class="ts">--:--:--</span>Awaiting telemetry…</div></div>
      <?php if (!$autorun && can('edit') && $case['status'] === 'queued'): ?><p><button class="btn" data-run="<?= (int) $case['id'] ?>">Start now</button></p><?php endif; ?>
    </div>
  </section>
<?php endif; ?>

<?php if ($case['screen_error']): ?>
  <div class="flash flash-warn"><?= nl2br(e($case['screen_error'])) ?></div>
<?php endif; ?>

<?php if ($score !== null): ?>
<section class="score-panel card reveal">
  <div class="score-main">
    <?php $gScore = $score; require APP_DIR . '/views/partials/gauge.php'; ?>
    <div>
      <p class="band-label band-<?= e($band['key']) ?>"><?= e($band['label']) ?></p>
      <?php if ($cap): ?><p class="cap">Capped at <?= (int) $cap['max'] ?>% · <?= e($cap['reason']) ?></p><?php endif; ?>
      <div class="meta-row">
        <?php if ($case['ai_confidence']): ?><span>AI CONFIDENCE: <?= e(strtoupper($case['ai_confidence'])) ?></span><?php endif; ?>
        <span>SOURCES: <?= count($sources) ?></span>
        <span>FLAGS: <?= count($flags) ?></span>
      </div>
      <p class="summary"><?= nl2br(e($case['summary'])) ?></p>
    </div>
  </div>
  <?php require APP_DIR . '/views/partials/radar.php'; ?>
</section>
<section class="card reveal" style="animation-delay:.1s">
  <h2>Category breakdown</h2>
  <div class="cats">
    <?php foreach ($cats as $key => $c): if (($c['weight'] ?? 0) <= 0 && $c['score'] === null) continue; ?>
      <div class="cat">
        <div class="cat-head"><span><?= e($c['label']) ?></span><strong><?= $c['score'] === null ? '—' : (int) $c['score'] . '%' ?></strong></div>
        <div class="bar-track"><span class="bar-fill band-<?= e(risk_band($c['score'])['key']) ?>" data-w="<?= (int) ($c['score'] ?? 0) ?>"></span></div>
        <small>WEIGHT <?= (int) $c['weight'] ?>% · <?= e(strtoupper($c['source'])) ?></small>
        <?php if (!empty($c['rationale'])): ?><p class="small"><?= e($c['rationale']) ?></p><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php if ($checklist): ?>
<section class="card reveal" style="animation-delay:.12s">
  <div class="cl-head">
    <h2>Due diligence checklist</h2>
    <div class="cl-summary">
      <span><b><?= $cov['done'] ?>/<?= $cov['total'] ?></b> covered</span>
      <span class="cl-s cl-clear"><?= $cov['clear'] ?> clear</span>
      <span class="cl-s cl-concern"><?= $cov['concern'] ?> concern</span>
      <span class="cl-s cl-adverse"><?= $cov['adverse'] ?> adverse</span>
      <span class="cl-s cl-not_found"><?= $cov['not_found'] ?> no info</span>
      <?php if ($cov['not_checked']): ?><span class="cl-s cl-not_checked"><?= $cov['not_checked'] ?> not checked</span><?php endif; ?>
    </div>
  </div>
  <div class="cl-bar"><?php foreach (['clear', 'concern', 'adverse', 'not_found', 'not_checked'] as $st): if ($cov[$st]): ?><span class="cl-<?= $st ?>" style="flex:<?= (int) $cov[$st] ?>"></span><?php endif; endforeach; ?></div>
  <ul class="cl-list">
    <?php $ci = 0; foreach ($checklist as $it): ?>
      <li class="reveal" style="animation-delay:<?= 0.15 + 0.03 * $ci++ ?>s">
        <span class="cl-tag cl-<?= e($it['status']) ?>"><?= e(Checklist::statusLabel($it['status'])) ?></span>
        <div>
          <strong><?= e($it['label']) ?></strong> <small class="muted"><?= e(Scoring::LABELS[$it['category']] ?? $it['category']) ?></small>
          <p><?= e($it['finding']) ?></p>
          <?php if ($it['sources']): ?><p class="cl-src"><?php foreach (array_slice($it['sources'], 0, 4) as $si => $u): ?><a href="<?= e($u) ?>" target="_blank" rel="noopener"><?= e(parse_url($u, PHP_URL_HOST) ?: $u) ?></a><?php endforeach; ?></p><?php endif; ?>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
<?php endif; ?>

<div class="grid-2 wide-left">
  <div>
    <?php if ($flags): ?>
    <section class="card reveal" style="animation-delay:.15s">
      <h2>Red flags</h2>
      <ul class="flags">
        <?php foreach ($flags as $f): ?>
          <li class="sev-<?= e($f['severity']) ?>"><span class="sev"><?= e(ucfirst($f['severity'])) ?></span><div><strong><?= e($f['title']) ?></strong><p><?= e($f['detail']) ?></p><small class="muted"><?= e($f['source'] ?? '') ?></small></div></li>
        <?php endforeach; ?>
      </ul>
    </section>
    <?php endif; ?>

    <?php if ($recs): ?>
    <section class="card">
      <h2>Recommendations</h2>
      <ul class="diamonds"><?php foreach ($recs as $r): ?><li><?= e($r) ?></li><?php endforeach; ?></ul>
    </section>
    <?php endif; ?>

    <?php if ($checks): ?>
    <section class="card reveal" style="animation-delay:.2s">
      <h2>Automated checks</h2>
      <ul class="checks">
        <?php $ci = 0; foreach ($checks as $c): ?>
          <li class="chk-<?= e($c['status']) ?> reveal" style="animation-delay:<?= 0.25 + 0.06 * $ci++ ?>s">
            <span class="chk-dot"></span>
            <div><strong><?= e($c['label']) ?></strong> <small class="muted"><?= e(Scoring::LABELS[$c['category']] ?? $c['category']) ?></small><p><?= e($c['summary']) ?></p>
            <?php $det = json_decode((string) $c['detail'], true) ?: []; if (!empty($det['hits'])): ?>
              <ul class="hits"><?php foreach ($det['hits'] as $h): ?><li><?php if ($h['url']): ?><a href="<?= e($h['url']) ?>" target="_blank" rel="noopener"><?= e($h['caption']) ?></a><?php else: ?><?= e($h['caption']) ?><?php endif; ?> · match <?= e($h['score']) ?> · <?= e(implode(', ', $h['topics'])) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <?php if (!empty($det['appointments'])): ?>
              <ul class="hits"><?php foreach ($det['appointments'] as $line): ?><li><?= e($line) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
            </div>
            <span class="chk-score"><?= $c['score'] === null ? '' : (int) $c['score'] ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
    <?php endif; ?>

    <?php if ($case['ai_research']): ?>
    <section class="card">
      <details>
        <summary><h2 class="inline">AI research memo</h2></summary>
        <div class="memo"><?= nl2br(e($case['ai_research'])) ?></div>
      </details>
      <?php if ($sources): ?>
        <h3 class="mt">Sources consulted</h3>
        <ol class="sources"><?php foreach (array_slice($sources, 0, 40) as $s): ?><li><a href="<?= e($s['url']) ?>" target="_blank" rel="noopener nofollow"><?= e($s['title']) ?></a></li><?php endforeach; ?></ol>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </div>

  <aside>
    <section class="card">
      <h2>Subject</h2>
      <dl class="facts"><?php foreach ($fields as $k => $v): ?><dt><?= e($k) ?></dt><dd class="<?= in_array($k, ['Reference', 'Registration no.', 'Last screened', 'Next re-screen', 'Retain until'], true) ? 'mono' : '' ?>"><?= e($v) ?></dd><?php endforeach; ?></dl>
      <?php if ($case['context']): ?><p class="small muted"><?= nl2br(e($case['context'])) ?></p><?php endif; ?>
      <?php if (count($history) > 1): ?>
        <h3 class="mt">Score history</h3>
        <?php require APP_DIR . '/views/partials/sparkline.php'; ?>
      <?php endif; ?>
    </section>

    <?php if (can('edit')): ?>
    <section class="card">
      <h2>Decision</h2>
      <form method="post" class="stack">
        <?= csrf_field() ?><input type="hidden" name="action" value="decision">
        <div class="seg">
          <?php foreach (['approved' => 'Approve', 'escalated' => 'Escalate', 'rejected' => 'Reject'] as $k => $l): ?>
            <label><input type="radio" name="decision" value="<?= $k ?>" required <?= $case['status'] === $k ? 'checked' : '' ?>><span><?= $l ?></span></label>
          <?php endforeach; ?>
        </div>
        <textarea name="rationale" rows="2" placeholder="Rationale (recorded in the audit trail)" required></textarea>
        <button class="btn btn-primary">Record decision</button>
      </form>
      <?php if ($decisions): ?>
        <ul class="timeline"><?php foreach ($decisions as $d): ?><li><strong><?= e(status_label($d['decision'])) ?></strong> by <?= e($d['author']) ?> <small class="muted"><?= e(fmt_date($d['created_at'], true)) ?></small><p><?= e($d['rationale']) ?></p></li><?php endforeach; ?></ul>
      <?php endif; ?>
    </section>

    <section class="card">
      <h2>Ongoing monitoring</h2>
      <form method="post" class="row-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="monitoring">
        <select name="review_every_days">
          <?php foreach ([0 => 'Off', 30 => 'Monthly', 90 => 'Quarterly', 180 => 'Every 6 months', 365 => 'Yearly'] as $d => $l): ?>
            <option value="<?= $d ?>" <?= (int) $case['review_every_days'] === $d ? 'selected' : '' ?>><?= $l ?></option>
          <?php endforeach; ?>
        </select>
        <button class="btn">Save</button>
      </form>
    </section>
    <?php endif; ?>

    <section class="card">
      <h2>Documents</h2>
      <?php if (!$docs): ?><p class="empty">No documents yet. Add registry extracts, IDs, contracts or questionnaires.</p><?php endif; ?>
      <ul class="docs">
        <?php foreach ($docs as $d): ?>
          <li><a href="<?= url('doc', ['id' => $d['id']]) ?>"><?= e($d['original_name']) ?></a>
            <small class="muted"><?= e($d['label'] ? $d['label'] . ' · ' : '') ?><?= round($d['size'] / 1024) ?> KB · <?= e($d['author']) ?>, <?= e(fmt_date($d['created_at'])) ?></small>
            <?php if (can('edit')): ?><form method="post" class="inline" onsubmit="return confirm('Remove this document?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete_doc"><input type="hidden" name="doc_id" value="<?= (int) $d['id'] ?>"><button class="link-btn danger">Remove</button></form><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if (can('edit')): ?>
      <form method="post" enctype="multipart/form-data" class="stack">
        <?= csrf_field() ?><input type="hidden" name="action" value="upload">
        <input type="file" name="file" required>
        <input name="label" placeholder="Label, e.g. Registry extract">
        <button class="btn">Upload</button>
      </form>
      <?php endif; ?>
    </section>

    <section class="card">
      <h2>Notes</h2>
      <?php if (can('edit')): ?>
      <form method="post" class="stack">
        <?= csrf_field() ?><input type="hidden" name="action" value="note">
        <textarea name="body" rows="3" placeholder="Add an analyst note" required></textarea>
        <button class="btn">Add note</button>
      </form>
      <?php endif; ?>
      <ul class="timeline"><?php foreach ($notes as $n): ?><li><strong><?= e($n['author']) ?></strong> <small class="muted"><?= e(fmt_date($n['created_at'], true)) ?></small><p><?= nl2br(e($n['body'])) ?></p></li><?php endforeach; ?></ul>
    </section>
  </aside>
</div>
