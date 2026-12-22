<?php
declare(strict_types=1);

namespace Lite;

use PDO;

/**
 * Thin PDO wrapper for SQLite. Always prepared statements; values never go into the SQL string.
 * Opened on first use, so pages that need no data never touch the file.
 */
final class DB
{
    public int $queries = 0;
    public float $ms = 0.0;
    /** @var array<int,array{string,float}> filled only in debug mode */
    public array $log = [];
    private ?PDO $pdo = null;
    /** @var array<string,\PDOStatement> */
    private array $stmts = [];
    private int $depth = 0;

    public function __construct(private string $file, private bool $debug = false)
    {
    }

    public function pdo(): PDO
    {
        if ($this->pdo === null) {
            $this->pdo = new PDO('sqlite:' . $this->file, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 5,
            ]);
            // journal_mode=WAL is stored in the file (set by Migrator); these are per connection.
            $this->pdo->exec('PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON; PRAGMA synchronous=NORMAL;'
                . ' PRAGMA temp_store=MEMORY; PRAGMA cache_size=-4000; PRAGMA trusted_schema=OFF;');
        }
        return $this->pdo;
    }

    /** Run any statement; returns the number of affected rows. */
    public function run(string $sql, array $params = []): int
    {
        return $this->exec($sql, $params)->rowCount();
    }

    /** @return list<array<string,mixed>> */
    public function all(string $sql, array $params = []): array
    {
        return $this->exec($sql, $params)->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function one(string $sql, array $params = []): ?array
    {
        $st = $this->exec($sql, $params);
        $row = $st->fetch();
        $st->closeCursor();
        return $row === false ? null : $row;
    }

    /** First column of the first row, or null. */
    public function val(string $sql, array $params = []): mixed
    {
        $st = $this->exec($sql, $params);
        $v = $st->fetchColumn();
        $st->closeCursor();
        return $v === false ? null : $v;
    }

    /** First column of every row. */
    public function col(string $sql, array $params = []): array
    {
        return $this->exec($sql, $params)->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Two columns as key => value. */
    public function map(string $sql, array $params = []): array
    {
        return $this->exec($sql, $params)->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /** Insert one row; returns the new id. */
    public function insert(string $table, array $row, string $or = ''): int
    {
        $cols = array_map(self::ident(...), array_keys($row));
        $or = in_array($or, ['IGNORE', 'REPLACE'], true) ? " OR $or" : '';
        $this->exec("INSERT$or INTO " . self::ident($table) . ' (' . implode(',', $cols) . ') VALUES ('
            . implode(',', array_fill(0, count($row), '?')) . ')', array_values($row));
        return (int)$this->pdo()->lastInsertId();
    }

    /** Update rows matching every column in $where. */
    public function update(string $table, array $set, array $where): int
    {
        if ($where === []) {
            throw new \LogicException('update() needs a where');
        }
        $f = static fn(string $c): string => self::ident($c) . '=?';
        return $this->run('UPDATE ' . self::ident($table) . ' SET ' . implode(',', array_map($f, array_keys($set)))
            . ' WHERE ' . implode(' AND ', array_map($f, array_keys($where))), [...array_values($set), ...array_values($where)]);
    }

    /** "?,?,?" for an IN () list. */
    public static function marks(array $values): string
    {
        return $values === [] ? 'NULL' : implode(',', array_fill(0, count($values), '?'));
    }

    /**
     * Run $fn in one write transaction. BEGIN IMMEDIATE takes the write lock at the start, so busy_timeout works
     * (a read transaction that upgrades later fails at once instead of waiting). Never call an external API inside.
     */
    public function tx(callable $fn): mixed
    {
        if ($this->depth > 0) {
            return $fn($this);
        }
        $this->pdo()->exec('BEGIN IMMEDIATE');
        $this->depth++;
        try {
            $out = $fn($this);
            $this->pdo()->exec('COMMIT');
            return $out;
        } catch (\Throwable $e) {
            $this->pdo()->exec('ROLLBACK');
            throw $e;
        } finally {
            $this->depth--;
        }
    }

    private function exec(string $sql, array $params): \PDOStatement
    {
        $t = hrtime(true);
        $st = $this->stmts[$sql] ??= $this->pdo()->prepare($sql);
        $i = 0;
        foreach ($params as $k => $v) {
            $type = match (true) {
                is_int($v), is_bool($v) => PDO::PARAM_INT,
                $v === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            };
            $st->bindValue(is_int($k) ? ++$i : $k, is_bool($v) ? (int)$v : $v, $type);
        }
        $st->execute();
        $ms = (hrtime(true) - $t) / 1e6;
        $this->queries++;
        $this->ms += $ms;
        if ($this->debug) {
            $this->log[] = [$sql, $ms];
        }
        return $st;
    }

    private static function ident(string $name): string
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/i', $name)) {
            throw new \LogicException('Bad identifier');
        }
        return '"' . $name . '"';
    }
}
