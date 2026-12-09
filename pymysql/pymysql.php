<?php
// pymysql: Python's PyMySQL (DB-API) for phpyon, over PHP's PDO: MySQL and MariaDB.
// The connection and cursor come from phpyon-dbapi (a dependency).

namespace pymysql;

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

/** Rows as dicts: pymysql.connect(..., cursorclass=pymysql.DictCursor) */
class DictCursor
{
}

function connect($host = 'localhost', $user = null, $password = '', $database = null, int $port = 3306, string $charset = 'utf8mb4', $cursorclass = null, $db = null, $passwd = null, $unix_socket = null): Connection
{
    $dsn = $unix_socket ? "mysql:unix_socket={$unix_socket}" : "mysql:host={$host};port={$port}";
    $name = $database ?? $db;
    $dsn .= ($name ? ";dbname={$name}" : '') . ";charset={$charset}";
    return new Connection(\dbapi\dbapi_open($dsn, $user, $passwd ?? $password, __NAMESPACE__), $cursorclass, true, __NAMESPACE__, DictCursor::class);
}
