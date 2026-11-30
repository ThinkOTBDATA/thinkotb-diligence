<?php
declare(strict_types=1);

if (!is_file(__DIR__ . '/vendor/autoload.php')) {
    exit('Dependencies missing: upload the vendor/ folder.');
}
require __DIR__ . '/app/bootstrap.php';

if (!config_path()) {
    header('Location: install.php');
    exit;
}

$page = (string) ($_GET['p'] ?? 'dashboard');
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    csrf_check();
}

switch ($page) {
    case 'login':
        if (current_user()) {
            redirect(url());
        }
        $error = null;
        if ($method === 'POST') {
            if (attempt_login(post('email'), (string) ($_POST['password'] ?? ''))) {
                redirect(url());
            }
            $error = 'That email and password did not match, or there were too many attempts. Try again in a few minutes.';
        }
        render('login', ['error' => $error], null);
        break;

    case 'logout':
        if ($method === 'POST') {
            audit('logout');
            $_SESSION = [];
            session_destroy();
        }
        redirect(url('login'));

    case 'dashboard':
        require_login();
        $stats = row("SELECT COUNT(*) AS total,
            SUM(CASE WHEN status IN ('review','escalated','error') THEN 1 ELSE 0 END) AS open_cases,
            SUM(CASE WHEN trust_score IS NOT NULL AND trust_score < 40 THEN 1 ELSE 0 END) AS high_risk,
            AVG(trust_score) AS avg_score FROM cases");
        $dist = ['low' => 0, 'moderate' => 0, 'elevated' => 0, 'high' => 0, 'pending' => 0];
        foreach (rows('SELECT trust_score FROM cases') as $r) {
            $dist[risk_band($r['trust_score'] !== null ? (int) $r['trust_score'] : null)['key']]++;
        }
        $byType = rows('SELECT subject_type, COUNT(*) AS n FROM cases GROUP BY subject_type');
        // Screenings per day, last 14 days
        $activity = [];
        for ($i = 13; $i >= 0; $i--) {
            $activity[date('Y-m-d', strtotime("-$i days"))] = 0;
        }
        foreach (rows('SELECT created_at FROM score_history WHERE created_at >= ?', [date('Y-m-d 00:00:00', strtotime('-13 days'))]) as $r) {
            $d = substr($r['created_at'], 0, 10);
            if (isset($activity[$d])) {
                $activity[$d]++;
            }
        }
        // Latest red flags across cases
        $feed = [];
        foreach (rows("SELECT id, name, red_flags, last_screened_at FROM cases WHERE red_flags IS NOT NULL AND red_flags != '[]' ORDER BY last_screened_at DESC LIMIT 15") as $c) {
            foreach (json_decode((string) $c['red_flags'], true) ?: [] as $f) {
                $feed[] = $f + ['case_id' => $c['id'], 'case' => $c['name'], 'at' => $c['last_screened_at']];
            }
        }
        usort($feed, fn($a, $b) => [Scoring::sevRank($a['severity']), $b['at']] <=> [Scoring::sevRank($b['severity']), $a['at']]);
        render('dashboard', [
            'activity' => $activity,
            'feed' => array_slice($feed, 0, 8),
            'stats' => $stats,
            'dist' => $dist,
            'byType' => array_column($byType, 'n', 'subject_type'),
            'recent' => rows('SELECT * FROM cases ORDER BY updated_at DESC LIMIT 8'),
            'alerts' => rows('SELECT a.*, c.ref FROM alerts a LEFT JOIN cases c ON c.id = a.case_id WHERE a.is_read = 0 ORDER BY a.created_at DESC LIMIT 6'),
            'due' => rows("SELECT * FROM cases WHERE next_review_at IS NOT NULL AND next_review_at <= ? ORDER BY next_review_at LIMIT 6", [date('Y-m-d H:i:s', time() + 7 * 86400)]),
        ]);
        break;

    case 'cases':
        require_login();
        $where = [];
        $params = [];
        $f = [
            'q' => trim((string) ($_GET['q'] ?? '')),
            'type' => (string) ($_GET['type'] ?? ''),
            'status' => (string) ($_GET['status'] ?? ''),
            'band' => (string) ($_GET['band'] ?? ''),
        ];
        if ($f['q'] !== '') {
            $where[] = '(name LIKE ? OR ref LIKE ? OR website LIKE ?)';
            array_push($params, "%{$f['q']}%", "%{$f['q']}%", "%{$f['q']}%");
        }
        if (in_array($f['type'], ['company', 'individual', 'website'], true)) {
            $where[] = 'subject_type = ?';
            $params[] = $f['type'];
        }
        if ($f['status'] !== '') {
            $where[] = 'status = ?';
            $params[] = $f['status'];
        }
        $bands = ['low' => 'trust_score >= 80', 'moderate' => 'trust_score BETWEEN 60 AND 79',
            'elevated' => 'trust_score BETWEEN 40 AND 59', 'high' => 'trust_score < 40', 'pending' => 'trust_score IS NULL'];
        if (isset($bands[$f['band']])) {
            $where[] = $bands[$f['band']];
        }
        $sql = 'SELECT c.*, u.name AS owner_name FROM cases c LEFT JOIN users u ON u.id = c.owner_id'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY c.updated_at DESC LIMIT 500';
        render('cases', ['cases' => rows($sql, $params), 'f' => $f]);
        break;

    case 'new':
        require_login();
        require_can('edit');
        $type = in_array($_GET['type'] ?? '', ['company', 'individual', 'website'], true) ? $_GET['type'] : 'company';
        $errors = [];
        if ($method === 'POST') {
            $type = in_array(post('subject_type'), ['company', 'individual', 'website'], true) ? post('subject_type') : 'company';
            $name = post('name');
            if ($type === 'website') {
                $d = normalize_domain($name ?: post('website'));
                if (!$d) {
                    $errors[] = 'Enter a valid website address, for example example.com.';
                }
                $name = $d ?? $name;
            }
            if ($name === '') {
                $errors[] = 'Enter the subject\'s name.';
            }
            if ($type === 'individual' && post('lawful_basis') === '') {
                $errors[] = 'Record the lawful basis for screening this individual (GDPR).';
            }
            if (post('website') !== '' && !normalize_domain(post('website'))) {
                $errors[] = 'The website address is not valid.';
            }
            if (!$errors) {
                $ref = 'DD-' . date('y') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
                $retainYears = (int) config('retention_years', 5);
                $id = insert('cases', [
                    'ref' => $ref,
                    'subject_type' => $type,
                    'name' => mb_substr($name, 0, 255),
                    'country' => post('country') ?: null,
                    'reg_number' => post('reg_number') ?: null,
                    'website' => $type === 'website' ? $name : (post('website') ?: null),
                    'email' => post('email') ?: null,
                    'date_of_birth' => post('date_of_birth') ?: null,
                    'nationality' => post('nationality') ?: null,
                    'role_or_industry' => post('role_or_industry') ?: null,
                    'context' => post('context') ?: null,
                    'lawful_basis' => post('lawful_basis') ?: null,
                    'tier' => in_array(post('tier'), ['standard', 'enhanced', 'critical'], true) ? post('tier') : 'standard',
                    'owner_id' => current_user()['id'],
                    'status' => 'queued',
                    'review_every_days' => max(0, min(730, (int) post('review_every_days', '0'))),
                    'retention_until' => date('Y-m-d', strtotime("+$retainYears years")),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                audit('case_created', $id, "$ref $type $name");
                redirect(url('case', ['id' => $id, 'run' => 1]));
            }
        }
        render('case_new', ['type' => $type, 'errors' => $errors, 'old' => $_POST]);
        break;

    case 'case':
        require_login();
        $id = (int) ($_GET['id'] ?? 0);
        $case = row('SELECT c.*, u.name AS owner_name FROM cases c LEFT JOIN users u ON u.id = c.owner_id WHERE c.id = ?', [$id]);
        if (!$case) {
            http_response_code(404);
            exit('Case not found.');
        }
        if ($method === 'POST') {
            require_can('edit');
            $action = post('action');
            if ($action === 'note' && post('body') !== '') {
                insert('notes', ['case_id' => $id, 'user_id' => current_user()['id'], 'body' => post('body'), 'created_at' => now()]);
                audit('note_added', $id);
                flash('Note added.');
            } elseif ($action === 'decision' && in_array(post('decision'), ['approved', 'rejected', 'escalated'], true)) {
                insert('decisions', ['case_id' => $id, 'user_id' => current_user()['id'], 'decision' => post('decision'),
                    'rationale' => post('rationale'), 'created_at' => now()]);
                update('cases', $id, ['status' => post('decision'), 'updated_at' => now()]);
                audit('decision', $id, post('decision') . ': ' . post('rationale'));
                flash('Decision recorded: ' . status_label(post('decision')) . '.');
            } elseif ($action === 'upload') {
                $msg = handle_upload($id);
                flash($msg[0], $msg[1]);
            } elseif ($action === 'monitoring') {
                $days = max(0, min(730, (int) post('review_every_days')));
                update('cases', $id, ['review_every_days' => $days,
                    'next_review_at' => $days ? date('Y-m-d H:i:s', time() + 86400 * $days) : null, 'updated_at' => now()]);
                audit('monitoring_set', $id, "$days days");
                flash($days ? "Re-screening every $days days." : 'Ongoing monitoring switched off.');
            } elseif ($action === 'delete_doc') {
                $doc = row('SELECT * FROM documents WHERE id = ? AND case_id = ?', [(int) post('doc_id'), $id]);
                if ($doc) {
                    @unlink(STORAGE_DIR . '/uploads/' . $doc['stored_name']);
                    q('DELETE FROM documents WHERE id = ?', [$doc['id']]);
                    audit('document_deleted', $id, $doc['original_name']);
                    flash('Document removed.');
                }
            }
            redirect(url('case', ['id' => $id]));
        }
        audit('case_viewed', $id);
        $case = recover_stale_screening($case);
        render('case_view', [
            'case' => $case,
            'checks' => rows('SELECT * FROM checks WHERE case_id = ? ORDER BY category, id', [$id]),
            'notes' => rows('SELECT n.*, u.name AS author FROM notes n LEFT JOIN users u ON u.id = n.user_id WHERE case_id = ? ORDER BY n.created_at DESC', [$id]),
            'docs' => rows('SELECT d.*, u.name AS author FROM documents d LEFT JOIN users u ON u.id = d.user_id WHERE case_id = ? ORDER BY d.created_at DESC', [$id]),
            'decisions' => rows('SELECT d.*, u.name AS author FROM decisions d LEFT JOIN users u ON u.id = d.user_id WHERE case_id = ? ORDER BY d.created_at DESC', [$id]),
            'history' => rows('SELECT trust_score, created_at FROM score_history WHERE case_id = ? ORDER BY created_at', [$id]),
            'autorun' => !empty($_GET['run']) && $case['status'] === 'queued',
        ]);
        break;

    case 'run':
        require_login();
        require_can('edit');
        if ($method !== 'POST') {
            json_out(['error' => 'POST required'], 405);
        }
        $id = (int) ($_GET['id'] ?? 0);
        $case = row('SELECT id, status FROM cases WHERE id = ?', [$id]);
        if (!$case) {
            json_out(['error' => 'Not found'], 404);
        }
        session_write_close(); // don't block other tabs while screening runs
        ignore_user_abort(true);
        @set_time_limit(300);
        // Each request runs one stage of the screening; the browser calls again until done.
        try {
            if ($case['status'] !== 'screening' || !Screening::hasJob($id)) {
                Screening::start($id);
            }
            $r = Screening::step($id);
            if ($r['done']) {
                audit('screened', $id);
            }
            json_out(['ok' => true] + $r);
        } catch (Throwable $e) {
            app_log("screen $id failed: " . $e->getMessage());
            update('cases', $id, ['status' => 'error', 'screen_error' => $e->getMessage(), 'updated_at' => now()]);
            json_out(['ok' => false, 'done' => true, 'error' => $e->getMessage()], 500);
        }

    case 'progress':
        require_login();
        session_write_close();
        $id = (int) ($_GET['id'] ?? 0);
        $c = row('SELECT id, status, updated_at FROM cases WHERE id = ?', [$id]);
        if ($c) {
            $c = recover_stale_screening($c);
        }
        json_out(['status' => $c['status'] ?? null, 'progress' => Progress::read($id)]);

    case 'search':
        require_login();
        session_write_close();
        $term = trim((string) ($_GET['q'] ?? ''));
        $res = $term === ''
            ? rows('SELECT id, ref, name, subject_type, trust_score, status FROM cases ORDER BY updated_at DESC LIMIT 8')
            : rows('SELECT id, ref, name, subject_type, trust_score, status FROM cases WHERE name LIKE ? OR ref LIKE ? OR website LIKE ? ORDER BY updated_at DESC LIMIT 8',
                ["%$term%", "%$term%", "%$term%"]);
        json_out(['results' => array_map(fn($r) => $r + ['band' => risk_band($r['trust_score'] !== null ? (int) $r['trust_score'] : null)['key'],
            'type_label' => subject_label($r['subject_type']), 'url' => url('case', ['id' => $r['id']])], $res)]);

    case 'report':
        require_login();
        $id = (int) ($_GET['id'] ?? 0);
        $case = row('SELECT c.*, u.name AS owner_name FROM cases c LEFT JOIN users u ON u.id = c.owner_id WHERE c.id = ?', [$id]);
        if (!$case) {
            http_response_code(404);
            exit('Case not found.');
        }
        audit('report_viewed', $id);
        render('report', [
            'case' => $case,
            'checks' => rows('SELECT * FROM checks WHERE case_id = ? ORDER BY category, id', [$id]),
            'decision' => row('SELECT d.*, u.name AS author FROM decisions d LEFT JOIN users u ON u.id = d.user_id WHERE case_id = ? ORDER BY d.created_at DESC LIMIT 1', [$id]),
        ], null);
        break;

    case 'doc':
        require_login();
        $doc = row('SELECT * FROM documents WHERE id = ?', [(int) ($_GET['id'] ?? 0)]);
        $path = $doc ? STORAGE_DIR . '/uploads/' . $doc['stored_name'] : null;
        if (!$doc || !is_file($path)) {
            http_response_code(404);
            exit('Document not found.');
        }
        audit('document_downloaded', (int) $doc['case_id'], $doc['original_name']);
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $doc['original_name']) . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;

    case 'alerts':
        require_login();
        if ($method === 'POST') {
            q('UPDATE alerts SET is_read = 1 WHERE is_read = 0');
            flash('Alerts cleared.');
        }
        redirect(url());

    case 'users':
        require_login();
        require_can('admin');
        if ($method === 'POST') {
            $action = post('action');
            if ($action === 'create') {
                $email = strtolower(post('email'));
                $pw = (string) ($_POST['password'] ?? '');
                $role = in_array(post('role'), ['admin', 'analyst', 'viewer'], true) ? post('role') : 'analyst';
                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pw) < 10 || post('name') === '') {
                    flash('Enter a name, a valid email and a password of at least 10 characters.', 'error');
                } elseif (row('SELECT id FROM users WHERE email = ?', [$email])) {
                    flash('A user with that email already exists.', 'error');
                } else {
                    insert('users', ['name' => post('name'), 'email' => $email, 'password_hash' => password_hash($pw, PASSWORD_DEFAULT),
                        'role' => $role, 'active' => 1, 'created_at' => now()]);
                    audit('user_created', null, "$email ($role)");
                    flash("User $email created.");
                }
            } elseif ($action === 'toggle') {
                $uid = (int) post('user_id');
                if ($uid !== (int) current_user()['id']) {
                    q('UPDATE users SET active = 1 - active WHERE id = ?', [$uid]);
                    audit('user_toggled', null, (string) $uid);
                    flash('User updated.');
                }
            } elseif ($action === 'password') {
                $pw = (string) ($_POST['password'] ?? '');
                if (strlen($pw) >= 10) {
                    update('users', (int) post('user_id'), ['password_hash' => password_hash($pw, PASSWORD_DEFAULT)]);
                    audit('password_reset', null, post('user_id'));
                    flash('Password changed.');
                } else {
                    flash('Passwords must be at least 10 characters.', 'error');
                }
            }
            redirect(url('users'));
        }
        render('users', ['users' => rows('SELECT * FROM users ORDER BY name')]);
        break;

    case 'audit':
        require_login();
        require_can('admin');
        render('audit', ['log' => rows('SELECT a.*, u.name AS user_name, c.ref FROM audit_log a LEFT JOIN users u ON u.id = a.user_id LEFT JOIN cases c ON c.id = a.case_id ORDER BY a.id DESC LIMIT 300')]);
        break;

    case 'settings':
        require_login();
        if ($method === 'POST' && ($_POST['action'] ?? '') === 'test_email') {
            require_can('admin');
            csrf_check();
            $me = current_user();
            try {
                Notifier::send([$me['email']], 'ThinkOTB Diligence test email',
                    '<p style="font-family:Arial">Email notifications are working. You will get a message like this each time a screening completes.</p>',
                    'Email notifications are working. You will get a message like this each time a screening completes.');
                flash('Test email sent to ' . $me['email'] . '.');
            } catch (Throwable $e) {
                flash('Test email failed: ' . $e->getMessage(), 'error');
            }
            redirect(url('settings'));
        }
        if ($method === 'POST' && ($_POST['action'] ?? '') === 'save_keys') {
            require_can('admin');
            csrf_check();
            $keys = [];
            foreach (['companies_house_key', 'opencorporates_token'] as $k) {
                $v = trim((string) ($_POST[$k] ?? ''));
                if ($v !== '') {
                    $keys[$k] = preg_replace('/[^A-Za-z0-9_\-]/', '', $v);
                }
            }
            if ($keys) {
                save_local_settings(['registries' => $keys]);
                audit('settings', null, 'Saved registry API keys: ' . implode(', ', array_keys($keys)));
                flash('Keys saved. They are used from the next screening.');
            } else {
                flash('Paste a key first.', 'error');
            }
            redirect(url('settings'));
        }
        render('settings', []);
        break;

    default:
        http_response_code(404);
        exit('Page not found.');
}

