<?php
// Run: php tests/scoring_test.php
require __DIR__ . '/../app/services/Scoring.php';
$fail = 0;
function check(string $name, bool $ok) { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }
$ai = fn($s) => ['categories' => array_fill_keys(['identity','legal','financial','reputation','cyber'], ['score' => $s, 'applicable' => true, 'rationale' => '']), 'red_flags' => []];

$r = Scoring::compute('company', [], $ai(90));
check('clean company scores 90', $r['score'] === 90 && $r['cap'] === null);

$sanction = [['key' => 'sanctions', 'category' => 'legal', 'label' => 'S', 'status' => 'fail', 'score' => 0, 'summary' => 'hit', 'flag' => 'sanction', 'detail' => []]];
$r = Scoring::compute('company', $sanction, $ai(95));
check('sanctions hit caps at 20', $r['score'] <= 20 && $r['flags'][0]['severity'] === 'critical');

$pep = [['key' => 'sanctions', 'category' => 'legal', 'label' => 'S', 'status' => 'warn', 'score' => 45, 'summary' => 'pep', 'flag' => 'pep', 'detail' => []]];
$r = Scoring::compute('individual', $pep, $ai(95));
check('PEP caps at 65', $r['score'] <= 65);

$young = [['key' => 'domain_age', 'category' => 'identity', 'label' => 'D', 'status' => 'fail', 'score' => 10, 'summary' => 'new', 'detail' => ['age_days' => 5]]];
$r = Scoring::compute('website', $young, $ai(90));
check('new domain caps at 45', $r['score'] <= 45);

$r = Scoring::compute('company', [], null);
check('no evidence gives neutral 50', $r['score'] === 50);

$ind = $ai(80); $ind['categories']['cyber'] = ['score' => 0, 'applicable' => false, 'rationale' => ''];
$r = Scoring::compute('individual', [], $ind);
check('non-applicable cyber ignored for individuals', $r['score'] === 80);

$crit = $ai(90); $crit['red_flags'] = [['severity' => 'critical', 'title' => 'Fraud', 'detail' => 'x']];
$r = Scoring::compute('company', [], $crit);
check('critical AI flag caps at 25', $r['score'] <= 25);
exit($fail ? 1 : 0);
