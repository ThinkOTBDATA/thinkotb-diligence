<?php
/** Radar (spider) chart of category scores. Needs $cats. */
$axes = [];
foreach ($cats as $k => $c) {
    if (($c['weight'] ?? 0) > 0 || $c['score'] !== null) {
        $axes[$k] = $c;
    }
}
$n = count($axes);
if ($n >= 3):
    $cx = 180; $cy = 150; $R = 105;
    $pt = function (int $i, float $f) use ($n, $cx, $cy, $R) {
        $a = -M_PI / 2 + 2 * M_PI * $i / $n;
        return [round($cx + cos($a) * $R * $f, 1), round($cy + sin($a) * $R * $f, 1)];
    };
    $short = ['identity' => 'Identity', 'legal' => 'Legal', 'financial' => 'Financial', 'reputation' => 'Reputation', 'cyber' => 'Cyber'];
?>
<svg class="radar" viewBox="0 0 360 300" role="img" aria-label="Category scores radar chart">
  <?php foreach ([0.25, 0.5, 0.75, 1] as $ring): ?>
    <polygon class="grid-poly" points="<?= implode(' ', array_map(fn($i) => implode(',', $pt($i, $ring)), range(0, $n - 1))) ?>"/>
  <?php endforeach; ?>
  <?php $i = 0; foreach ($axes as $k => $c): [$x, $y] = $pt($i, 1); ?>
    <line class="axis" x1="<?= $cx ?>" y1="<?= $cy ?>" x2="<?= $x ?>" y2="<?= $y ?>"/>
    <?php [$lx, $ly] = $pt($i, 1.2); ?>
    <text x="<?= $lx ?>" y="<?= $ly ?>" text-anchor="middle" dominant-baseline="middle"><?= e($short[$k] ?? $k) ?></text>
    <text class="v" x="<?= $lx ?>" y="<?= $ly + 13 ?>" text-anchor="middle" dominant-baseline="middle"><?= $c['score'] === null ? '—' : (int) $c['score'] ?></text>
  <?php $i++; endforeach; ?>
  <?php $poly = []; $i = 0; foreach ($axes as $c) { $poly[] = $pt($i, max(0.04, ($c['score'] ?? 50) / 100)); $i++; } ?>
  <polygon class="area" points="<?= implode(' ', array_map(fn($p) => implode(',', $p), $poly)) ?>"/>
  <?php foreach ($poly as [$x, $y]): ?><circle class="pt" cx="<?= $x ?>" cy="<?= $y ?>" r="3.5"/><?php endforeach; ?>
</svg>
<?php endif; ?>
