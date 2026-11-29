<?php
$pts = array_map(fn($h) => (int) $h['trust_score'], $history);
$n = count($pts); $w = 260; $h = 60;
$coords = [];
foreach ($pts as $i => $v) { $coords[] = round($i * ($w - 10) / max(1, $n - 1) + 5, 1) . ',' . round($h - 5 - ($v / 100) * ($h - 10), 1); }
?>
<svg class="spark" viewBox="0 0 <?= $w ?> <?= $h ?>" width="100%" height="<?= $h ?>" role="img" aria-label="Score history">
  <polyline points="<?= implode(' ', $coords) ?>" fill="none" stroke="#1A1A2E" stroke-width="2"/>
  <?php foreach ($coords as $i => $c): [$x, $y] = explode(',', $c); ?><circle cx="<?= $x ?>" cy="<?= $y ?>" r="3" fill="<?= $i === $n - 1 ? '#C0392B' : '#1A1A2E' ?>"><title><?= $pts[$i] ?>% · <?= e(fmt_date($history[$i]['created_at'])) ?></title></circle><?php endforeach; ?>
</svg>
