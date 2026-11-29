<?php
declare(strict_types=1);

/**
 * Shared PDO connection. Long AI calls leave the connection idle for minutes, and
 * MySQL on shared hosting closes idle connections ("MySQL server has gone away").
 * So after an idle gap the connection is checked and reopened if needed.
 */
function db(bool $reconnect = false): PDO
{
    static $pdo = null, $lastUsed = 0.0, $driver = null;
    $now = microtime(true);
    if ($pdo && !$reconnect && $driver === 'mysql' && $now - $lastUsed > 20 && !$pdo->inTransaction()) {
        try {
            $pdo->query('SELECT 1');
        } catch (Throwable $e) {
            $reconnect = true;
        }
    }
    if ($pdo && !$reconnect) {
        $lastUsed = $now;
        return $pdo;
    }
    $c = config('db', []);
    $driver = $c['driver'] ?? 'mysql';
    if ($driver === 'sqlite') {
        $pdo = new PDO('sqlite:' . ($c['path'] ?? STORAGE_DIR . '/diligence.sqlite'));
        $pdo->exec('PRAGMA foreign_keys = ON');
    } else {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $c['host'] ?? 'localhost', (int) ($c['port'] ?? 3306), $c['name'] ?? '');
        $pdo = new PDO($dsn, $c['user'] ?? '', $c['pass'] ?? '');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $lastUsed = microtime(true);
    return $pdo;
}

function db_gone(Throwable $e): bool
{
    $m = $e->getMessage();
    return str_contains($m, 'gone away') || str_contains($m, 'Lost connection') || str_contains($m, '2006') || str_contains($m, '2013');
}

function q(string $sql, array $params = []): PDOStatement
{
    try {
        $st = db()->prepare($sql);
        $st->execute($params);
    } catch (PDOException $e) {
        // Retry once on a dropped connection, unless we were mid-transaction (that work is lost).
        if (!db_gone($e) || db()->inTransaction()) {
            throw $e;
        }
        $st = db(true)->prepare($sql);
        $st->execute($params);
    }
    return $st;
}

function row(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r ?: null;
}

function rows(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function insert(string $table, array $data): int
{
    $cols = array_keys($data);
    $sql = sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, implode(',', $cols),
        implode(',', array_map(fn($c) => ':' . $c, $cols)));
    q($sql, $data);
    return (int) db()->lastInsertId();
}

function update(string $table, int $id, array $data): void
{
    $set = implode(',', array_map(fn($c) => "$c = :$c", array_keys($data)));
    q("UPDATE $table SET $set WHERE id = :__id", $data + ['__id' => $id]);
}

function audit(string $action, ?int $caseId = null, string $detail = ''): void
{
    try {
        insert('audit_log', [
            'user_id' => current_user()['id'] ?? null,
            'action' => $action,
            'case_id' => $caseId,
            'detail' => mb_substr($detail, 0, 1000),
            'ip' => client_ip(),
            'created_at' => now(),
        ]);
    } catch (Throwable $e) {
        app_log('audit failed: ' . $e->getMessage());
    }
}

function schema_sql(string $driver): array
{
    $pk = $driver === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
    $fk = $driver === 'sqlite' ? 'INTEGER' : 'INT UNSIGNED';
    $text = $driver === 'sqlite' ? 'TEXT' : 'MEDIUMTEXT';
    $tail = $driver === 'sqlite' ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    return [
        "CREATE TABLE IF NOT EXISTS users (
            id $pk,
            name VARCHAR(120) NOT NULL,
            email VARCHAR(190) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            role VARCHAR(20) NOT NULL DEFAULT 'analyst',
            active TINYINT NOT NULL DEFAULT 1,
            last_login DATETIME NULL,
            created_at DATETIME NOT NULL
        )$tail",
        "CREATE TABLE IF NOT EXISTS cases (
            id $pk,
            ref VARCHAR(20) NOT NULL UNIQUE,
            subject_type VARCHAR(20) NOT NULL,
            name VARCHAR(255) NOT NULL,
            country VARCHAR(80) NULL,
            reg_number VARCHAR(80) NULL,
            website VARCHAR(255) NULL,
            email VARCHAR(190) NULL,
            date_of_birth VARCHAR(20) NULL,
            nationality VARCHAR(80) NULL,
            role_or_industry VARCHAR(190) NULL,
            context $text NULL,
            lawful_basis VARCHAR(190) NULL,
            tier VARCHAR(20) NOT NULL DEFAULT 'standard',
            owner_id $fk NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'queued',
            trust_score INT NULL,
            category_scores $text NULL,
            red_flags $text NULL,
            summary $text NULL,
            recommendations $text NULL,
            sources $text NULL,
            ai_confidence VARCHAR(20) NULL,
            ai_research $text NULL,
            screen_error $text NULL,
            last_screened_at DATETIME NULL,
            review_every_days INT NOT NULL DEFAULT 0,
            next_review_at DATETIME NULL,
            retention_until DATE NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        )$tail",
        "CREATE TABLE IF NOT EXISTS checks (
            id $pk,
            case_id $fk NOT NULL,
            check_key VARCHAR(60) NOT NULL,
            category VARCHAR(30) NOT NULL,
            label VARCHAR(190) NOT NULL,
            status VARCHAR(20) NOT NULL,
            score INT NULL,
            summary VARCHAR(500) NULL,
            detail $text NULL,
            created_at DATETIME NOT NULL
        )$tail",
        "CREATE TABLE IF NOT EXISTS score_history (
            id $pk,
            case_id $fk NOT NULL,
            trust_score INT NOT NULL,
            created_at DATETIME NOT NULL
        )$tail",
        "CREATE TABLE IF NOT EXISTS notes (
            id $pk,
            case_id $fk NOT NULL,
            user_id $fk NULL,
            body $text NOT NULL,
            created_at DATETIME NOT NULL
        )$tail",
        "CREATE TABLE IF NOT EXISTS documents (
            id $pk,
            case_id $fk NOT NULL,
            user_id $fk NULL,
            original_name VARCHAR(255) NOT NULL,
            stored_name VARCHAR(80) NOT NULL,
            mime VARCHAR(120) NULL,
            size INT NOT NULL DEFAULT 0,
            label VARCHAR(120) NULL,
            created_at DATETIME NOT NULL
        )$tail",
        "CREATE TABLE IF NOT EXISTS decisions (
            id $pk,
            case_id $fk NOT NULL,
            user_id $fk NULL,
            decision VARCHAR(20) NOT NULL,
            rationale $text NULL,
            created_at DATETIME NOT NULL
        )$tail",
        "CREATE TABLE IF NOT EXISTS alerts (
            id $pk,
            case_id $fk NULL,
            severity VARCHAR(20) NOT NULL DEFAULT 'info',
            message VARCHAR(500) NOT NULL,
            is_read TINYINT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL
        )$tail",
        "CREATE TABLE IF NOT EXISTS audit_log (
            id $pk,
            user_id $fk NULL,
            action VARCHAR(60) NOT NULL,
            case_id $fk NULL,
            detail VARCHAR(1000) NULL,
            ip VARCHAR(45) NULL,
            created_at DATETIME NOT NULL
        )$tail",
    ];
}
