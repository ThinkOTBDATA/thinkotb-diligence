<?php
// Minimal stand-in for the Messages API, for local tests only. Logs each request body.
$body = file_get_contents('php://input');
@mkdir(__DIR__ . '/tmp');
file_put_contents(__DIR__ . '/tmp/requests.log', $body . "\n", FILE_APPEND);
$req = json_decode($body, true);
usleep((int) (getenv("MOCK_DELAY_MS") ?: 0) * 1000);
header('Content-Type: application/json');
$msg = fn(string $stop, array $content) => json_encode([
    'id' => 'msg_' . mt_rand(), 'type' => 'message', 'role' => 'assistant', 'model' => $req['model'],
    'stop_reason' => $stop, 'stop_sequence' => null,
    'usage' => ['input_tokens' => 10, 'output_tokens' => 10], 'content' => $content,
]);
$isResearch = !empty($req['tools']);
$isGapPass = str_contains(json_encode($req['messages'][0]['content']), 'first research pass did not establish');
if ($isResearch && count($req['messages']) === 1 && !$isGapPass) {
    // First research turn pauses mid-way, as the real server loop does after many tool iterations.
    echo $msg('pause_turn', [
        ['type' => 'server_tool_use', 'id' => 'srvtoolu_1', 'name' => 'web_search', 'input' => ['query' => 'acme registry']],
        ['type' => 'web_search_tool_result', 'tool_use_id' => 'srvtoolu_1', 'content' => [
            ['type' => 'web_search_result', 'title' => 'Acme Ltd - Registry', 'url' => 'https://example.org/acme', 'encrypted_content' => 'x', 'page_age' => null],
        ]],
        ['type' => 'text', 'text' => "[registry] Company registry record\nAcme Ltd is registered since 2009 (https://example.org/acme).\n"],
    ]);
} elseif ($isResearch) {
    echo $msg('end_turn', [
        ['type' => 'server_tool_use', 'id' => 'srvtoolu_2', 'name' => 'web_search', 'input' => ['query' => 'acme news']],
        ['type' => 'web_search_tool_result', 'tool_use_id' => 'srvtoolu_2', 'content' => [
            ['type' => 'web_search_result', 'title' => 'Acme news', 'url' => 'https://news.example.org/acme', 'encrypted_content' => 'x', 'page_age' => null],
        ]],
        ['type' => 'text', 'text' => ($isGapPass ? "[financials] Accounts for 2024 filed.\n" : "[adverse_media] Adverse media\nOne 2021 article alleges late payments.\n\nOverall: established company.\n") . "OFFICIAL_WEBSITE: " . ($isGapPass ? 'none' : 'acme.example') . "\nVAT_NUMBER: " . ($isGapPass ? 'none' : 'MT 1234-5678') . "\nPEOPLE: " . ($isGapPass ? 'none' : 'Joe Borg (director); Maria Vella (shareholder)')],
    ]);
} else {
    $cat = fn($s, $a = true) => ['score' => $s, 'applicable' => $a, 'rationale' => "Mock rationale $s"];
    $keys = $req['output_config']['format']['schema']['properties']['checklist']['items']['properties']['key']['enum'] ?? [];
    $second = str_contains(json_encode($req['messages']), 'SECOND PASS');
    $statuses = ['clear', 'concern', 'not_found', 'clear', 'adverse'];
    $checklist = [];
    foreach ($keys as $i => $k) {
        $st = (!$second && $k === 'financials') ? 'not_checked' : $statuses[$i % 5];
        if (!$second && getenv('MOCK_ALL_GAPS')) {
            $st = 'not_found';
        }
        $checklist[] = ['key' => $k, 'status' => $st, 'finding' => "Mock finding for $k.", 'sources' => $st === 'not_checked' ? [] : ['https://example.org/acme']];
    }
    echo $msg('end_turn', [['type' => 'text', 'text' => json_encode([
        'categories' => ['identity' => $cat(88), 'legal' => $cat(90), 'financial' => $cat(65), 'reputation' => $cat(60), 'cyber' => $cat(75)],
        'checklist' => $checklist,
        'red_flags' => [['severity' => 'medium', 'title' => 'Late payment allegations', 'detail' => 'A 2021 article reports late payments to suppliers.']],
        'summary' => 'Acme Ltd is an established Maltese company with no sanctions exposure. One historical report of late supplier payments warrants a reference check.',
        'recommendations' => ['Request two supplier references.', 'Obtain latest audited accounts.'],
        'confidence' => 'medium',
    ])]]);
}
