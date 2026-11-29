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
        Progress::start($caseId);

        $checks = [];
        $errors = [];
        $timings = [];
        $t = microtime(true);
        $lap = function (string $stage) use (&$t, &$timings, $caseId): void {
            $secs = round(microtime(true) - $t, 1);
            $timings[$stage] = $secs;
            Progress::log($caseId, sprintf('%s took %.1fs', $stage, $secs));
            $t = microtime(true);
        };
        $t0 = $t;

        // 1. Website / domain checks
        $domain = normalize_domain((string) ($case['website'] ?? ''));
        if (!$domain && $case['subject_type'] === 'website') {
            $domain = normalize_domain($case['name']);
        }
        if (!$domain && preg_match('#(?:https?://|www\.)[^\s,;)]+#i', (string) $case['context'], $m)) {
            $domain = normalize_domain($m[0]); // a link pasted in the analyst's context
        }
        if ($domain) {
            foreach (WebsiteChecks::run($domain, fn(string $label) => Progress::step($caseId, $label)) as $c) {
                $checks[] = $c;
                Progress::log($caseId, $c['label'] . ': ' . strtoupper($c['status']) . ($c['score'] !== null ? ' (' . $c['score'] . ')' : ''));
            }
            $lap('Technical checks');
        } else {
            Progress::log($caseId, 'No website supplied: the AI researcher will look for the official site');
        }

        // 2. Sanctions / PEP (companies and individuals; for websites, the operator name if given)
        if ($case['subject_type'] !== 'website') {
            Progress::step($caseId, 'Screening sanctions, PEP and watchlists');
            $c = Sanctions::screen($case);
            $checks[] = $c;
            Progress::log($caseId, $c['label'] . ': ' . strtoupper($c['status']));
            $lap('Watchlist screening');
        }

        // 3. AI research + assessment against the explicit checklist
        $ai = null;
        $checklist = [];
        $research = ['memo' => '', 'sources' => []];
        if (AiAnalyst::configured()) {
            $d = AiAnalyst::depth($case);
            $n = count(Checklist::items($case['subject_type']));
            try {
                Progress::step($caseId, "AI agent researching $n checklist items ({$d['searches']} searches)");
                $research = AiAnalyst::research($case);
                Progress::log($caseId, count($research['sources']) . ' sources reviewed');
                $lap('AI research');
                // Run the technical website checks on a site the researcher found, if none was supplied.
                if (!$domain && !empty($research['website'])) {
                    $domain = $research['website'];
                    Progress::log($caseId, "Official website identified: $domain");
                    foreach (WebsiteChecks::run($domain, fn(string $label) => Progress::step($caseId, $label)) as $c) {
                        $c['summary'] = "[$domain, found by research] " . $c['summary'];
                        $checks[] = $c;
                        Progress::log($caseId, $c['label'] . ': ' . strtoupper($c['status']) . ($c['score'] !== null ? ' (' . $c['score'] . ')' : ''));
                    }
                    $lap('Technical checks');
                }
            } catch (Throwable $e) {
                $errors[] = 'Web research failed: ' . $e->getMessage();
                app_log("case $caseId research: " . $e->getMessage());
            }
            try {
                Progress::step($caseId, 'AI analyst scoring the evidence');
                $ai = AiAnalyst::assess($case, $research['memo'], $checks);
                $checklist = Checklist::normalize($case['subject_type'], $ai['checklist'] ?? []);
                $lap('AI scoring');

                // Second pass for any checklist item the first pass did not cover.
                $gaps = array_column(array_filter($checklist, fn($i) => $i['status'] === 'not_checked'), 'key');
                if ($gaps && $research['memo'] !== '') {
                    Progress::step($caseId, 'Second pass: researching ' . count($gaps) . ' uncovered item(s)');
                    Progress::log($caseId, 'Gaps: ' . implode(', ', $gaps));
                    $more = AiAnalyst::research($case, $gaps, min($d['searches'], 2 * count($gaps) + 2));
                    $research['memo'] .= "\n\nSECOND PASS\n" . $more['memo'];
                    $research['sources'] = array_values(array_column(array_merge($research['sources'], $more['sources']), null, 'url'));
                    $lap('Second pass research');
                    Progress::step($caseId, 'AI analyst re-scoring with the new evidence');
                    $ai = AiAnalyst::assess($case, $research['memo'], $checks);
                    $checklist = Checklist::normalize($case['subject_type'], $ai['checklist'] ?? []);
                    $lap('AI re-scoring');
                }
                $cov = Checklist::coverage($checklist);
                Progress::log($caseId, sprintf('Checklist %d/%d covered: %d clear, %d concern, %d adverse, %d no information',
                    $cov['done'], $cov['total'], $cov['clear'], $cov['concern'], $cov['adverse'], $cov['not_found']));
                Progress::log($caseId, count($ai['red_flags'] ?? []) . ' red flag(s) identified');
                if ($cov['total'] && $cov['done'] / $cov['total'] < 0.7) {
                    $ai['confidence'] = 'low';
                    $errors[] = sprintf('Only %d of %d checklist items could be researched. Treat this result as preliminary.', $cov['done'], $cov['total']);
                }
            } catch (Throwable $e) {
                $errors[] = 'AI assessment failed: ' . $e->getMessage();
                app_log("case $caseId assess: " . $e->getMessage());
            }
        } else {
            $errors[] = 'AI analysis is not configured. The score uses automated checks only. Add an Anthropic API key to the config file.';
        }

        Progress::step($caseId, 'Computing Trust Score');
        $result = Scoring::compute($case['subject_type'], $checks, $ai);
        Progress::log($caseId, 'Trust Score ' . $result['score'] . '%');
        $timings['Total'] = round(microtime(true) - $t0, 1);
        app_log(sprintf('case %d timings (%s profile): %s', $caseId, AiAnalyst::profile()['name'],
            implode(', ', array_map(fn($k, $v) => "$k {$v}s", array_keys($timings), $timings))));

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
                'category_scores' => json_encode(['categories' => $result['categories'], 'cap' => $result['cap'], 'checklist' => $checklist]),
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
            Progress::finish($caseId);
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

/** File-based progress so the browser can show live screening stages. */
final class Progress
{
    private static function path(int $id): string
    {
        return STORAGE_DIR . '/logs/progress-' . $id . '.json';
    }

    private static function write(int $id, array $d): void
    {
        @file_put_contents(self::path($id), json_encode($d), LOCK_EX);
    }

    public static function read(int $id): ?array
    {
        $raw = @file_get_contents(self::path($id));
        return $raw ? json_decode($raw, true) : null;
    }

    public static function start(int $id): void
    {
        self::write($id, ['step' => 0, 'label' => 'Initialising screening', 'log' => [['t' => time(), 'm' => 'Case loaded']], 'done' => false, 'started' => time()]);
    }

    public static function step(int $id, string $label): void
    {
        $d = self::read($id) ?? ['step' => 0, 'log' => [], 'started' => time()];
        $d['step']++;
        $d['label'] = $label;
        $d['log'][] = ['t' => time(), 'm' => '▸ ' . $label];
        self::write($id, $d);
    }

    public static function log(int $id, string $msg): void
    {
        $d = self::read($id) ?? ['step' => 0, 'label' => '', 'log' => [], 'started' => time()];
        $d['log'][] = ['t' => time(), 'm' => $msg];
        $d['log'] = array_slice($d['log'], -40);
        self::write($id, $d);
    }

    public static function finish(int $id): void
    {
        $d = self::read($id) ?? ['log' => []];
        $d['done'] = true;
        $d['label'] = 'Complete';
        self::write($id, $d);
    }
}
