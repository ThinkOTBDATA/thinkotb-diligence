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

        $r = Http::postJson('https://api.opensanctions.org/match/default',
            ['queries' => ['q1' => ['schema' => $schema, 'properties' => $props]]],
            ['Authorization: ApiKey ' . config('opensanctions.api_key')], 25);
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
}
