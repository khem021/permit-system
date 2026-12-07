<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * One PDO connection per request. Emulation is off so placeholders are bound
 * by the server and integers come back as integers.
 */
final class Database
{
    private static ?PDO $pdo = null;

    /** Nesting level of transaction(); only level 0 begins and commits. */
    private static int $depth = 0;

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            Config::get('db.host'),
            (int) Config::get('db.port'),
            Config::get('db.database')
        );
        self::$pdo = new PDO($dsn, Config::get('db.username'), Config::get('db.password'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ]);
        self::$pdo->exec("SET time_zone = '+08:00'");
        return self::$pdo;
    }

    /** @param array<string,mixed> $params */
    public static function select(string $sql, array $params = []): array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    /** @param array<string,mixed> $params */
    public static function first(string $sql, array $params = []): ?array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        $row = $st->fetch();
        return $row === false ? null : $row;
    }

    /** @param array<string,mixed> $params */
    public static function scalar(string $sql, array $params = [])
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchColumn();
    }

    /** @param array<string,mixed> $params */
    public static function run(string $sql, array $params = []): int
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st->rowCount();
    }

    public static function insert(string $sql, array $params = []): int
    {
        self::run($sql, $params);
        return (int) self::pdo()->lastInsertId();
    }

    /**
     * Run work inside a transaction, re-entrantly.
     *
     * MySQL has no nested transactions and PDO throws "There is already an
     * active transaction" on a second beginTransaction(). Several services
     * legitimately nest: a cashier posting a payment wants the `payments`
     * insert and Workflow::transition()'s audit entry to commit together, but
     * Workflow::transition() opens a transaction of its own. A depth counter
     * lets the outermost call own the begin/commit while inner calls simply
     * join it, so the pair is atomic instead of being two separate writes.
     *
     * An exception anywhere unwinds to the outermost level, which rolls the
     * whole thing back. Catching an inner failure and carrying on therefore
     * commits the partial work — if that is not what you want, let it throw.
     */
    public static function transaction(callable $work)
    {
        $pdo = self::pdo();

        if (self::$depth === 0) {
            $pdo->beginTransaction();
        }
        self::$depth++;

        try {
            $result = $work($pdo);
        } catch (\Throwable $e) {
            self::$depth--;
            if (self::$depth === 0 && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        self::$depth--;
        if (self::$depth === 0 && $pdo->inTransaction()) {
            $pdo->commit();
        }
        return $result;
    }
}
