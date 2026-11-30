<?php
declare(strict_types=1);

/**
 * Directorships, shareholdings and company links found in company registries,
 * looked up directly instead of hoping a web search turns them up.
 *
 *  - UK Companies House (free key): officer search by name, each officer's
 *    appointments, persons with significant control (owners of 25%+) of those
 *    companies, and the disqualified directors register.
 *  - OpenCorporates (token): officer search across 140+ registries.
 *  - For every other country: exact registry pages and searches handed to the
 *    AI researcher (see leads()), in the local language and with the name in
 *    both orders, because registries such as Romania's list SURNAME first.
 *
 * Responses are cached for a week (storage/cache), so a re-screen or a retried
 * stage does not hit the registries again.
 */
final class Appointments
{
    private const MAX_OFFICERS = 5;
    private const MAX_PSC_LOOKUPS = 12;

    public static function companiesHouseConfigured(): bool
    {
        return (string) config('registries.companies_house_key', '') !== '';
    }

    /** GET a Companies House API path. @return array{ok:bool,status:int,data:?array} */
    private static function ch(string $path): array
    {
        $base = rtrim((string) config('registries.companies_house_url', 'https://api.company-information.service.gov.uk'), '/');
        $r = self::cachedGet($base . $path, [
            'Accept: application/json',
            'Authorization: Basic ' . base64_encode(config('registries.companies_house_key') . ':'),
        ]);
        $d = json_decode($r['body'], true);
        return ['ok' => $r['ok'], 'status' => $r['status'], 'data' => is_array($d) ? $d : null];
    }

    /** HTTP GET with a one-week file cache for successful answers. */
    public static function cachedGet(string $url, array $headers = [], int $timeout = 15): array
    {
        $dir = STORAGE_DIR . '/cache';
        $file = $dir . '/' . sha1($url . '|' . implode('|', $headers)) . '.json';
        $ttl = 86400 * (int) config('registries.cache_days', 7);
        if ($ttl > 0 && is_file($file) && filemtime($file) > time() - $ttl) {
            $hit = json_decode((string) file_get_contents($file), true);
            if (is_array($hit)) {
                return $hit;
            }
        }
        $r = Http::get($url, $headers, $timeout);
        if ($r['ok'] && $ttl > 0) {
            @mkdir($dir, 0755, true);
            @file_put_contents($file, json_encode(['ok' => true, 'status' => $r['status'], 'body' => $r['body'], 'headers' => [], 'url' => $r['url'] ?? $url]), LOCK_EX);
        }
        return $r;
    }

