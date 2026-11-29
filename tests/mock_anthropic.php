<?php
// Minimal stand-in for the Messages API, for local tests only. Logs each request body.
$body = file_get_contents('php://input');
@mkdir(__DIR__ . '/tmp');
file_put_contents(__DIR__ . '/tmp/requests.log', $body . "\n", FILE_APPEND);
$req = json_decode($body, true);
usleep((int) (getenv("MOCK_DELAY_MS") ?: 0) * 1000);
header('Content-Type: application/json');
$hasSearch = !empty($req['tools']);
if ($hasSearch) {
    echo json_encode([
        'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => $req['model'],
        'stop_reason' => 'end_turn', 'stop_sequence' => null,
        'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
        'content' => [
            ['type' => 'server_tool_use', 'id' => 'srvtoolu_1', 'name' => 'web_search', 'input' => ['query' => 'acme']],
            ['type' => 'web_search_tool_result', 'tool_use_id' => 'srvtoolu_1', 'content' => [
                ['type' => 'web_search_result', 'title' => 'Acme Ltd - Registry', 'url' => 'https://example.org/acme', 'encrypted_content' => 'x', 'page_age' => null],
            ]],
            ['type' => 'text', 'text' => "Identity\nAcme Ltd appears in the registry since 2009.\n\nLegal & sanctions\nNo sanctions found.\n\nReputation & adverse media\nOne 2021 article alleges late payments to suppliers."],
        ],
    ]);
} else {
    $cat = fn($s, $a = true) => ['score' => $s, 'applicable' => $a, 'rationale' => "Mock rationale $s"];
    echo json_encode([
        'id' => 'msg_2', 'type' => 'message', 'role' => 'assistant', 'model' => $req['model'],
        'stop_reason' => 'end_turn', 'stop_sequence' => null,
        'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
        'content' => [['type' => 'text', 'text' => json_encode([
            'categories' => ['identity' => $cat(88), 'legal' => $cat(90), 'financial' => $cat(65), 'reputation' => $cat(60), 'cyber' => $cat(75)],
            'red_flags' => [['severity' => 'medium', 'title' => 'Late payment allegations', 'detail' => 'A 2021 article reports late payments to suppliers.']],
            'summary' => 'Acme Ltd is an established Maltese company with no sanctions exposure. One historical report of late supplier payments warrants a reference check.',
            'recommendations' => ['Request two supplier references.', 'Obtain latest audited accounts.'],
            'confidence' => 'medium',
        ])]],
    ]);
}
