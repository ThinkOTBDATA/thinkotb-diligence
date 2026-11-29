<?php
declare(strict_types=1);

/**
 * Combines automated checks and the AI assessment into the Trust Score.
 */
final class Scoring
{
    public const LABELS = [
        'identity' => 'Identity & registration',
        'legal' => 'Legal & sanctions',
        'financial' => 'Financial health',
        'reputation' => 'Reputation & adverse media',
        'cyber' => 'Cyber & digital footprint',
    ];

    public const WEIGHTS = [
        'company' => ['identity' => 20, 'legal' => 30, 'financial' => 20, 'reputation' => 15, 'cyber' => 15],
        'individual' => ['identity' => 25, 'legal' => 40, 'financial' => 5, 'reputation' => 30, 'cyber' => 0],
        'website' => ['identity' => 15, 'legal' => 15, 'financial' => 0, 'reputation' => 25, 'cyber' => 45],
    ];

    /**
     * @param array $checks rows with category, score, status, flag?
     * @param array|null $ai structured assessment from AiAnalyst::assess()
     * @return array{score:int,categories:array,flags:array,cap:?array}
     */
    public static function compute(string $type, array $checks, ?array $ai): array
    {
        $weights = self::WEIGHTS[$type] ?? self::WEIGHTS['company'];
        $categories = [];
        foreach (self::LABELS as $cat => $label) {
            $checkScores = [];
            foreach ($checks as $c) {
                if ($c['category'] === $cat && $c['score'] !== null) {
                    $checkScores[] = (int) $c['score'];
                }
            }
            $checkAvg = $checkScores ? array_sum($checkScores) / count($checkScores) : null;
            $aiCat = $ai['categories'][$cat] ?? null;
            $aiScore = ($aiCat && ($aiCat['applicable'] ?? true)) ? max(0, min(100, (int) $aiCat['score'])) : null;

            if ($aiScore !== null && $checkAvg !== null) {
                // Hard evidence from automated checks pulls the AI view; the lower signal wins ties on risk.
                $score = (int) round(0.6 * $aiScore + 0.4 * $checkAvg);
                $score = min($score, (int) round(max($checkAvg, 0) + 30));
                $source = 'AI + automated checks';
            } elseif ($aiScore !== null) {
                $score = $aiScore;
                $source = 'AI analysis';
            } elseif ($checkAvg !== null) {
                $score = (int) round($checkAvg);
                $source = 'Automated checks';
            } else {
                $score = null;
                $source = 'No evidence';
            }
            $weight = $weights[$cat] ?? 0;
            if ($aiCat && !($aiCat['applicable'] ?? true) && $checkAvg === null) {
                $weight = 0;
            }
            $categories[$cat] = [
                'label' => $label,
                'score' => $score,
                'weight' => $weight,
                'source' => $source,
                'rationale' => $aiCat['rationale'] ?? null,
            ];
        }

        // Weighted mean over categories that have a score. Missing evidence in a weighted
        // category counts as 50 so that "we found nothing" is never rewarded with a high score.
        $sum = $wsum = 0;
        foreach ($categories as $c) {
            if ($c['weight'] <= 0) {
                continue;
            }
            $sum += ($c['score'] ?? 50) * $c['weight'];
            $wsum += $c['weight'];
        }
        $score = $wsum > 0 ? (int) round($sum / $wsum) : 50;

        // Red flags and caps.
        $flags = [];
        foreach ($ai['red_flags'] ?? [] as $f) {
            $flags[] = ['severity' => $f['severity'], 'title' => $f['title'], 'detail' => $f['detail'], 'source' => 'AI analysis'];
        }
        $cap = null;
        foreach ($checks as $c) {
            if (($c['flag'] ?? null) === 'sanction') {
                $flags[] = ['severity' => 'critical', 'title' => 'Sanctions list match', 'detail' => $c['summary'], 'source' => $c['label']];
                $cap = self::tighter($cap, 20, 'Sanctions match');
            } elseif (($c['flag'] ?? null) === 'pep') {
                $flags[] = ['severity' => 'high', 'title' => 'Politically exposed person', 'detail' => $c['summary'], 'source' => $c['label']];
                $cap = self::tighter($cap, 65, 'PEP: enhanced due diligence');
            }
            if ($c['key'] === 'domain_age' && ($c['detail']['age_days'] ?? 9999) < 30) {
                $flags[] = ['severity' => 'high', 'title' => 'Newly registered domain', 'detail' => $c['summary'], 'source' => $c['label']];
                $cap = self::tighter($cap, 45, 'Domain under 30 days old');
            }
        }
        $critical = count(array_filter($flags, fn($f) => $f['severity'] === 'critical'));
        $high = count(array_filter($flags, fn($f) => $f['severity'] === 'high'));
        if ($critical > 0) {
            $cap = self::tighter($cap, 25, 'Critical red flag');
        } elseif ($high >= 2) {
            $cap = self::tighter($cap, 55, 'Multiple high-severity red flags');
        }
        if ($cap !== null && $score > $cap['max']) {
            $score = $cap['max'];
        } else {
            $cap = null;
        }

        usort($flags, fn($a, $b) => self::sevRank($a['severity']) <=> self::sevRank($b['severity']));
        return ['score' => max(0, min(100, $score)), 'categories' => $categories, 'flags' => $flags, 'cap' => $cap];
    }

    private static function tighter(?array $cap, int $max, string $reason): array
    {
        return ($cap === null || $max < $cap['max']) ? ['max' => $max, 'reason' => $reason] : $cap;
    }

    public static function sevRank(string $s): int
    {
        return ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3][$s] ?? 4;
    }
}
