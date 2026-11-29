<?php
// Jobs saved by an older version (screening running during a deploy) must keep working.
declare(strict_types=1);
define('STORAGE_DIR', sys_get_temp_dir());
define('APP_VERSION', 'test');
function config(string $k, $d = null) { return $d; }
require __DIR__ . '/../app/services/Checklist.php';
require __DIR__ . '/../app/services/Sanctions.php';
require __DIR__ . '/../app/services/Screening.php';

$fail = 0;
$ok = function (bool $c, string $m) use (&$fail) { echo ($c ? 'PASS ' : 'FAIL ') . "$m\n"; $fail += $c ? 0 : 1; };

// A v0.4 job: no type, country, vat, people or gap_queue; old 'site' stage.
$old = ['case_id' => 7, 'stages' => ['checks', 'research_a', 'research_b', 'site', 'assess', 'gap', 'reassess', 'finalize'], 'i' => 3,
    'attempts' => [], 'checks' => [], 'errors' => [], 'research' => ['memo' => 'x', 'sources' => []], 'found_site' => null, 'gaps' => []];
$j = Screening::upgradeJob($old);
$ok($j['people'] === [], 'people defaults to an empty list');
$ok($j['vat'] === null && $j['type'] === 'company', 'vat and type get defaults');
$ok($j['stages'][$j['i']] === 'site', 'resumes at the same stage');

$j = Screening::upgradeJob(['people' => null, 'stages' => ['bogus'], 'i' => 9]);
$ok($j['people'] === [] && $j['stages'] === ['finalize'] && $j['i'] === 0, 'null people and unknown stages are repaired');

$r = Sanctions::screenPeople(null, 'Malta');
$ok($r['key'] === 'people_sanctions' && $r['status'] === 'info', 'screenPeople(null) returns a not-run result instead of crashing');

exit($fail ? 1 : 0);
