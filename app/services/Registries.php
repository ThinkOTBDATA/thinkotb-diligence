<?php
declare(strict_types=1);

/**
 * Automated look-ups against official and open registries, so key facts do not
 * depend on what the AI researcher happens to find:
 *  - EU VIES: is a VAT number valid, and whose is it (free, no key)
 *  - GLEIF: Legal Entity Identifier record (free, no key)
 *  - OpenCorporates: company registry record and officers (needs an API token)
 */
final class Registries
{
    private const COUNTRIES = [
        'AT' => 'austria', 'BE' => 'belgium', 'BG' => 'bulgaria', 'HR' => 'croatia', 'CY' => 'cyprus',
        'CZ' => 'czech republic|czechia', 'DK' => 'denmark', 'EE' => 'estonia', 'FI' => 'finland', 'FR' => 'france',
        'DE' => 'germany', 'GR' => 'greece', 'HU' => 'hungary', 'IE' => 'ireland', 'IT' => 'italy', 'LV' => 'latvia',
        'LT' => 'lithuania', 'LU' => 'luxembourg', 'MT' => 'malta', 'NL' => 'netherlands|holland', 'PL' => 'poland',
        'PT' => 'portugal', 'RO' => 'romania', 'SK' => 'slovakia', 'SI' => 'slovenia', 'ES' => 'spain', 'SE' => 'sweden',
        'GB' => 'united kingdom|uk|great britain|england|scotland|wales', 'US' => 'united states|usa|us', 'CH' => 'switzerland',
        'GI' => 'gibraltar', 'IM' => 'isle of man', 'JE' => 'jersey', 'GG' => 'guernsey', 'AE' => 'united arab emirates|uae|dubai',
        'NO' => 'norway', 'IS' => 'iceland', 'LI' => 'liechtenstein', 'CA' => 'canada', 'AU' => 'australia', 'SG' => 'singapore',
        'HK' => 'hong kong', 'IL' => 'israel', 'TR' => 'turkey|türkiye', 'UA' => 'ukraine', 'RU' => 'russia', 'IN' => 'india',
    ];
    private const EU = ['AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV',
        'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE'];

    public static function countryCode(?string $country): ?string
    {
        $c = strtolower(trim((string) $country));
        if ($c === '') {
            return null;
        }
        if (strlen($c) === 2 && isset(self::COUNTRIES[strtoupper($c)])) {
            return strtoupper($c);
        }
        foreach (self::COUNTRIES as $code => $names) {
            if (in_array($c, explode('|', $names), true)) {
                return $code;
            }
        }
        return null;
    }

    /** Lower-case names of a country, separated by |. */
    public static function countryNames(string $code): string
    {
        return self::COUNTRIES[strtoupper($code)] ?? '';
    }

    /** Find an EU VAT number in free text (case fields, or the research memo's VAT_NUMBER line). */
    public static function findVat(string $text, ?string $countryCode): ?string
    {
        $prefixes = implode('|', array_merge(self::EU, ['EL', 'XI']));
        if (preg_match('/\b(' . $prefixes . ')\s?([0-9A-Z][0-9A-Z \-.]{6,14}[0-9A-Z])\b/', strtoupper($text), $m)) {
            $num = preg_replace('/[^0-9A-Z]/', '', $m[2]);
            if (preg_match('/\d{5}/', $num)) {
                return $m[1] . $num;
            }
        }
        // A bare 8-digit number labelled VAT for a Maltese company.
        if ($countryCode === 'MT' && preg_match('/VAT[^0-9]{0,15}(\d{8})\b/i', $text, $m)) {
            return 'MT' . $m[1];
        }
        return null;
    }

