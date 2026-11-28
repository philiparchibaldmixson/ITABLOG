<?php
if (!defined('ITABLOG')) { http_response_code(403); exit; }

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c = (array) config('db', []);
    $pdo = db_connect(
        (string) ($c['host'] ?? 'localhost'),
        (int) ($c['port'] ?? 3306),
        (string) ($c['name'] ?? ''),
        (string) ($c['user'] ?? ''),
        (string) ($c['pass'] ?? '')
    );
    return $pdo;
}

function db_connect(string $host, int $port, string $name, string $user, string $pass): PDO
{
    $dsn = 'mysql:host=' . $host . ';port=' . $port . ';charset=utf8mb4' . ($name !== '' ? ';dbname=' . $name : '');
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    // Alinha NOW()/CURRENT_TIMESTAMP do MySQL ao fuso do PHP.
    $pdo->exec("SET time_zone = '" . date('P') . "'");
    return $pdo;
}

function db_prefix(): string
{
    return (string) config('db.prefix', 'itb_');
}

/** Executa SQL preparado. "#_tabela" vira o nome com prefixo. */
function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare(str_replace('#_', db_prefix(), $sql));
    $i = 1;
    foreach ($params as $value) {
        if (is_int($value)) {
            $stmt->bindValue($i++, $value, PDO::PARAM_INT);
        } elseif (is_bool($value)) {
            $stmt->bindValue($i++, $value ? 1 : 0, PDO::PARAM_INT);
        } elseif ($value === null) {
            $stmt->bindValue($i++, null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue($i++, (string) $value, PDO::PARAM_STR);
        }
    }
    $stmt->execute();
    return $stmt;
}

function db_row(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function db_all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function db_val(string $sql, array $params = [])
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

function db_col(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll(PDO::FETCH_COLUMN);
}

function db_insert(string $table, array $data): int
{
    $cols = array_keys($data);
    $sql = 'INSERT INTO #_' . $table . ' (`' . implode('`, `', $cols) . '`) VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')';
    q($sql, array_values($data));
    return (int) db()->lastInsertId();
}

function db_update(string $table, array $data, string $where, array $whereParams = []): int
{
    $set = [];
    foreach (array_keys($data) as $col) {
        $set[] = '`' . $col . '` = ?';
    }
    $sql = 'UPDATE #_' . $table . ' SET ' . implode(', ', $set) . ' WHERE ' . $where;
    return q($sql, array_merge(array_values($data), $whereParams))->rowCount();
}

function db_delete(string $table, string $where, array $params = []): int
{
    return q('DELETE FROM #_' . $table . ' WHERE ' . $where, $params)->rowCount();
}

function db_tx(callable $fn)
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $result = $fn();
        $pdo->commit();
        return $result;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

/** Placeholders "?, ?, ?" para cláusulas IN. */
function db_in(array $values): string
{
    return implode(', ', array_fill(0, max(1, count($values)), '?'));
}

function like_escape(string $term): string
{
    return '%' . addcslashes($term, '%_\\') . '%';
}
