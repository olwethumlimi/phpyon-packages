<?php
// dbapi: Python's DB-API (connection, cursor) over PHP's PDO, shared by phpyon-sqlite3, phpyon-pymysql and phpyon-psycopg.
// Each driver passes its namespace: its errors (sqlite3\IntegrityError, ...) and its dict-row class live there.

namespace dbapi;

class Connection
{
    /** @var mixed rows as tuples, or as dicts when it is the driver's row class */
    public $row_factory;
    /** @var string the driver's namespace: "sqlite3" */
    public $driver;
    /** @var \PDO */
    private $pdo;
    /** @var bool %s placeholders (pymysql, psycopg) instead of ? */
    private $format;
    /** @var string the driver's dict-row class: "sqlite3\Row" */
    private $rowClass;

    public function __construct(\PDO $pdo, $row_factory, bool $format, string $driver, string $rowClass)
    {
        $this->pdo = $pdo;
        $this->row_factory = $row_factory;
        $this->format = $format;
        $this->driver = $driver;
        $this->rowClass = $rowClass;
    }

    public function cursor($cursorclass = null): Cursor
    {
        return new Cursor($this, $this->pdo, $this->format, $this->isDict($cursorclass ?? $this->row_factory));
    }

    /** conn.execute(sql, params): a cursor that already ran it */
    public function execute(string $sql, $params = []): Cursor
    {
        $cursor = $this->cursor();
        $cursor->execute($sql, $params);
        return $cursor;
    }

    public function executemany(string $sql, $rows): Cursor
    {
        $cursor = $this->cursor();
        $cursor->executemany($sql, $rows);
        return $cursor;
    }

    public function commit(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->commit();
        }
    }

    public function rollback(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    public function close(): void
    {
        $this->rollback();
    }

    /** with conn: commits when the block ends, rolls back on an error */
    public function __enter__(): Connection
    {
        return $this;
    }

    public function __exit__($type = null, $value = null, $traceback = null): bool
    {
        $type === null ? $this->commit() : $this->rollback();
        return false;
    }

    /** @internal starts the transaction a change needs, as Python's drivers do */
    public function begin(): void
    {
        if (!$this->pdo->inTransaction()) {
            $this->pdo->beginTransaction();
        }
    }

    private function isDict($factory): bool
    {
        if ($factory === null) {
            return false;
        }
        return is_string($factory) ? ltrim($factory, '\\') === $this->rowClass || $factory === 'dict' : $factory instanceof $this->rowClass;
    }
}

class Cursor implements \IteratorAggregate
{
    /** @var int */
    public $rowcount = -1;
    /** @var mixed */
    public $lastrowid;
    /** @var array|null (name, None, None, None, None, None, None) per column */
    public $description;
    /** @var int */
    public $arraysize = 1;
    /** @var Connection */
    public $connection;
    /** @var \PDO */
    private $pdo;
    /** @var \PDOStatement|null */
    private $statement;
    /** @var bool */
    private $format;
    /** @var bool */
    private $dict;

    public function __construct(Connection $connection, \PDO $pdo, bool $format, bool $dict)
    {
        $this->connection = $connection;
        $this->pdo = $pdo;
        $this->format = $format;
        $this->dict = $dict;
    }

    public function execute(string $sql, $params = []): Cursor
    {
        $params = dbapi_plain($params) ?? [];
        if ($this->format) {
            $sql = preg_replace(['/%\((\w+)\)s/', '/(?<!%)%s/', '/%%/'], [':$1', '?', '%'], $sql);
        }
        if (!preg_match('/^\s*(SELECT|PRAGMA|SHOW|EXPLAIN|WITH|DESCRIBE)\b/i', $sql)) {
            $this->connection->begin();
        }
        try {
            $this->statement = $this->pdo->prepare($sql);
            $values = [];
            foreach ($params as $key => $value) {
                $values[is_int($key) ? $key + 1 : ':' . ltrim($key, ':')] = is_bool($value) ? (int) $value : $value;
            }
            foreach ($values as $key => $value) {
                $this->statement->bindValue($key, $value, is_int($value) ? \PDO::PARAM_INT : ($value === null ? \PDO::PARAM_NULL : \PDO::PARAM_STR));
            }
            $this->statement->execute();
        } catch (\PDOException $e) {
            throw dbapi_error($e, $this->connection->driver);
        }
        $this->rowcount = $this->statement->rowCount();
        $this->lastrowid = $this->pdo->lastInsertId() ?: null;
        $this->lastrowid = is_numeric($this->lastrowid) ? (int) $this->lastrowid : $this->lastrowid;
        $this->description = null;
        for ($i = 0; $i < $this->statement->columnCount(); $i++) {
            $meta = $this->statement->getColumnMeta($i);
            $this->description[] = [$meta['name'] ?? (string) $i, null, null, null, null, null, null];
        }
        return $this;
    }

    public function executemany(string $sql, $rows): Cursor
    {
        $total = 0;
        foreach (dbapi_plain($rows) as $row) {
            $this->execute($sql, $row);
            $total += max(0, $this->rowcount);
        }
        $this->rowcount = $total;
        return $this;
    }

    /** The next row, or None. */
    public function fetchone()
    {
        $row = $this->statement ? $this->statement->fetch(\PDO::FETCH_ASSOC) : false;
        return $row === false ? null : $this->row($row);
    }

    public function fetchmany($size = null): \PyList
    {
        $rows = [];
        for ($n = $size ?? $this->arraysize; $n > 0 && ($row = $this->fetchone()) !== null; $n--) {
            $rows[] = $row;
        }
        return new \PyList($rows);
    }

    public function fetchall(): \PyList
    {
        $rows = [];
        while (($row = $this->fetchone()) !== null) {
            $rows[] = $row;
        }
        return new \PyList($rows);
    }

    public function close(): void
    {
        $this->statement = null;
    }

    public function getIterator(): \Generator
    {
        while (($row = $this->fetchone()) !== null) {
            yield $row;
        }
    }

    public function __enter__(): Cursor
    {
        return $this;
    }

    public function __exit__($type = null, $value = null, $traceback = null): bool
    {
        $this->close();
        return false;
    }

    private function row(array $row)
    {
        return $this->dict ? \PyDict::fromStringKeyed($row) : array_values($row);
    }
}

/** A PDO error as the driver's own class: sqlite3\IntegrityError, pymysql\OperationalError, ... */
function dbapi_error(\PDOException $e, string $driver): \Exception
{
    $state = (string) $e->getCode();
    $name = strncmp($state, '23', 2) === 0 ? 'IntegrityError' : (strncmp($state, '42', 2) === 0 ? 'ProgrammingError' : 'OperationalError');
    $class = $driver . '\\' . $name;
    return new $class($e->errorInfo[2] ?? $e->getMessage());
}

/** A PDO connection; a connection error is the driver's OperationalError. */
function dbapi_open(string $dsn, ?string $user, ?string $password, string $driver): \PDO
{
    try {
        return new \PDO($dsn, $user, $password, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_STRINGIFY_FETCHES => false]);
    } catch (\PDOException $e) {
        $class = $driver . '\\OperationalError';
        throw new $class($e->getMessage());
    }
}

/** phpyon's lists and dicts as plain PHP arrays. */
function dbapi_plain($value)
{
    if ($value instanceof \PyList || $value instanceof \PyDict) {
        $value = $value->items;
    }
    return is_array($value) ? array_map(__NAMESPACE__ . '\dbapi_plain', $value) : $value;
}
