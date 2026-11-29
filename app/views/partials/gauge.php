<?php
/** Ring gauge. Needs $gScore (int|null) and optional $gSize. */
$gSize = $gSize ?? 168;
$band = risk_band($gScore);
$r = 70; $c = 2 * M_PI * $r;
$pct = $gScore === null ? 0 : max(0, min(100, $gScore)) / 100;
?>
<div class="gauge band-<?= e($band['key']) ?>" style="width:<?= $gSize ?>px;height:<?= $gSize ?>px">
  <svg viewBox="0 0 168 168" width="<?= $gSize ?>" height="<?= $gSize ?>" role="img" aria-label="Trust score <?= $gScore === null ? 'pending' : $gScore . ' percent' ?>">
    <circle cx="84" cy="84" r="<?= $r ?>" class="g-track"/>
    <circle cx="84" cy="84" r="<?= $r ?>" class="g-val" stroke-dasharray="<?= round($c * $pct, 2) ?> <?= round($c, 2) ?>" transform="rotate(-90 84 84)"/>
  </svg>
  <div class="g-label">
    <strong><?= $gScore === null ? '—' : (int) $gScore . '<small>%</small>' ?></strong>
    <span>Trust Score</span>
  </div>
</div>