    /** Name tokens without titles, accents or punctuation. */
    private static function tokens(string $name): array
    {
        $s = strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: $name);
        $s = preg_replace('/\b(mr|mrs|ms|miss|dr|prof|sir|dame|lord|lady|hon|perit|avv|ing)\b\.?/', ' ', $s);
        return array_values(array_filter(preg_split('/[^a-z0-9]+/', $s), fn($t) => $t !== ''));
    }

    /** Every word of the subject's name appears in the registry name, in any order ("MIZZI, Edward John" matches "Edward Mizzi"). */
    public static function nameMatches(string $registryName, string $subject): bool
    {
        $want = self::tokens($subject);
        $have = self::tokens($registryName);
        if (count($want) < 2 || !$have) {
            return false;
        }
        return !array_diff($want, $have);
    }

    /**
     * Companies where an individual is or was an officer or significant owner.
     * @return array{check:array,disqualified:?array,companies:string[],countries:string[]}
     */
    public static function forPerson(array $case): array
    {
        $name = trim((string) $case['name']);
        $base = ['key' => 'appointments', 'category' => 'identity', 'label' => 'Directorships and shareholdings (company registries)', 'flag' => null];
        $dob = !empty($case['date_of_birth']) ? date_create((string) $case['date_of_birth']) : null;
        $rows = [];
        $searched = [];
        $disq = null;

        if (self::companiesHouseConfigured()) {
            $searched[] = 'UK Companies House';
            [$chRows, $disq] = self::companiesHouseOfficer($name, $dob ?: null);
            $rows = array_merge($rows, $chRows);
        }
        if (Registries::openCorporatesConfigured()) {
            $searched[] = 'OpenCorporates';
            $rows = array_merge($rows, self::openCorporatesOfficer($name));
        }
        if (!$searched) {
            return ['check' => $base + ['status' => 'info', 'score' => null, 'detail' => [],
                'summary' => 'Registry officer search not run: add a free UK Companies House API key on the Setup status page to look up directorships and shareholdings automatically. The AI researcher still searches the registries.'],
                'disqualified' => null, 'companies' => [], 'countries' => []];
        }

        // One line per company and role, newest first.
        $uniq = [];
        foreach ($rows as $r) {
            $uniq[strtolower($r['jurisdiction'] . '|' . $r['number'] . '|' . $r['role'])] ??= $r;
        }
        $rows = array_values($uniq);
        usort($rows, fn($a, $b) => strcmp((string) $b['from'], (string) $a['from']));

        $lines = $companies = $countries = [];
        foreach ($rows as $r) {
            $line = sprintf('%s (%s %s%s): %s%s%s', $r['company'], strtoupper($r['jurisdiction']), $r['number'],
                $r['status'] ? ', ' . $r['status'] : '', $r['role'],
                $r['from'] ? ' from ' . $r['from'] : '', $r['to'] ? ' to ' . $r['to'] : ' (current)');
            if ($r['dob_match'] === false) {
                continue;
            }
            $lines[] = $line . ($r['dob_match'] === true ? ' [date of birth matches]' : ' [possible namesake: no date of birth to compare]');
            $companies[] = $r['company'] . ' (' . strtoupper($r['jurisdiction']) . ')';
            $countries[] = strtoupper(substr($r['jurisdiction'], 0, 2));
        }
        $countries = array_values(array_unique(array_filter($countries)));
        $detail = ['searched' => $searched, 'appointments' => array_slice($lines, 0, 40), 'sources' => array_values(array_unique(array_column($rows, 'source')))];
        if (!$lines) {
            return ['check' => $base + ['status' => 'info', 'score' => null, 'detail' => $detail,
                'summary' => 'No directorship or significant shareholding under this name on ' . implode(' or ', $searched) . '. Registries of other countries are searched by the AI researcher.'],
                'disqualified' => $disq, 'companies' => [], 'countries' => []];
        }
        $confirmed = count(array_filter($lines, fn($l) => str_contains($l, '[date of birth matches]')));
        $summary = sprintf('%d registry appointment(s) found on %s%s: %s.', count($lines), implode(' and ', $searched),
            $confirmed ? " ($confirmed confirmed by date of birth)" : '', implode('; ', array_slice($lines, 0, 8)));
        return ['check' => $base + ['status' => 'info', 'score' => null, 'detail' => $detail, 'summary' => mb_substr($summary, 0, 490)],
            'disqualified' => $disq, 'companies' => array_values(array_unique($companies)), 'countries' => $countries];
    }

    /** @return array{0:array,1:?array} appointment rows, and the disqualified-directors check */
    private static function companiesHouseOfficer(string $name, ?DateTimeInterface $dob): array
    {
        $rows = [];
        $r = self::ch('/search/officers?items_per_page=50&q=' . rawurlencode($name));
        $officers = 0;
        foreach (($r['data']['items'] ?? []) as $it) {
            if ($officers >= self::MAX_OFFICERS || !self::nameMatches((string) ($it['title'] ?? ''), $name)) {
                continue;
            }
            $dobMatch = null;
            if ($dob && !empty($it['date_of_birth']['year'])) {
                $dobMatch = (int) $it['date_of_birth']['year'] === (int) $dob->format('Y')
                    && (empty($it['date_of_birth']['month']) || (int) $it['date_of_birth']['month'] === (int) $dob->format('n'));
                if (!$dobMatch) {
                    continue; // a different person with the same name
                }
            }
            $link = (string) ($it['links']['self'] ?? '');
            if ($link === '') {
                continue;
            }
            $officers++;
            $a = self::ch($link . (str_contains($link, '?') ? '&' : '?') . 'items_per_page=50');
            foreach (($a['data']['items'] ?? []) as $ap) {
                $co = $ap['appointed_to'] ?? [];
                $rows[] = [
                    'company' => (string) ($co['company_name'] ?? 'Unknown company'), 'number' => (string) ($co['company_number'] ?? ''),
                    'jurisdiction' => 'gb', 'status' => (string) ($co['company_status'] ?? ''),
                    'role' => (string) ($ap['officer_role'] ?? 'officer'), 'from' => (string) ($ap['appointed_on'] ?? ''),
                    'to' => (string) ($ap['resigned_on'] ?? ''), 'dob_match' => $dobMatch,
                    'source' => 'https://find-and-update.company-information.service.gov.uk' . $link,
                ];
            }
        }
        // Owners (persons with significant control) of the companies found.
        $checked = 0;
        foreach (array_unique(array_column($rows, 'number')) as $num) {
            if ($num === '' || ++$checked > self::MAX_PSC_LOOKUPS) {
                break;
            }
            $p = self::ch('/company/' . rawurlencode($num) . '/persons-with-significant-control?items_per_page=50');
            foreach (($p['data']['items'] ?? []) as $psc) {
                if (!self::nameMatches((string) ($psc['name'] ?? ''), $name)) {
                    continue;
                }
                $first = current(array_filter($rows, fn($x) => $x['number'] === $num));
                $rows[] = [
                    'company' => $first['company'], 'number' => $num, 'jurisdiction' => 'gb', 'status' => $first['status'],
                    'role' => 'owner / person with significant control (' . str_replace('-', ' ', implode(', ', (array) ($psc['natures_of_control'] ?? []))) . ')',
                    'from' => (string) ($psc['notified_on'] ?? ''), 'to' => (string) ($psc['ceased_on'] ?? ''), 'dob_match' => $first['dob_match'],
                    'source' => 'https://find-and-update.company-information.service.gov.uk/company/' . rawurlencode($num) . '/persons-with-significant-control',
                ];
            }
        }

        // UK disqualified directors register.
        $disqBase = ['key' => 'uk_disqualified', 'category' => 'legal', 'label' => 'UK disqualified directors register', 'flag' => null];
        $d = self::ch('/search/disqualified-officers?items_per_page=20&q=' . rawurlencode($name));
        if (!$d['ok'] && $d['status'] !== 404) {
            $disq = $disqBase + ['status' => 'info', 'score' => null, 'detail' => [], 'summary' => 'Companies House did not answer (HTTP ' . $d['status'] . '). Disqualifications not checked.'];
        } else {
            $hits = [];
            foreach (($d['data']['items'] ?? []) as $it) {
                if (self::nameMatches((string) ($it['title'] ?? ''), $name)) {
                    $born = isset($it['date_of_birth']) ? ' born ' . substr((string) $it['date_of_birth'], 0, 7) : '';
                    if ($dob && !empty($it['date_of_birth']) && substr((string) $it['date_of_birth'], 0, 7) !== $dob->format('Y-m')) {
                        continue;
                    }
                    $hits[] = trim(($it['title'] ?? '') . $born);
                }
            }
            $disq = $hits
                ? $disqBase + ['status' => 'warn', 'score' => 40, 'detail' => ['matches' => $hits],
                    'summary' => 'Name appears on the UK disqualified directors register: ' . implode('; ', $hits) . '. Confirm whether this is the subject.']
                : $disqBase + ['status' => 'pass', 'score' => 100, 'detail' => [],
                    'summary' => 'Not on the UK disqualified directors register (Companies House).'];
        }
        return [$rows, $disq];
    }

    private static function openCorporatesOfficer(string $name): array
    {
        $api = rtrim((string) config('registries.opencorporates_url', 'https://api.opencorporates.com/v0.4'), '/');
        $r = self::cachedGet($api . '/officers/search?per_page=50&q=' . rawurlencode($name) . '&api_token=' . rawurlencode((string) config('registries.opencorporates_token')), ['Accept: application/json']);
        $d = json_decode($r['body'], true);
        $rows = [];
        foreach (($d['results']['officers'] ?? []) as $o) {
            $o = $o['officer'] ?? [];
            if (!self::nameMatches((string) ($o['name'] ?? ''), $name)) {
                continue;
            }
            $co = $o['company'] ?? [];
            $rows[] = [
                'company' => (string) ($co['name'] ?? 'Unknown company'), 'number' => (string) ($co['company_number'] ?? ''),
                'jurisdiction' => (string) ($co['jurisdiction_code'] ?? ''), 'status' => (string) ($co['current_status'] ?? ''),
                'role' => (string) ($o['position'] ?? 'officer'), 'from' => (string) ($o['start_date'] ?? ''),
                'to' => (string) ($o['end_date'] ?? ''), 'dob_match' => null,
                'source' => (string) ($o['opencorporates_url'] ?? $co['opencorporates_url'] ?? 'https://opencorporates.com'),
            ];
        }
        return $rows;
    }

    /**
     * Officers and owners of a UK company from Companies House.
     * @return ?array{check:array,people:string[]} null when it does not apply
     */
    public static function ukCompany(array $case): ?array
    {
        if (!self::companiesHouseConfigured() || Registries::countryCode($case['country'] ?? null) !== 'GB') {
            return null;
        }
        $base = ['key' => 'uk_registry', 'category' => 'identity', 'label' => 'UK Companies House record', 'flag' => null];
        $num = strtoupper(preg_replace('/\s/', '', (string) ($case['reg_number'] ?? '')));
        $pick = null;
        if (preg_match('/^([A-Z]{2}\d{6}|\d{8})$/', $num)) {
            $c = self::ch('/company/' . rawurlencode($num));
            $pick = !empty($c['data']['company_number']) ? $c['data'] : null;
        }
        if (!$pick) {
            $s = self::ch('/search/companies?items_per_page=10&q=' . rawurlencode($case['name']));
            foreach (($s['data']['items'] ?? []) as $it) {
                if (Registries::similar((string) ($it['title'] ?? ''), $case['name'])) {
                    $pick = ['company_number' => $it['company_number'] ?? '', 'company_name' => $it['title'] ?? '',
                        'company_status' => $it['company_status'] ?? '', 'date_of_creation' => $it['date_of_creation'] ?? '',
                        'registered_office_address' => ['address_line_1' => $it['address_snippet'] ?? '']];
                    break;
                }
            }
        }
        if (!$pick) {
            return ['check' => $base + ['status' => 'warn', 'score' => 55, 'detail' => ['searched' => $case['name']],
                'summary' => 'No UK company with this name was found on Companies House. Confirm the exact legal name and company number.'], 'people' => []];
        }
        $n = (string) $pick['company_number'];
        $people = [];
        $o = self::ch('/company/' . rawurlencode($n) . '/officers?items_per_page=50');
        foreach (($o['data']['items'] ?? []) as $it) {
            if (empty($it['resigned_on']) && !empty($it['name'])) {
                $people[] = $it['name'] . ' (' . ($it['officer_role'] ?? 'officer') . ')';
            }
        }
        $owners = [];
        $p = self::ch('/company/' . rawurlencode($n) . '/persons-with-significant-control?items_per_page=50');
        foreach (($p['data']['items'] ?? []) as $it) {
            if (empty($it['ceased_on']) && !empty($it['name'])) {
                $owners[] = $it['name'] . ' (owner: ' . str_replace('-', ' ', implode(', ', (array) ($it['natures_of_control'] ?? []))) . ')';
            }
        }
        $status = strtolower((string) ($pick['company_status'] ?? ''));
        $dead = $status !== '' && $status !== 'active';
        $addr = trim(implode(', ', array_filter((array) ($pick['registered_office_address'] ?? []), 'is_string')));
        $summary = sprintf('"%s", company no. %s, incorporated %s, status %s.%s%s%s', $pick['company_name'] ?? $case['name'], $n,
            $pick['date_of_creation'] ?? 'unknown', $status ?: 'not stated', $addr ? " Registered office: $addr." : '',
            $people ? ' Officers: ' . implode('; ', array_slice($people, 0, 8)) . '.' : '',
            $owners ? ' Owners (PSC): ' . implode('; ', array_slice($owners, 0, 6)) . '.' : ' No persons with significant control listed.');
        return ['check' => $base + ['status' => $dead ? 'fail' : 'pass', 'score' => $dead ? 10 : 100,
            'detail' => ['number' => $n, 'officers' => $people, 'owners' => $owners, 'source' => 'https://find-and-update.company-information.service.gov.uk/company/' . rawurlencode($n)],
            'summary' => mb_substr($summary . ($dead ? ' The company is not active.' : ''), 0, 490)], 'people' => array_merge($people, $owners)];
    }

    /** Country codes named in free text (context, research memo). */
    public static function countriesIn(string $text): array
    {
        $found = [];
        $t = ' ' . strtolower($text) . ' ';
        foreach (self::LEADS as $cc => $_) {
            foreach (explode('|', Registries::countryNames($cc)) as $n) {
                if ($n !== '' && strlen($n) > 3 && preg_match('/\b' . preg_quote($n, '/') . '\b/', $t)) {
                    $found[] = $cc;
                    break;
                }
            }
        }
        // Local-language registry words are a strong hint too.
        if (preg_match('/\b(srl|s\.r\.l\.|asociat|onrc)\b/', $t) && str_contains($t, 'roman')) {
            $found[] = 'RO';
        }
        return array_values(array_unique($found));
    }

    /**
     * Where to look for a person's or company's registry links, per country:
     * free registry front-ends that search engines index, in the local language.
     */
    private const LEADS = [
        'GB' => ['Companies House', ['{q} site:find-and-update.company-information.service.gov.uk', '{q} director OR "person with significant control"'], 'https://find-and-update.company-information.service.gov.uk/search/officers?q={u}'],
        'MT' => ['Malta Business Registry', ['{q} director OR shareholder Malta site:opencorporates.com', '{q} "C " company Malta director OR shareholder', '{q} site:maltaceos.mt OR site:timesofmalta.com company'], null],
        'RO' => ['ONRC (Romanian trade register)', ['{r} asociat OR administrator', '{q} site:listafirme.ro OR site:termene.ro OR site:risco.ro OR site:firme.info', '{r} SRL "asociat unic" OR "administrator"', '{q} Monitorul Oficial'], null],
        'IT' => ['Registro Imprese', ['{q} socio OR amministratore', '{r} site:reportaziende.it OR site:ufficiocamerale.it'], null],
        'DE' => ['Handelsregister', ['{q} Geschäftsführer OR Gesellschafter', '{q} site:northdata.de'], null],
        'AT' => ['Firmenbuch', ['{q} Geschäftsführer OR Gesellschafter site:northdata.de OR site:firmenabc.at'], null],
        'CH' => ['Zefix', ['{q} site:moneyhouse.ch', '{q} Verwaltungsrat OR Gesellschafter'], null],
        'FR' => ['RCS / INPI', ['{q} gérant OR associé OR dirigeant', '{q} site:pappers.fr OR site:societe.com'], null],
        'ES' => ['Registro Mercantil', ['{q} administrador OR socio site:infoempresa.com OR site:librebor.me'], null],
        'NL' => ['KvK', ['{q} bestuurder OR aandeelhouder site:northdata.com OR site:oozo.nl'], null],
        'BE' => ['KBO / BCE', ['{q} bestuurder OR administrateur site:companyweb.be OR site:northdata.com'], null],
        'IE' => ['CRO', ['{q} director site:solocheck.ie OR site:vision-net.ie'], null],
        'CY' => ['Cyprus Registrar of Companies', ['{q} director OR shareholder Cyprus site:opencorporates.com OR site:cyprusregistry.com'], null],
        'BG' => ['Bulgarian Commercial Register', ['{q} управител OR съдружник', '{q} site:papagal.bg OR site:bulstat.com'], null],
        'GR' => ['GEMI', ['{q} μέτοχος OR διαχειριστής OR director Greece'], null],
        'PL' => ['KRS', ['{q} prezes OR wspólnik site:rejestr.io OR site:krs-online.com.pl'], null],
        'GI' => ['Gibraltar Companies House', ['{q} director Gibraltar company'], null],
        'US' => ['State registries', ['{q} site:opencorporates.com OR site:bizapedia.com', '{q} "registered agent" OR officer LLC'], null],
        'AE' => ['UAE free zone registries', ['{q} director OR shareholder Dubai OR "free zone" LLC'], null],
        'IN' => ['MCA (India)', ['{q} director site:zaubacorp.com OR site:tofler.in OR site:falconebiz.com'], null],
    ];

    /**
     * Registry searches for the AI researcher: the name in both orders (registries in
     * Romania, Hungary, Italy and elsewhere list SURNAME first), local-language role
     * words, and a direct registry link it can open (web fetch only opens links it was given).
     */
    public static function leads(string $name, array $countryCodes): string
    {
        $parts = preg_split('/\s+/', trim($name));
        $q = '"' . $name . '"';
        $r = count($parts) >= 2 ? '"' . end($parts) . ' ' . implode(' ', array_slice($parts, 0, -1)) . '"' : $q;
        $codes = array_values(array_unique(array_filter(array_map('strtoupper', $countryCodes), fn($c) => isset(self::LEADS[$c]))));
        $lines = [
            "- Everywhere: $q director OR shareholder OR owner | $r director OR shareholder | $q site:opencorporates.com | $q site:northdata.com | https://opencorporates.com/officers?q=" . rawurlencode($name),
        ];
        foreach ($codes as $cc) {
            [$reg, $searches, $link] = self::LEADS[$cc];
            $s = array_map(fn($x) => str_replace(['{q}', '{r}'], [$q, $r], $x), $searches);
            $lines[] = "- $cc ($reg): " . implode(' | ', $s) . ($link ? ' | open ' . str_replace('{u}', rawurlencode($name), $link) : '');
        }
        return implode("\n", $lines);
    }
}
