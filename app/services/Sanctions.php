<?php
declare(strict_types=1);

/**
 * Sanctions and PEP screening through the OpenSanctions matching API.
 * https://www.opensanctions.org/docs/api/matching/
 * Free for non-commercial use; a commercial licence is needed for client work.
 */
final class Sanctions
{
    public static function configured(): bool
    {
        return (string) config('opensanctions.api_key', '') !== '';
    }

    public static function screen(array $case): array
    {
        $label = 'Sanctions, PEP and watchlists';
        if (!self::configured()) {
            return ['key' => 'sanctions', 'category' => 'legal', 'label' => $label, 'status' => 'info', 'score' => null,
                'summary' => 'Not run: add an OpenSanctions API key in the config file to enable automated list screening.',
                'detail' => [], 'flag' => null];
        }

        $schema = $case['subject_type'] === 'individual' ? 'Person' : 'Company';
        $props = ['name' => [$case['name']]];
        if (!empty($case['country'])) {
            $props[$schema === 'Person' ? 'nationality' : 'jurisdiction'] = [$case['country']];
        }
        if ($schema === 'Person' && !empty($case['date_of_birth'])) {
            $props['birthDate'] = [$case['date_of_birth']];
        }
        if ($schema === 'Company' && !empty($case['reg_number'])) {
            $props['registrationNumber'] = [$case['reg_number']];
        }

        $r = Http::postJson(rtrim((string) config('opensanctions.url', 'https://api.opensanctions.org'), '/') . '/match/default',
            ['queries' => ['q1' => ['schema' => $schema, 'properties' => $props]]],
            ['Authorization: ApiKey ' . config('opensanctions.api_key')], 12);
        $data = json_decode($r['body'], true);
        if (!$r['ok'] || !is_array($data)) {
            return ['key' => 'sanctions', 'category' => 'legal', 'label' => $label, 'status' => 'error', 'score' => null,
                'summary' => 'Screening service returned HTTP ' . $r['status'] . '.', 'detail' => [], 'flag' => null];
        }

        $results = $data['responses']['q1']['results'] ?? [];
        $hits = [];
        foreach ($results as $res) {
            $score = (float) ($res['score'] ?? 0);
            if ($score < 0.6) {
                continue;
            }
            $hits[] = [
                'caption' => $res['caption'] ?? '',
                'score' => round($score, 2),
                'match' => (bool) ($res['match'] ?? false),
                'topics' => $res['properties']['topics'] ?? [],
                'datasets' => array_slice($res['datasets'] ?? [], 0, 6),
                'url' => isset($res['id']) ? 'https://www.opensanctions.org/entities/' . rawurlencode($res['id']) . '/' : null,
            ];
        }

        $sanction = $pep = false;
        foreach ($hits as $h) {
            if (!$h['match'] && $h['score'] < 0.8) {
                continue;
            }
            foreach ($h['topics'] as $t) {
                if (str_starts_with($t, 'sanction')) {
                    $sanction = true;
                }
                if (str_starts_with($t, 'role.pep') || $t === 'role.rca') {
                    $pep = true;
                }
            }
        }

        $base = ['key' => 'sanctions', 'category' => 'legal', 'label' => $label, 'detail' => ['hits' => $hits]];
        if ($sanction) {
            return $base + ['status' => 'fail', 'score' => 0, 'flag' => 'sanction',
                'summary' => 'Probable match on a sanctions list: ' . $hits[0]['caption'] . '. Manual confirmation required.'];
        }
        if ($pep) {
            return $base + ['status' => 'warn', 'score' => 45, 'flag' => 'pep',
                'summary' => 'Probable politically exposed person (PEP) or close associate. Enhanced due diligence applies.'];
        }
        if ($hits) {
            return $base + ['status' => 'warn', 'score' => 70, 'flag' => null,
                'summary' => count($hits) . ' possible name match(es) with low certainty. Review and discount if not the same subject.'];
        }
        return $base + ['status' => 'pass', 'score' => 100, 'flag' => null,
            'summary' => 'No matches on sanctions, PEP or watchlist datasets.'];
    }

