<?php
declare(strict_types=1);

/**
 * One-time installer. Creates the database tables, the first admin user and the config file.
 * It locks itself after a successful run (storage/installed.lock). Delete this file afterwards.
 */
require __DIR__ . '/app/bootstrap.php';

$lock = STORAGE_DIR . '/installed.lock';
$errors = [];
$done = false;

if (is_file($lock)) {
    http_response_code(403);
    exit('Already installed. Delete install.php from the server.');
}

$checks = [
    'PHP 8.1 or newer' => version_compare(PHP_VERSION, '8.1.0', '>='),
    'PDO MySQL extension' => extension_loaded('pdo_mysql'),
    'cURL extension' => extension_loaded('curl'),
    'OpenSSL extension' => extension_loaded('openssl'),
    'mbstring extension' => extension_loaded('mbstring'),
    'storage/ is writable' => is_writable(STORAGE_DIR),
    'app/ is writable (for config.php)' => is_writable(APP_DIR) || config_path() !== null,
    'vendor/ libraries present' => is_file(APP_ROOT . '/vendor/autoload.php'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $driver = post('db_driver') === 'sqlite' ? 'sqlite' : 'mysql';
    $cfg = [
        'db' => $driver === 'sqlite'
            ? ['driver' => 'sqlite', 'path' => STORAGE_DIR . '/diligence.sqlite']
            : ['driver' => 'mysql', 'host' => post('db_host', 'localhost'), 'port' => (int) post('db_port', '3306'),
               'name' => post('db_name'), 'user' => post('db_user'), 'pass' => (string) ($_POST['db_pass'] ?? '')],
        'anthropic' => ['api_key' => post('anthropic_key'), 'model' => 'claude-opus-5-5', 'profile' => 'balanced', 'fast_mode' => false],
        'opensanctions' => ['api_key' => post('opensanctions_key')],
        'cron_token' => bin2hex(random_bytes(16)),
        'timezone' => 'Europe/Malta',
        'retention_years' => 5,
        'upload_max_mb' => 20,
    ];
    $email = strtolower(post('admin_email'));
    $pw = (string) ($_POST['admin_password'] ?? '');
    if (post('admin_name') === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter the admin name and a valid email.';
    }
    if (strlen($pw) < 10) {
        $errors[] = 'The admin password must be at least 10 characters.';
    }
    if (!$errors) {
        try {
            if ($driver === 'sqlite') {
                $pdo = new PDO('sqlite:' . $cfg['db']['path']);
            } else {
                $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $cfg['db']['host'], $cfg['db']['port'], $cfg['db']['name']),
                    $cfg['db']['user'], $cfg['db']['pass']);
            }
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            foreach (schema_sql($driver) as $sql) {
                $pdo->exec($sql);
            }
            $st = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $st->execute([$email]);
            if (!$st->fetch()) {
                $pdo->prepare('INSERT INTO users (name, email, password_hash, role, active, created_at) VALUES (?,?,?,?,1,?)')
                    ->execute([post('admin_name'), $email, password_hash($pw, PASSWORD_DEFAULT), 'admin', now()]);
            }
            $php = "<?php\n// Written by install.php on " . now() . ". Keep this file private.\nreturn " . var_export($cfg, true) . ";\n";
            if (config_path() === null && file_put_contents(APP_DIR . '/config.php', $php) === false) {
                throw new RuntimeException('Could not write app/config.php. Check folder permissions.');
            }
            @chmod(APP_DIR . '/config.php', 0600);
            file_put_contents($lock, now());
            $done = true;
        } catch (Throwable $e) {
            $errors[] = 'Setup failed: ' . $e->getMessage();
        }
    }
}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Install · ThinkOTB Diligence</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;900&display=swap">
<link rel="stylesheet" href="assets/app.css?v=<?= APP_VERSION ?>"></head>
<body class="install">
<div class="topbar"></div>
<main class="main" style="max-width:820px;margin:0 auto">
  <div class="auth-brand"><?php $markSize = 44; require APP_DIR . '/views/partials/logo.php'; ?></div>
  <p class="eyebrow">Setup</p><h1>Install ThinkOTB Diligence</h1>
  <?php if ($done): ?>
    <div class="flash flash-ok">Installed. <strong>Now delete install.php from the server</strong>, then <a href="index.php">sign in</a>.</div>
    <p>Next: add an hourly cron job in SiteGround Site Tools &gt; Devs &gt; Cron Jobs:<br><code>php <?= e(APP_ROOT) ?>/cron.php</code></p>
  <?php else: ?>
    <section class="card"><h2>Server check</h2><ul class="checks">
      <?php foreach ($checks as $l => $ok): ?><li class="chk-<?= $ok ? 'pass' : 'fail' ?>"><span class="chk-dot"></span><div><strong><?= e($l) ?></strong></div><span></span></li><?php endforeach; ?>
    </ul></section>
    <?php foreach ($errors as $er): ?><div class="flash flash-error"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post" class="card form-grid">
      <?= csrf_field() ?>
      <h2 class="span-2">Database</h2>
      <label class="span-2">Type<select name="db_driver"><option value="mysql">MySQL (SiteGround)</option><option value="sqlite">SQLite (testing only)</option></select></label>
      <label>Host<input name="db_host" value="localhost"></label>
      <label>Port<input name="db_port" value="3306"></label>
      <label>Database name<input name="db_name" value="<?= e(post('db_name')) ?>"></label>
      <label>Database user<input name="db_user" value="<?= e(post('db_user')) ?>"></label>
      <label class="span-2">Database password<input type="password" name="db_pass"></label>
      <h2 class="span-2 mt">First admin</h2>
      <label>Name<input name="admin_name" value="<?= e(post('admin_name')) ?>" required></label>
      <label>Email<input type="email" name="admin_email" value="<?= e(post('admin_email')) ?>" required></label>
      <label class="span-2">Password (10+ characters)<input type="password" name="admin_password" minlength="10" required></label>
      <h2 class="span-2 mt">API keys (can be added later in the config file)</h2>
      <label class="span-2">Anthropic API key<input name="anthropic_key" placeholder="sk-ant-..." autocomplete="off"><small>Powers AI research and scoring. Get one at console.anthropic.com.</small></label>
      <label class="span-2">OpenSanctions API key (optional)<input name="opensanctions_key" autocomplete="off"><small>Enables sanctions and PEP list screening.</small></label>
      <div class="span-2"><button class="btn btn-primary">Install</button></div>
    </form>
  <?php endif; ?>
</main>
</body></html>
