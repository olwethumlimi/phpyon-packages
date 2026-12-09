<?php
// psycopg: Python's psycopg (DB-API) for phpyon, over PHP's PDO: PostgreSQL.
// The connection and cursor come from phpyon-dbapi (a dependency).

namespace psycopg;

require_once __DIR__ . '/dbapi.php';

class Error extends \Exception
{
}

class DatabaseError extends Error
{
}

class IntegrityError extends DatabaseError
{
}

class OperationalError extends DatabaseError
{
}

class ProgrammingError extends DatabaseError
{
}

class Connection extends \dbapi\Connection
{
}

/** Rows as dicts: psycopg.connect(..., row_factory=psycopg.dict_row) */
class dict_row
{
}

function connect(string $conninfo = '', $host = null, $dbname = null, $user = null, $password = null, $port = null, $row_factory = null): Connection
{
    $parts = [];
    foreach (preg_split('/\s+/', trim($conninfo), -1, PREG_SPLIT_NO_EMPTY) as $pair) {
        [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
        $parts[$key] = $value;
    }
    $host = $host ?? $parts['host'] ?? 'localhost';
    $port = $port ?? $parts['port'] ?? 5432;
    $dbname = $dbname ?? $parts['dbname'] ?? null;
    $dsn = "pgsql:host={$host};port={$port}" . ($dbname ? ";dbname={$dbname}" : '');
    return new Connection(\dbapi\dbapi_open($dsn, $user ?? $parts['user'] ?? null, $password ?? $parts['password'] ?? null, __NAMESPACE__), $row_factory, true, __NAMESPACE__, dict_row::class);
}