    /**
     * Screen the people behind a company (directors, owners) in one batch request.
     * @param string[] $names e.g. "Jane Borg (director)"
     */
    public static function screenPeople(?array $names, ?string $country = null): array
    {
        $names ??= [];
        $base = ['key' => 'people_sanctions', 'category' => 'legal', 'label' => 'Sanctions and PEP: directors and owners'];
        $clean = [];
        foreach ($names as $n) {
            $n = trim(preg_replace('/\s*\(.*?\)\s*/', ' ', (string) $n));
            if ($n !== '' && mb_strlen($n) <= 80 && str_contains($n, ' ')) {
                $clean[mb_strtolower($n)] = $n;
            }
        }
        $clean = array_slice(array_values($clean), 0, 10);
        if (!$clean) {
            return $base + ['status' => 'info', 'score' => null, 'flag' => null, 'detail' => [],
                'summary' => 'No directors or owners were identified by name, so they could not be screened individually.'];
        }
        if (!self::configured()) {
            return $base + ['status' => 'info', 'score' => null, 'flag' => null, 'detail' => ['people' => $clean],
                'summary' => 'Not run: add an OpenSanctions API key to screen ' . implode(', ', $clean) . '.'];
        }
        $queries = [];
        foreach ($clean as $i => $n) {
            $props = ['name' => [$n]];
            if ($country) {
                $props['country'] = [$country];
            }
            $queries['p' . $i] = ['schema' => 'Person', 'properties' => $props];
        }
        $r = Http::postJson(rtrim((string) config('opensanctions.url', 'https://api.opensanctions.org'), '/') . '/match/default', ['queries' => $queries],
            ['Authorization: ApiKey ' . config('opensanctions.api_key')], 20);
        $data = json_decode($r['body'], true);
        if (!$r['ok'] || !is_array($data)) {
            return $base + ['status' => 'error', 'score' => null, 'flag' => null, 'detail' => ['people' => $clean],
                'summary' => 'Screening service returned HTTP ' . $r['status'] . ' for the directors and owners.'];
        }
        $sanctioned = $peps = $possible = [];
        $hitsAll = [];
        foreach ($clean as $i => $n) {
            foreach ($data['responses']['p' . $i]['results'] ?? [] as $res) {
                $score = (float) ($res['score'] ?? 0);
                if ($score < 0.7) {
                    continue;
                }
                $topics = $res['properties']['topics'] ?? [];
                $hitsAll[] = ['person' => $n, 'caption' => $res['caption'] ?? '', 'score' => round($score, 2), 'topics' => $topics,
                    'url' => isset($res['id']) ? 'https://www.opensanctions.org/entities/' . rawurlencode($res['id']) . '/' : null];
                $strong = !empty($res['match']) || $score >= 0.85;
                foreach ($topics as $t) {
                    if ($strong && str_starts_with($t, 'sanction')) {
                        $sanctioned[$n] = $res['caption'] ?? $n;
                    } elseif ($strong && (str_starts_with($t, 'role.pep') || $t === 'role.rca')) {
                        $peps[$n] = $res['caption'] ?? $n;
                    }
                }
                $possible[$n] = true;
            }
        }
        $detail = ['people' => $clean, 'hits' => $hitsAll];
        $list = implode(', ', $clean);
        if ($sanctioned) {
            return $base + ['status' => 'fail', 'score' => 0, 'flag' => 'sanction', 'detail' => $detail,
                'summary' => 'Probable sanctions match for ' . implode(', ', array_keys($sanctioned)) . '. Manual confirmation required.'];
        }
        if ($peps) {
            return $base + ['status' => 'warn', 'score' => 50, 'flag' => 'pep', 'detail' => $detail,
                'summary' => 'Probable politically exposed person: ' . implode(', ', array_keys($peps)) . '. Enhanced due diligence applies.'];
        }
        if ($possible) {
            return $base + ['status' => 'warn', 'score' => 75, 'flag' => null, 'detail' => $detail,
                'summary' => 'Possible low-certainty name matches for ' . implode(', ', array_keys($possible)) . '. Screened: ' . $list . '.'];
        }
        return $base + ['status' => 'pass', 'score' => 100, 'flag' => null, 'detail' => $detail,
            'summary' => 'No sanctions, PEP or watchlist matches for ' . $list . '.'];
    }
}
