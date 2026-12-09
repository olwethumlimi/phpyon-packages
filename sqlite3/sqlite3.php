<?php
// sqlite3: Python's sqlite3 (DB-API) for phpyon, over PHP's PDO.
// The connection and cursor come from phpyon-dbapi (a dependency).

namespace sqlite3;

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

/** Rows as dicts: conn.row_factory = sqlite3.Row */
class Row
{
}

function connect(string $database, $timeout = 5.0, $row_factory = null): Connection
{
    $pdo = \dbapi\dbapi_open('sqlite:' . $database, null, null, __NAMESPACE__);
    $pdo->setAttribute(\PDO::ATTR_TIMEOUT, (int) $timeout);
    return new Connection($pdo, $row_factory, false, __NAMESPACE__, Row::class);
}