    /** Validate a VAT number on the EU VIES service. */
    public static function vies(string $vat, string $subjectName): array
    {
        $base = ['key' => 'vat', 'category' => 'identity', 'label' => 'EU VAT number (VIES)', 'flag' => null];
        $cc = substr($vat, 0, 2);
        $cc = $cc === 'GR' ? 'EL' : $cc;
        $num = substr($vat, 2);
        $url = rtrim((string) config('registries.vies_url', 'https://ec.europa.eu/taxation_customs/vies/rest-api'), '/')
            . '/ms/' . rawurlencode($cc) . '/vat/' . rawurlencode($num);
        $r = Http::get($url, ['Accept: application/json'], 12);
        $d = json_decode($r['body'], true);
        if (!$r['ok'] || !is_array($d) || !array_key_exists('isValid', $d)) {
            return $base + ['status' => 'info', 'score' => null, 'detail' => ['vat' => $cc . $num],
                'summary' => "VAT number $cc$num could not be checked: the EU VIES service did not answer (HTTP {$r['status']}). Check it by hand at ec.europa.eu/taxation_customs/vies."];
        }
        $detail = ['vat' => $cc . $num, 'name' => $d['name'] ?? null, 'address' => $d['address'] ?? null, 'checked' => $d['requestDate'] ?? null, 'source' => $url];
        if (($d['userError'] ?? '') !== '' && !in_array($d['userError'], ['VALID', 'INVALID'], true)) {
            return $base + ['status' => 'info', 'score' => null, 'detail' => $detail,
                'summary' => "VAT number $cc$num could not be checked: VIES reported {$d['userError']}. Try again later."];
        }
        if (!$d['isValid']) {
            return $base + ['status' => 'warn', 'score' => 40, 'detail' => $detail,
                'summary' => "VAT number $cc$num is NOT valid on the EU VIES register. Ask the subject to confirm its VAT registration."];
        }
        $name = trim((string) ($d['name'] ?? ''));
        $match = $name === '' || $name === '---' ? null : self::similar($name, $subjectName);
        $summary = "VAT number $cc$num is valid on the EU VIES register"
            . ($name !== '' && $name !== '---' ? ", registered to \"$name\"" : '') . '.';
        if ($match === false) {
            return $base + ['status' => 'warn', 'score' => 55, 'detail' => $detail,
                'summary' => $summary . ' The registered name does not match the subject: confirm the number belongs to it.'];
        }
        return $base + ['status' => 'pass', 'score' => 100, 'detail' => $detail, 'summary' => $summary];
    }

    /** Legal Entity Identifier record from GLEIF, if the company has one. */
    public static function gleif(array $case): array
    {
        $base = ['key' => 'lei', 'category' => 'identity', 'label' => 'Legal Entity Identifier (GLEIF)', 'flag' => null];
        $url = rtrim((string) config('registries.gleif_url', 'https://api.gleif.org/api/v1'), '/')
            . '/lei-records?page[size]=5&filter[fulltext]=' . rawurlencode($case['name']);
        $cc = self::countryCode($case['country'] ?? null);
        if ($cc) {
            $url .= '&filter[entity.legalAddress.country]=' . $cc;
        }
        $r = Http::get($url, ['Accept: application/vnd.api+json'], 12);
        $d = json_decode($r['body'], true);
        if (!$r['ok'] || !is_array($d)) {
            return $base + ['status' => 'info', 'score' => null, 'detail' => [],
                'summary' => 'GLEIF did not answer (HTTP ' . $r['status'] . '). LEI not checked.'];
        }
        foreach ($d['data'] ?? [] as $rec) {
            $e = $rec['attributes']['entity'] ?? [];
            $legal = (string) ($e['legalName']['name'] ?? '');
            if (!self::similar($legal, $case['name'])) {
                continue;
            }
            $addr = $e['legalAddress'] ?? [];
            $detail = [
                'lei' => $rec['attributes']['lei'] ?? $rec['id'] ?? null,
                'legal_name' => $legal,
                'registered_as' => $e['registeredAs'] ?? null,
                'jurisdiction' => $e['jurisdiction'] ?? null,
                'legal_form' => $e['legalForm']['other'] ?? $e['legalForm']['id'] ?? null,
                'entity_status' => $e['status'] ?? null,
                'registration_status' => $rec['attributes']['registration']['status'] ?? null,
                'address' => trim(implode(', ', array_filter(array_merge((array) ($addr['addressLines'] ?? []), [$addr['city'] ?? null, $addr['country'] ?? null])))),
                'source' => 'https://search.gleif.org/#/record/' . ($rec['attributes']['lei'] ?? $rec['id'] ?? ''),
            ];
            $summary = sprintf('LEI %s for "%s"%s, entity status %s, LEI registration %s. Address: %s.',
                $detail['lei'], $legal, $detail['registered_as'] ? ' (registration no. ' . $detail['registered_as'] . ')' : '',
                strtolower((string) $detail['entity_status']), strtolower((string) $detail['registration_status']), $detail['address'] ?: 'not given');
            $inactive = strtoupper((string) $detail['entity_status']) === 'INACTIVE';
            return $base + ['status' => $inactive ? 'warn' : 'pass', 'score' => $inactive ? 40 : 100, 'detail' => $detail,
                'summary' => $summary . ($inactive ? ' The entity is recorded as INACTIVE.' : '')];
        }
        return $base + ['status' => 'info', 'score' => null, 'detail' => [],
            'summary' => 'No Legal Entity Identifier found. Common for small companies that do not trade securities; not a negative finding on its own.'];
    }

    public static function openCorporatesConfigured(): bool
    {
        return (string) config('registries.opencorporates_token', '') !== '';
    }

