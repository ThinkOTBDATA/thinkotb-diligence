<?php
declare(strict_types=1);

/**
 * Runs a screening as a sequence of short stages, each in its own request.
 *
 * Shared hosting (SiteGround) stops long PHP requests, and a full screening with
 * deep research can take several minutes. So the work is split into stages
 * (checks, research lanes, scoring, gap pass, finalise). The browser asks for the
 * next stage until done; cron finishes any screening the browser abandoned.
 * Job state lives in storage/logs/job-{id}.json and a lock file stops two
 * requests from running the same case at once. A stage that dies is retried.
 */
final class Screening
{
    /** Progress weight and expected seconds of each stage, used for the progress bar. */
    private const STAGES = [
        'checks' => [6, 25, 'Running technical, registry and watchlist checks'],
        'research_a' => [14, 150, 'AI agent researching'],
        'research_b' => [14, 150, 'AI agent researching'],
        'research_c' => [12, 120, 'AI agent researching'],
        'research_d' => [12, 120, 'AI agent researching'],
        'verify' => [4, 20, 'Verifying VAT, website and the people behind the subject'],
        'site' => [4, 20, 'Verifying VAT, website and the people behind the subject'], // jobs started before v0.5
        'assess' => [10, 60, 'AI analyst scoring the evidence'],
        'gap' => [16, 150, 'Second pass on checklist items still open'],
        'reassess' => [8, 60, 'AI analyst re-scoring with the new evidence'],
        'finalize' => [2, 3, 'Computing Trust Score'],
    ];
    private const MAX_ATTEMPTS = 2;
    private const GAP_CHUNK = 4;

    /**
     * Checklist items that get the second research pass first when several are still
     * open: the ones where a miss hurts most. The second pass is capped (gap_max_items),
     * because each chunk is another full research call.
     */
    private const GAP_PRIORITY = ['directorships', 'registry', 'directors', 'ubo', 'criminal', 'litigation', 'sanctions',
        'disqualification', 'insolvency', 'regulatory', 'pep', 'operator', 'scam_reports', 'adverse_media'];

    /** Checklist items whose research gets the per-country registry searches. */
    private const REGISTRY_ITEMS = ['directorships', 'roles', 'associations', 'registry', 'directors', 'ubo', 'group', 'address', 'operator'];

    /** Run a whole screening in this process (cron and tests). */
    public static function run(int $caseId): void
    {
        self::start($caseId);
        self::finish($caseId);
    }

    /** Keep stepping until the job is complete (used by cron). */
    public static function finish(int $caseId): void
    {
        for ($i = 0; $i < 40; $i++) {
            $r = self::step($caseId);
            if ($r['done'] || $r['busy']) {
                return;
            }
        }
    }

    public static function start(int $caseId): void
    {
        $case = row('SELECT * FROM cases WHERE id = ?', [$caseId]);
        if (!$case) {
            throw new RuntimeException('Case not found');
        }
        $domain = normalize_domain((string) ($case['website'] ?? ''));
        if (!$domain && $case['subject_type'] === 'website') {
            $domain = normalize_domain($case['name']);
        }
        if (!$domain && preg_match('#(?:https?://|www\.)[^\s,;)]+#i', (string) $case['context'], $m)) {
            $domain = normalize_domain($m[0]); // a link pasted in the analyst's context
        }
        $stages = AiAnalyst::configured()
            ? ['checks', 'research_a', 'research_b', 'research_c', 'research_d', 'verify', 'assess', 'gap', 'reassess', 'finalize']
            : ['checks', 'verify', 'finalize'];
        $job = [
            'case_id' => $caseId, 'type' => $case['subject_type'], 'country' => $case['country'] ?? null, 'stages' => $stages, 'i' => 0, 'attempts' => [],
            'prior_status' => $case['status'], 'prev_score' => $case['trust_score'],
            'domain' => $domain, 'checks' => [], 'errors' => [], 'timings' => [],
            'research' => ['memo' => '', 'sources' => []], 'found_site' => null, 'vat' => null, 'people' => [],
            'ai' => null, 'checklist' => [], 'gaps' => [], 'gap_queue' => null, 'started' => microtime(true),
            'usage' => [], 'interests' => [], 'countries' => [],
        ];
        if (!AiAnalyst::configured()) {
            $job['errors'][] = 'AI analysis is not configured. The score uses automated checks only. Add an Anthropic API key to the config file.';
        }
        self::save($caseId, $job);
        update('cases', $caseId, ['status' => 'screening', 'screen_error' => null, 'updated_at' => now()]);
        Progress::start($caseId);
        self::announce($caseId, $job);
    }

