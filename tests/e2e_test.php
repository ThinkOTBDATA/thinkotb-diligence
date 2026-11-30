<?php
// End-to-end screening of an individual against local stand-ins for the Claude API and the registries.
// Run: php tests/e2e_test.php   (needs composer install; starts two local PHP servers)
declare(strict_types=1);

$tmp = __DIR__ . '/tmp';
@mkdir($tmp);
exec('rm -rf ' . escapeshellarg($tmp) . '/*');
@mkdir("$tmp/logs");
define('APP_ROOT', dirname(__DIR__));
define('APP_DIR', APP_ROOT . '/app');
define('STORAGE_DIR', $tmp);
define('APP_VERSION', 'test');

$ai = 8791;
$reg = 8792;
$servers = [
    proc_open(['php', '-S', "127.0.0.1:$ai", __DIR__ . '/mock_anthropic.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $p1),
    proc_open(['php', '-S', "127.0.0.1:$reg", __DIR__ . '/mock_registries.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $p2),
];
register_shutdown_function(function () use ($servers) {
    foreach ($servers as $s) {
        proc_terminate($s);
    }
});
foreach ([$ai, $reg] as $port) {
    for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) {
        usleep(100000);
    }
}

$CFG = [
    'db' => ['driver' => 'sqlite', 'path' => "$tmp/test.sqlite"],
    'anthropic' => ['api_key' => 'test', 'base_url' => "http://127.0.0.1:$ai"],
    'registries' => [
        'companies_house_key' => 'test', 'companies_house_url' => "http://127.0.0.1:$reg",
        'opencorporates_token' => 'test', 'opencorporates_url' => "http://127.0.0.1:$reg/v0.4",
        'gleif_url' => "http://127.0.0.1:$reg/api/v1", 'vies_url' => "http://127.0.0.1:$reg/vies",
    ],
    'opensanctions' => ['api_key' => '', 'url' => "http://127.0.0.1:$reg"],
    'notify' => ['enabled' => false],
];
function config(?string $key = null, mixed $default = null): mixed
{
    global $CFG;
    $v = $CFG;
    foreach (explode('.', (string) $key) as $part) {
        if (!is_array($v) || !array_key_exists($part, $v)) {
            return $default;
        }
        $v = $v[$part];
    }
    return $v;
}
require APP_ROOT . '/vendor/autoload.php';
require APP_DIR . '/helpers.php';
require APP_DIR . '/db.php';
foreach (glob(APP_DIR . '/services/*.php') as $f) {
    require $f;
}

$fail = 0;
$ok = function (bool $c, string $m) use (&$fail) { echo ($c ? 'PASS ' : 'FAIL ') . "$m\n"; $fail += $c ? 0 : 1; };

foreach (schema_sql('sqlite') as $sql) {
    db()->exec($sql);
}
$id = insert('cases', [
    'ref' => 'DD-TEST', 'subject_type' => 'individual', 'name' => 'Edward Mizzi', 'country' => 'Malta', 'nationality' => 'Maltese',
    'date_of_birth' => '1988-05-26', 'role_or_industry' => 'Management consultant', 'tier' => 'standard',
    'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
]);

Screening::run($id);
$case = row('SELECT * FROM cases WHERE id = ?', [$id]);
$checks = [];
foreach (rows('SELECT * FROM checks WHERE case_id = ?', [$id]) as $c) {
    $checks[$c['check_key']] = $c;
}
$ok($case['status'] === 'review' && $case['trust_score'] !== null, 'screening completes with a score (' . $case['trust_score'] . '%)');
$ap = $checks['appointments'] ?? null;
$ok($ap !== null, 'registry appointments check is recorded');
$sum = (string) ($ap['summary'] ?? '');
$ok(str_contains($sum, 'THINKEASY UK LTD') && str_contains($sum, 'date of birth matches'), 'UK directorship found and tied by date of birth');
$ok(str_contains($sum, 'person with significant control'), 'UK shareholding (PSC) found');
$ok(str_contains($sum, 'THINKEASY SOLUTIONS SRL') && str_contains($sum, 'RO'), 'Romanian associate role found via OpenCorporates ("MIZZI EDWARD")');
$ok(!str_contains($sum, 'NAMESAKE LTD'), 'namesake with a different date of birth is excluded');
$ok(($checks['uk_disqualified']['status'] ?? '') === 'pass', 'UK disqualified directors register checked');

$log = (string) @file_get_contents("$tmp/requests.log");
$reqs = array_values(array_filter(array_map(fn($l) => json_decode($l, true), explode("\n", $log))));
$research = array_values(array_filter($reqs, fn($r) => !empty($r['tools'])));
$scoring = array_values(array_filter($reqs, fn($r) => empty($r['tools'])));
$ok($research && !array_filter($research, fn($r) => $r['model'] !== 'claude-sonnet-5-5'), 'research runs on the cheaper research model (' . count($research) . ' calls)');
$ok(count($scoring) === 2 && $scoring[0]['model'] === 'claude-sonnet-5-5' && $scoring[1]['model'] === 'claude-opus-5-5', 'triage on the research model, final scoring on the main model');
$ok(!array_filter($reqs, fn($r) => ($r['cache_control']['type'] ?? '') !== 'ephemeral'), 'every request asks for prompt caching');
$lane = json_encode($research[0]['messages'][0]['content'], JSON_UNESCAPED_SLASHES);
$ok(str_contains($lane, 'Mizzi Edward') && str_contains($lane, 'find-and-update.company-information.service.gov.uk/search/officers'), 'registry leads (reverse name order, Companies House link) reach the researcher');
$ok(str_contains($lane, 'THINKEASY SOLUTIONS SRL'), 'registry finds are handed to the researcher as established facts');
$ok(str_contains($lane, 'RO (ONRC'), 'Romania gets its own registry searches once a Romanian company is found');
$sys = array_unique(array_map(fn($r) => json_encode($r['system']), $research));
$ok(count($sys) === 1, 'research system prompt is identical across lanes, so it caches');
$gap = array_filter($research, fn($r) => str_contains(json_encode($r['messages'][0]['content']), 'first research pass did not establish'));
$ok(count($gap) <= 1, 'second pass is capped at one call (' . count($gap) . ')');
$progress = json_encode(Progress::read($id));
$ok(str_contains($progress, 'AI usage:'), 'AI usage and estimated cost are logged');

$picked = Screening::pickGaps([
    ['key' => 'adverse_media', 'status' => 'not_found'], ['key' => 'digital', 'status' => 'not_checked'],
    ['key' => 'directorships', 'status' => 'not_found'], ['key' => 'identity', 'status' => 'clear'],
    ['key' => 'associations', 'status' => 'not_found'], ['key' => 'criminal', 'status' => 'not_found'], ['key' => 'jurisdiction', 'status' => 'not_found'],
]);
$ok($picked === ['digital', 'directorships', 'criminal', 'adverse_media'], 'gap pass: not-checked first, then directorships and other high-value items, capped at 4');

$ok(Appointments::nameMatches('MIZZI, Edward John', 'Edward Mizzi') && !Appointments::nameMatches('Edwina Mizzi', 'Edward Mizzi'), 'name matching handles registry order and rejects near-misses');

exit($fail ? 1 : 0);
