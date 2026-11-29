<?php
// Stand-in for VIES, GLEIF, OpenCorporates and OpenSanctions, for local tests only.
$uri = $_SERVER['REQUEST_URI'];
file_put_contents(__DIR__ . '/tmp/registries.log', $_SERVER['REQUEST_METHOD'] . ' ' . $uri . "\n" . file_get_contents('php://input') . "\n", FILE_APPEND);
header('Content-Type: application/json');
if (preg_match('#/ms/(\w+)/vat/(\w+)#', $uri, $m)) {
    echo json_encode(['isValid' => $m[2] === '12345678', 'requestDate' => '2026-11-29', 'userError' => $m[2] === '12345678' ? 'VALID' : 'INVALID', 'name' => 'ACME LIMITED', 'address' => '1 Triq il-Kbira, Valletta', 'vatNumber' => $m[2]]);
} elseif (str_contains($uri, '/lei-records')) {
    echo json_encode(['data' => [['id' => '5299001ACME', 'attributes' => ['lei' => '5299001ACME', 'entity' => [
        'legalName' => ['name' => 'Acme Limited'], 'registeredAs' => 'C 12345', 'jurisdiction' => 'MT', 'status' => 'ACTIVE',
        'legalForm' => ['id' => 'ABCD'], 'legalAddress' => ['addressLines' => ['1 Triq il-Kbira'], 'city' => 'Valletta', 'country' => 'MT']],
        'registration' => ['status' => 'ISSUED']]]]]);
} elseif (str_contains($uri, '/companies/search')) {
    echo json_encode(['results' => ['companies' => [['company' => ['name' => 'ACME LIMITED', 'company_number' => 'C12345', 'jurisdiction_code' => 'mt',
        'incorporation_date' => '2009-03-01', 'company_type' => 'Private limited liability company', 'current_status' => 'Active',
        'registered_address_in_full' => '1 Triq il-Kbira, Valletta', 'opencorporates_url' => 'https://opencorporates.com/companies/mt/C12345']]]]]);
} elseif (str_contains($uri, '/companies/mt/C12345')) {
    echo json_encode(['results' => ['company' => ['officers' => [
        ['officer' => ['name' => 'JOE BORG', 'position' => 'director']],
        ['officer' => ['name' => 'Old Director', 'position' => 'director', 'end_date' => '2015-01-01']],
    ]]]]);
} elseif (str_contains($uri, '/match/')) {
    $q = json_decode(file_get_contents('php://input'), true)['queries'] ?? [];
    $out = [];
    foreach ($q as $k => $query) {
        $name = $query['properties']['name'][0] ?? '';
        $out[$k] = ['results' => stripos($name, 'maria vella') !== false
            ? [['id' => 'Q1', 'caption' => 'Maria Vella', 'score' => 0.9, 'match' => true, 'properties' => ['topics' => ['role.pep']], 'datasets' => ['mt_pep']]]
            : []];
    }
    echo json_encode(['responses' => $out]);
} else {
    http_response_code(404);
    echo '{}';
}
