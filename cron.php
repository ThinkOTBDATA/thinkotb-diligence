<?php
declare(strict_types=1);

/**
 * Scheduled work: re-screens cases whose review date has passed and picks up queued cases.
 * SiteGround: Site Tools > Devs > Cron Jobs, hourly:  php /home/customer/www/diligence.thinkotb.eu/public_html/cron.php
 */
if (PHP_SAPI !== 'cli') {
    require __DIR__ . '/app/bootstrap.php';
    $token = (string) config('cron_token', '');
    if ($token === '' || !hash_equals($token, (string) ($_GET['token'] ?? ''))) {
        http_response_code(403);
        exit('Forbidden');
    }
} else {
    require __DIR__ . '/app/bootstrap.php';
}

@set_time_limit(0);
$limit = 5; // per run, to stay inside shared-hosting limits
$due = rows("SELECT id, name FROM cases
    WHERE (status = 'queued' AND updated_at < ?)
       OR (next_review_at IS NOT NULL AND next_review_at <= ? AND status NOT IN ('screening'))
    ORDER BY COALESCE(next_review_at, created_at) LIMIT $limit", [date('Y-m-d H:i:s', time() - 120), now()]);

foreach ($due as $c) {
    try {
        Screening::run((int) $c['id']);
        audit('rescreened_by_schedule', (int) $c['id']);
        echo "Screened {$c['name']}\n";
    } catch (Throwable $e) {
        app_log("cron case {$c['id']}: " . $e->getMessage());
        echo "Failed {$c['name']}: {$e->getMessage()}\n";
    }
}
// Finish screenings the browser abandoned (no progress for 3 minutes)
foreach (rows("SELECT id, name FROM cases WHERE status = 'screening'") as $c) {
    $pf = STORAGE_DIR . '/logs/progress-' . (int) $c['id'] . '.json';
    if (Screening::hasJob((int) $c['id']) && (!is_file($pf) || time() - filemtime($pf) > 180)) {
        try {
            Screening::finish((int) $c['id']);
            echo "Resumed {$c['name']}\n";
        } catch (Throwable $e) {
            app_log("cron resume case {$c['id']}: " . $e->getMessage());
        }
    }
}
// Cases stuck in 'screening' (request died) become 'Needs attention' so they can be re-screened
foreach (rows("SELECT id, status, updated_at FROM cases WHERE status = 'screening'") as $c) {
    recover_stale_screening($c);
}
file_put_contents(STORAGE_DIR . '/logs/cron.last', now());
echo 'Done: ' . count($due) . " case(s)\n";