    public static function hasJob(int $caseId): bool
    {
        return is_file(self::jobPath($caseId));
    }

    /**
     * Run the next stage. Returns done when the case is finished, busy when another
     * request is already working on it.
     * @return array{done:bool,busy:bool,stage:?string}
     */
    public static function step(int $caseId): array
    {
        $lock = fopen(STORAGE_DIR . '/logs/job-' . $caseId . '.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            return ['done' => false, 'busy' => true, 'stage' => null];
        }
        try {
            $job = self::load($caseId);
            if (!$job) {
                return ['done' => true, 'busy' => false, 'stage' => null];
            }
            $stage = $job['stages'][$job['i']];
            $job['attempts'][$stage] = ($job['attempts'][$stage] ?? 0) + 1;
            if ($job['attempts'][$stage] > self::MAX_ATTEMPTS && $stage !== 'finalize') {
                // The stage keeps dying (host time limit or crash): record it and move on.
                $job['errors'][] = 'Stage "' . self::label($stage, $job) . '" could not complete and was skipped.';
                app_log("case $caseId stage $stage skipped after repeated failures");
                if ($stage === 'gap' && $job['gap_queue']) {
                    // Drop the chunk that keeps failing, carry on with the rest.
                    array_splice($job['gap_queue'], 0, self::GAP_CHUNK);
                    $job['attempts'][$stage] = 0;
                    if ($job['gap_queue']) {
                        self::save($caseId, $job);
                        return ['done' => false, 'busy' => false, 'stage' => $stage];
                    }
                }
                $job['i']++;
                self::save($caseId, $job);
                self::announce($caseId, $job);
                return ['done' => false, 'busy' => false, 'stage' => $stage];
            }
            self::save($caseId, $job); // persist the attempt before doing the work
            update('cases', $caseId, ['updated_at' => now()]);

            $t = microtime(true);
            $case = row('SELECT * FROM cases WHERE id = ?', [$caseId]);
            $job['repeat'] = false;
            $done = self::runStage($stage, $case, $job);
            $job['timings'][$stage] = round(($job['timings'][$stage] ?? 0) + microtime(true) - $t, 1);
            if (microtime(true) - $t >= 1) {
                Progress::log($caseId, sprintf('%s took %.1fs', self::label($stage, $job), microtime(true) - $t));
            }
            if ($done) {
                self::clear($caseId);
                return ['done' => true, 'busy' => false, 'stage' => $stage];
            }
            if ($job['repeat']) {
                // The stage has more work (another chunk of gap items): run it again next request.
                $job['attempts'][$stage] = 0;
            } else {
                $job['i']++;
            }
            self::save($caseId, $job);
            if (!$job['repeat']) {
                self::announce($caseId, $job);
            }
            return ['done' => false, 'busy' => false, 'stage' => $stage];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private static function label(string $stage, array $job): string
    {
        if (str_starts_with($stage, 'research_')) {
            return 'AI agent researching ' . lcfirst(Checklist::laneLabel($job['type'] ?? 'company', substr($stage, -1)));
        }
        return self::STAGES[$stage][2];
    }

    /** Facts established so far, handed to each research lane so it can build on them. */
    private static function known(array $job): string
    {
        $lines = [];
        foreach ($job['checks'] as $c) {
            if (in_array($c['key'], ['registry_record', 'uk_registry', 'appointments', 'uk_disqualified', 'lei', 'vat', 'sanctions', 'people_sanctions'], true) && $c['status'] !== 'error') {
                $lines[] = "- {$c['label']}: {$c['summary']}";
            }
        }
        if ($job['domain'] || $job['found_site']) {
            $lines[] = '- Website: ' . ($job['domain'] ?: $job['found_site']);
        }
        if ($job['vat']) {
            $lines[] = '- VAT number found: ' . $job['vat'];
        }
        if ($job['people']) {
            $lines[] = '- People identified: ' . implode('; ', array_slice($job['people'], 0, 12));
        }
        if ($job['interests']) {
            $lines[] = '- Companies linked in registries: ' . implode('; ', array_slice($job['interests'], 0, 15));
        }
        return implode("\n", $lines);
    }

    /** Countries the subject is linked to: its own, nationality, the analyst's context, registry finds and (later) the research memo. */
    private static function countries(array $case, array $job, bool $withMemo = false): array
    {
        $cc = array_filter([Registries::countryCode($case['country'] ?? null), Registries::countryCode($case['nationality'] ?? null)]);
        $cc = array_merge($cc, Appointments::countriesIn((string) ($case['context'] ?? '') . ' ' . ($case['role_or_industry'] ?? '')), $job['countries']);
        if ($withMemo) {
            $cc = array_merge($cc, Appointments::countriesIn($job['research']['memo']));
        }
        if ($case['subject_type'] === 'individual') {
            $cc[] = 'GB'; // Companies House is free and searchable by person; a common home for Maltese-owned companies
        }
        return array_values(array_unique($cc));
    }

    private static function leads(array $case, array $job, array $keys, bool $withMemo = false): string
    {
        if (!array_intersect($keys, self::REGISTRY_ITEMS) || $case['subject_type'] === 'website') {
            return '';
        }
        return Appointments::leads((string) $case['name'], self::countries($case, $job, $withMemo));
    }

    /** @return bool true when the screening is complete */
    private static function runStage(string $stage, array $case, array &$job): bool
    {
        $caseId = (int) $case['id'];
        $type = $case['subject_type'];
        switch ($stage) {
            case 'checks':
                if ($job['domain']) {
                    self::websiteChecks($caseId, $job, $job['domain'], false);
                } else {
                    Progress::log($caseId, 'No website supplied: the AI researcher will look for the official site');
                }
                if ($type !== 'website') {
                    Progress::step($caseId, 'Screening sanctions, PEP and watchlists');
                    self::addCheck($caseId, $job, Sanctions::screen($case));
                }
                if ($type === 'individual') {
                    Progress::step($caseId, 'Searching company registries for directorships and shareholdings');
                    $ap = Appointments::forPerson($case);
                    self::addCheck($caseId, $job, $ap['check']);
                    if ($ap['disqualified']) {
                        self::addCheck($caseId, $job, $ap['disqualified']);
                    }
                    $job['interests'] = $ap['companies'];
                    $job['countries'] = array_values(array_unique(array_merge($job['countries'], $ap['countries'])));
                }
                if ($type === 'company') {
                    Progress::step($caseId, 'Looking up registry records (GLEIF, OpenCorporates)');
                    self::addCheck($caseId, $job, Registries::gleif($case));
                    $oc = Registries::openCorporates($case);
                    self::addCheck($caseId, $job, $oc['check']);
                    $job['people'] = array_values(array_unique(array_merge($job['people'], $oc['officers'])));
                    if ($uk = Appointments::ukCompany($case)) {
                        Progress::step($caseId, 'Looking up UK Companies House officers and owners');
                        self::addCheck($caseId, $job, $uk['check']);
                        $job['people'] = array_values(array_unique(array_merge($job['people'], $uk['people'])));
                    }
                    $vat = Registries::findVat(implode(' ', [$case['reg_number'] ?? '', $case['context'] ?? '']), Registries::countryCode($case['country'] ?? null));
                    if ($vat) {
                        $job['vat'] = $vat;
                        Progress::step($caseId, "Validating VAT number $vat on EU VIES");
                        self::addCheck($caseId, $job, Registries::vies($vat, $case['name']));
                    }
                }
                return false;

            case 'research_a':
            case 'research_b':
            case 'research_c':
            case 'research_d':
                $keys = Checklist::lane($type, substr($stage, -1));
                if (!$keys) {
                    return false;
                }
                Progress::log($caseId, 'Covering: ' . implode(', ', $keys));
                try {
                    $r = AiAnalyst::research($case, $keys, false, self::known($job), self::leads($case, $job, $keys));
                    self::absorb($caseId, $job, $r);
                } catch (Throwable $e) {
                    $job['errors'][] = 'Web research (' . Checklist::laneLabel($type, substr($stage, -1)) . ') failed: ' . $e->getMessage();
                    app_log("case $caseId $stage: " . $e->getMessage());
                }
                return false;

            case 'site':
            case 'verify':
                if (!$job['domain'] && $job['found_site']) {
                    $job['domain'] = $job['found_site'];
                    Progress::log($caseId, "Official website identified: {$job['domain']}");
                    self::websiteChecks($caseId, $job, $job['domain'], true);
                }
                if ($type === 'company') {
                    $hasVies = (bool) array_filter($job['checks'], fn($c) => $c['key'] === 'vat');
                    if ($job['vat'] && !$hasVies) {
                        Progress::step($caseId, "Validating VAT number {$job['vat']} on EU VIES");
                        self::addCheck($caseId, $job, Registries::vies($job['vat'], $case['name']));
                    }
                    Progress::step($caseId, 'Screening directors and owners against sanctions and PEP lists');
                    self::addCheck($caseId, $job, Sanctions::screenPeople((array) ($job['people'] ?? []), $case['country'] ?? null));
                }
                return false;

            case 'assess':
            case 'reassess':
                // assess = quick triage on the research model to find open items; reassess = the
                // final scoring on the main model, always run (it is the result the client sees).
                try {
                    $ai = AiAnalyst::assess($case, trim($job['research']['memo']), $job['checks'], $stage === 'assess');
                    $job['usage'] = AiAnalyst::addUsage($job['usage'], $ai['_usage'] ?? []);
                    unset($ai['_usage']);
                    $job['ai'] = $ai;
                    $job['checklist'] = Checklist::normalize($type, $job['ai']['checklist'] ?? []);
                    // Items not established get a second, deeper pass, most important first.
                    $job['gaps'] = $stage === 'assess' ? self::pickGaps($job['checklist']) : [];
                    $cov = Checklist::coverage($job['checklist']);
                    Progress::log($caseId, sprintf('Checklist %d/%d covered: %d clear, %d concern, %d adverse, %d no information',
                        $cov['done'], $cov['total'], $cov['clear'], $cov['concern'], $cov['adverse'], $cov['not_found']));
                } catch (Throwable $e) {
                    $job['errors'][] = 'AI assessment failed: ' . $e->getMessage();
                    app_log("case $caseId $stage: " . $e->getMessage());
                    $job['gaps'] = [];
                }
                return false;

            case 'gap':
                if (!$job['gaps'] || trim($job['research']['memo']) === '') {
                    $job['gaps'] = [];
                    return false;
                }
                $job['gap_queue'] ??= $job['gaps'];
                $chunk = array_slice($job['gap_queue'], 0, self::GAP_CHUNK);
                Progress::log($caseId, 'Second pass on: ' . implode(', ', $chunk));
                try {
                    $more = AiAnalyst::research($case, $chunk, true, self::known($job), self::leads($case, $job, $chunk, true));
                    $job['research']['memo'] .= "\n\nSECOND PASS\n" . $more['memo'];
                    self::absorb($caseId, $job, $more);
                } catch (Throwable $e) {
                    $job['errors'][] = 'Second pass research failed: ' . $e->getMessage();
                    app_log("case $caseId gap: " . $e->getMessage());
                }
                $job['gap_queue'] = array_values(array_slice($job['gap_queue'], self::GAP_CHUNK));
                $job['repeat'] = (bool) $job['gap_queue'];
                return false;

            case 'finalize':
                self::persist($case, $job);
                return true;
        }
        return false;
    }

    /** Open checklist items for the second pass: not researched first, then by importance, capped. */
    public static function pickGaps(array $checklist): array
    {
        $open = array_filter($checklist, fn($i) => in_array($i['status'], ['not_checked', 'not_found'], true));
        $rank = function (array $i): int {
            $p = array_search($i['key'], self::GAP_PRIORITY, true);
            return ($i['status'] === 'not_checked' ? 0 : 100) + ($p === false ? 50 : $p);
        };
        usort($open, fn($a, $b) => $rank($a) <=> $rank($b));
        $max = (int) config('anthropic.gap_max_items', AiAnalyst::profile()['name'] === 'thorough' ? 8 : 4);
        return array_slice(array_column($open, 'key'), 0, max(0, $max));
    }

    /** Fold a research result into the job. */
    private static function absorb(int $caseId, array &$job, array $r): void
    {
        $job['usage'] = AiAnalyst::addUsage($job['usage'], $r['usage'] ?? []);
        if (!str_contains($job['research']['memo'], $r['memo'])) {
            $job['research']['memo'] .= "\n\n" . $r['memo'];
        }
        $job['research']['sources'] = self::mergeSources($job['research']['sources'], $r['sources']);
        $job['found_site'] ??= $r['website'] ?? null;
        if (!$job['vat'] && !empty($r['vat'])) {
            $job['vat'] = Registries::findVat($r['vat'], Registries::countryCode($job['country'] ?? null)) ?? null;
        }
        foreach ($r['people'] ?? [] as $p) {
            if (!in_array($p, $job['people'], true)) {
                $job['people'][] = $p;
            }
        }
        Progress::log($caseId, count($r['sources']) . ' relevant sources' . (empty($r['complete']) ? ' (research ran out of turns)' : ''));
    }

    private static function addCheck(int $caseId, array &$job, array $c): void
    {
        $job['checks'] = array_values(array_filter($job['checks'], fn($x) => $x['key'] !== $c['key']));
        $job['checks'][] = $c;
        Progress::log($caseId, $c['label'] . ': ' . strtoupper($c['status']));
    }

    private static function websiteChecks(int $caseId, array &$job, string $domain, bool $found): void
    {
        foreach (WebsiteChecks::run($domain, fn(string $label) => Progress::step($caseId, $label)) as $c) {
            if ($found) {
                $c['summary'] = "[$domain, found by research] " . $c['summary'];
            }
            $job['checks'][] = $c;
            Progress::log($caseId, $c['label'] . ': ' . strtoupper($c['status']) . ($c['score'] !== null ? ' (' . $c['score'] . ')' : ''));
        }
    }

    private static function mergeSources(array $a, array $b): array
    {
        return array_values(array_column(array_merge($a, $b), null, 'url'));
    }

    private static function persist(array $case, array $job): void
    {
        $caseId = (int) $case['id'];
        $checks = $job['checks'];
        $errors = $job['errors'];
        $ai = $job['ai'];
        $checklist = $job['checklist'];
        $research = ['memo' => trim($job['research']['memo']), 'sources' => $job['research']['sources']];
        if ($checklist) {
            $cov = Checklist::coverage($checklist);
            Progress::log($caseId, count($ai['red_flags'] ?? []) . ' red flag(s) identified');
            if ($cov['total'] && $cov['done'] / $cov['total'] < 0.7) {
                $ai['confidence'] = 'low';
                $errors[] = sprintf('Only %d of %d checklist items could be researched. Treat this result as preliminary.', $cov['done'], $cov['total']);
            }
        }
        $result = Scoring::compute($case['subject_type'], $checks, $ai);
        Progress::log($caseId, 'Trust Score ' . $result['score'] . '%');
        if (!empty($job['usage']['calls'])) {
            $u = $job['usage'];
            $msg = sprintf('AI usage: %d calls, %d web searches, %s input tokens (%s from cache), %s output tokens, about US$%.2f',
                $u['calls'], $u['searches'] ?? 0, number_format($u['input'] + ($u['cache_read'] ?? 0) + ($u['cache_write'] ?? 0)),
                number_format($u['cache_read'] ?? 0), number_format($u['output']), $u['cost']);
            Progress::log($caseId, $msg);
            app_log("case $caseId $msg");
        }
        $timings = $job['timings'] + ['Total' => round(microtime(true) - $job['started'], 1)];
        app_log(sprintf('case %d timings (%s profile): %s', $caseId, AiAnalyst::profile()['name'],
            implode(', ', array_map(fn($k, $v) => "$k {$v}s", array_keys($timings), $timings))));
        $case['status'] = $job['prior_status'];
        $case['trust_score'] = $job['prev_score'];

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
            Notifier::screeningComplete($caseId);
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

    private static function jobPath(int $id): string
    {
        return STORAGE_DIR . '/logs/job-' . $id . '.json';
    }

    private static function load(int $id): ?array
    {
        $raw = @file_get_contents(self::jobPath($id));
        $job = $raw ? json_decode($raw, true) : null;
        return is_array($job) ? self::upgradeJob($job) : null;
    }

    /**
     * Fill in fields a job saved by an older version does not have, so a screening
     * that was running during a deploy carries on with the new code.
     */
    public static function upgradeJob(array $job): array
    {
        $defaults = [
            'type' => 'company', 'country' => null, 'stages' => ['finalize'], 'i' => 0, 'attempts' => [],
            'prior_status' => 'review', 'prev_score' => null, 'domain' => null, 'checks' => [], 'errors' => [],
            'timings' => [], 'research' => ['memo' => '', 'sources' => []], 'found_site' => null, 'vat' => null,
            'people' => [], 'ai' => null, 'checklist' => [], 'gaps' => [], 'gap_queue' => null, 'started' => microtime(true),
            'usage' => [], 'interests' => [], 'countries' => [],
        ];
        foreach ($defaults as $k => $v) {
            if (!array_key_exists($k, $job) || ($job[$k] === null && is_array($v))) {
                $job[$k] = $v;
            }
        }
        foreach (['checks', 'errors', 'people', 'gaps', 'attempts', 'timings', 'checklist', 'usage', 'interests', 'countries'] as $k) {
            $job[$k] = is_array($job[$k]) ? $job[$k] : [];
        }
        $job['research'] = (array) $job['research'] + ['memo' => '', 'sources' => []];
        $job['stages'] = array_values(array_filter((array) $job['stages'], fn($s) => isset(self::STAGES[$s]))) ?: ['finalize'];
        $job['i'] = min(max(0, (int) $job['i']), count($job['stages']) - 1);
        return $job;
    }

    private static function save(int $id, array $job): void
    {
        file_put_contents(self::jobPath($id), json_encode($job), LOCK_EX);
    }

    private static function clear(int $id): void
    {
        @unlink(self::jobPath($id));
    }

    /** Tell the progress bar which stage is next and how far along the job is. */
    private static function announce(int $caseId, array $job): void
    {
        $total = 0;
        foreach ($job['stages'] as $s) {
            $total += self::STAGES[$s][0];
        }
        $from = 0;
        for ($k = 0; $k < $job['i']; $k++) {
            $from += self::STAGES[$job['stages'][$k]][0];
        }
        $stage = $job['stages'][$job['i']] ?? 'finalize';
        [$w, $expect] = self::STAGES[$stage];
        $label = self::label($stage, $job);
        Progress::stage($caseId, $label, (int) round(100 * $from / $total), (int) round(100 * ($from + $w) / $total), $expect);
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
        $d['log'] = array_slice($d['log'], -40);
        self::write($id, $d);
    }

    /** A new pipeline stage: the bar moves from $from% towards $to% over about $expect seconds. */
    public static function stage(int $id, string $label, int $from, int $to, int $expect): void
    {
        $d = self::read($id) ?? ['step' => 0, 'log' => [], 'started' => time()];
        $d['step']++;
        $d['label'] = $label;
        $d['pct'] = ['from' => $from, 'to' => $to, 'since' => time(), 'expect' => $expect];
        $d['log'][] = ['t' => time(), 'm' => '▸ ' . $label];
        $d['log'] = array_slice($d['log'], -40);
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
