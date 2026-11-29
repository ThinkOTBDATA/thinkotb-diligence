<?php
declare(strict_types=1);

/**
 * Runs the full screening pipeline for one case and stores the result.
 */
final class Screening
{
    public static function run(int $caseId): void
    {
        $case = row('SELECT * FROM cases WHERE id = ?', [$caseId]);
        if (!$case) {
            throw new RuntimeException('Case not found');
        }
        update('cases', $caseId, ['status' => 'screening', 'screen_error' => null, 'updated_at' => now()]);

        $checks = [];
        $errors = [];

        // 1. Website / domain checks
        $domain = normalize_domain((string) ($case['website'] ?? ''));
        if (!$domain && $case['subject_type'] === 'website') {
            $domain = normalize_domain($case['name']);
        }
        if ($domain) {
            foreach (WebsiteChecks::run($domain) as $c) {
                $checks[] = $c;
            }
        }

        // 2. Sanctions / PEP (companies and individuals; for websites, the operator name if given)
        if ($case['subject_type'] !== 'website') {
            $checks[] = Sanctions::screen($case);
        }

        // 3. AI research + assessment
        $ai = null;
        $research = ['memo' => '', 'sources' => []];
        if (AiAnalyst::configured()) {
            try {
                $research = AiAnalyst::research($case);
            } catch (Throwable $e) {
                $errors[] = 'Web research failed: ' . $e->getMessage();
                app_log("case $caseId research: " . $e->getMessage());
            }
            try {
                $ai = AiAnalyst::assess($case, $research['memo'], $checks);
            } catch (Throwable $e) {
                $errors[] = 'AI assessment failed: ' . $e->getMessage();
                app_log("case $caseId assess: " . $e->getMessage());
            }
        } else {
            $errors[] = 'AI analysis is not configured. The score uses automated checks only. Add an Anthropic API key to the config file.';
        }

        $result = Scoring::compute($case['subject_type'], $checks, $ai);

        // Persist
        db()->beginTransaction();
        try {
            q('DELETE FROM checks WHERE case_id = ?', [$caseId]);
            foreach ($checks as $c) {
                insert('checks', [
                    'case_id' => $caseId,
                    'check_key' => $c['key'],
                    'category' => $c['category'],
                    'label' => $c['label'],
                    'status' => $c['status'],
                    'score' => $c['score'],
                    'summary' => mb_substr((string) $c['summary'], 0, 500),
                    'detail' => json_encode(($c['detail'] ?? []) + (isset($c['flag']) ? ['flag' => $c['flag']] : [])),
                    'created_at' => now(),
                ]);
            }
            $prev = $case['trust_score'] !== null ? (int) $case['trust_score'] : null;
            $nextReview = (int) $case['review_every_days'] > 0
                ? date('Y-m-d H:i:s', time() + 86400 * (int) $case['review_every_days']) : null;
            update('cases', $caseId, [
                'status' => in_array($case['status'], ['approved', 'rejected', 'escalated'], true) ? $case['status'] : 'review',
                'trust_score' => $result['score'],
                'category_scores' => json_encode(['categories' => $result['categories'], 'cap' => $result['cap']]),
                'red_flags' => json_encode($result['flags']),
                'summary' => $ai['summary'] ?? self::fallbackSummary($case, $result),
                'recommendations' => json_encode($ai['recommendations'] ?? []),
                'sources' => json_encode($research['sources']),
                'ai_confidence' => $ai['confidence'] ?? null,
                'ai_research' => $research['memo'] ?: null,
                'screen_error' => $errors ? implode("\n", $errors) : null,
                'last_screened_at' => now(),
                'next_review_at' => $nextReview,
                'updated_at' => now(),
            ]);
            insert('score_history', ['case_id' => $caseId, 'trust_score' => $result['score'], 'created_at' => now()]);

            if ($prev !== null && $result['score'] <= $prev - 10) {
                insert('alerts', [
                    'case_id' => $caseId, 'severity' => 'high',
                    'message' => sprintf('%s: Trust Score fell from %d%% to %d%% on re-screening.', $case['name'], $prev, $result['score']),
                    'created_at' => now(),
                ]);
            }
            foreach ($result['flags'] as $f) {
                if ($f['severity'] === 'critical') {
                    insert('alerts', ['case_id' => $caseId, 'severity' => 'critical',
                        'message' => $case['name'] . ': ' . $f['title'], 'created_at' => now()]);
                    break;
                }
            }
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            update('cases', $caseId, ['status' => 'error', 'screen_error' => $e->getMessage(), 'updated_at' => now()]);
            throw $e;
        }
    }

    private static function fallbackSummary(array $case, array $result): string
    {
        $band = risk_band($result['score']);
        return sprintf('%s scored %d%% (%s) on automated checks only. No AI research was performed, so reputation, legal and financial categories rely on limited evidence. Treat this as a preliminary result.',
            $case['name'], $result['score'], strtolower($band['label']));
    }
}