function handle_upload(int $caseId): array
{
    $f = $_FILES['file'] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['Choose a file to upload.', 'error'];
    }
    $max = (int) config('upload_max_mb', 20) * 1024 * 1024;
    if ($f['size'] > $max) {
        return ['That file is larger than ' . config('upload_max_mb', 20) . ' MB.', 'error'];
    }
    $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
    $allowed = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'png', 'jpg', 'jpeg', 'msg', 'eml', 'zip'];
    if (!in_array($ext, $allowed, true)) {
        return ['That file type is not allowed. Use PDF, Office, image, email or text files.', 'error'];
    }
    $stored = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], STORAGE_DIR . '/uploads/' . $stored)) {
        return ['Upload failed: storage/uploads is not writable.', 'error'];
    }
    $mime = function_exists('mime_content_type') ? (mime_content_type(STORAGE_DIR . '/uploads/' . $stored) ?: null) : null;
    insert('documents', [
        'case_id' => $caseId, 'user_id' => current_user()['id'],
        'original_name' => mb_substr(basename((string) $f['name']), 0, 255), 'stored_name' => $stored,
        'mime' => $mime, 'size' => (int) $f['size'], 'label' => post('label') ?: null, 'created_at' => now(),
    ]);
    audit('document_uploaded', $caseId, (string) $f['name']);
    return ['Document uploaded.', 'ok'];
}