    /**
     * Company registry record and officers from OpenCorporates.
     * @return array{check:array,officers:string[]}
     */
    public static function openCorporates(array $case): array
    {
        $base = ['key' => 'registry_record', 'category' => 'identity', 'label' => 'Company registry record (OpenCorporates)', 'flag' => null];
        if (!self::openCorporatesConfigured()) {
            return ['check' => $base + ['status' => 'info', 'score' => null, 'detail' => [],
                'summary' => 'Not run: add an OpenCorporates API token in the config file to pull the registry record and officers automatically.'], 'officers' => []];
        }
        $api = rtrim((string) config('registries.opencorporates_url', 'https://api.opencorporates.com/v0.4'), '/');
        $token = 'api_token=' . rawurlencode((string) config('registries.opencorporates_token'));
        $cc = self::countryCode($case['country'] ?? null);
        $url = $api . '/companies/search?per_page=5&q=' . rawurlencode($case['name']) . ($cc ? '&jurisdiction_code=' . strtolower($cc) : '') . '&' . $token;
        $r = Http::get($url, ['Accept: application/json'], 15);
        $d = json_decode($r['body'], true);
        if (!$r['ok'] || !is_array($d)) {
            return ['check' => $base + ['status' => 'info', 'score' => null, 'detail' => [],
                'summary' => 'OpenCorporates did not answer (HTTP ' . $r['status'] . ').'], 'officers' => []];
        }
        $pick = null;
        foreach ($d['results']['companies'] ?? [] as $row) {
            $co = $row['company'] ?? [];
            $numMatch = !empty($case['reg_number']) && strcasecmp(preg_replace('/\s/', '', (string) $case['reg_number']), (string) ($co['company_number'] ?? '')) === 0;
            if ($numMatch || self::similar((string) ($co['name'] ?? ''), $case['name'])) {
                $pick = $co;
                if ($numMatch) {
                    break;
                }
            }
        }
        if (!$pick) {
            return ['check' => $base + ['status' => 'warn', 'score' => 55, 'detail' => ['searched' => $case['name'], 'jurisdiction' => $cc],
                'summary' => 'No company with this name was found on OpenCorporates' . ($cc ? " for $cc" : '') . '. Confirm the exact legal name and registration number.'], 'officers' => []];
        }
        $officers = [];
        $r2 = Http::get($api . '/companies/' . rawurlencode((string) $pick['jurisdiction_code']) . '/' . rawurlencode((string) $pick['company_number']) . '?' . $token, ['Accept: application/json'], 15);
        $full = json_decode($r2['body'], true)['results']['company'] ?? null;
        foreach (($full['officers'] ?? []) as $o) {
            $o = $o['officer'] ?? [];
            if (empty($o['inactive']) && empty($o['end_date']) && !empty($o['name'])) {
                $officers[] = trim($o['name'] . (!empty($o['position']) ? ' (' . $o['position'] . ')' : ''));
            }
        }
        $status = strtolower((string) ($pick['current_status'] ?? ''));
        $dissolved = !empty($pick['dissolution_date']) || preg_match('/dissolv|struck|liquidat|inactive|removed/', $status);
        $detail = [
            'name' => $pick['name'] ?? null, 'number' => $pick['company_number'] ?? null,
            'jurisdiction' => $pick['jurisdiction_code'] ?? null, 'incorporated' => $pick['incorporation_date'] ?? null,
            'type' => $pick['company_type'] ?? null, 'status' => $pick['current_status'] ?? null,
            'address' => $pick['registered_address_in_full'] ?? null, 'officers' => $officers,
            'source' => $pick['opencorporates_url'] ?? null,
        ];
        $summary = sprintf('"%s", no. %s (%s), incorporated %s, status %s.%s%s',
            $detail['name'], $detail['number'], strtoupper((string) $detail['jurisdiction']), $detail['incorporated'] ?: 'unknown',
            $detail['status'] ?: 'not stated', $detail['address'] ? ' Registered address: ' . $detail['address'] . '.' : '',
            $officers ? ' Current officers: ' . implode('; ', array_slice($officers, 0, 8)) . '.' : '');
        return ['check' => $base + ['status' => $dissolved ? 'fail' : 'pass', 'score' => $dissolved ? 10 : 100, 'detail' => $detail,
            'summary' => $summary . ($dissolved ? ' The company is not active.' : '')], 'officers' => $officers];
    }

    /** Loose company-name match: ignores legal suffixes, punctuation and case. Null when either is empty. */
    public static function similar(string $a, string $b): ?bool
    {
        $norm = function (string $s): string {
            $s = strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s);
            $s = preg_replace('/\b(limited|ltd|plc|llc|inc|gmbh|ag|sa|srl|spa|bv|nv|co|company|corp|corporation|holdings?|group|the|p\.?l\.?c)\b\.?/', ' ', $s);
            return preg_replace('/[^a-z0-9]/', '', $s);
        };
        $x = $norm($a);
        $y = $norm($b);
        if ($x === '' || $y === '') {
            return null;
        }
        if ($x === $y || str_contains($x, $y) || str_contains($y, $x)) {
            return true;
        }
        similar_text($x, $y, $pct);
        return $pct >= 80;
    }
}
