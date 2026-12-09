"""Writes the sqlite3, pymysql and psycopg packages from dbapi.php.tpl: python tools/make_drivers.py"""
import json, os

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
ERRORS = '''class Error extends \\Exception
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

class Connection extends \\dbapi\\Connection
{
}
'''

DRIVERS = {
    'sqlite3': {
        'row': 'Row', 'rowname': 'conn.row_factory = sqlite3.Row', 'format': 'false',
        'about': "Python's sqlite3 (DB-API) for phpyon, over PHP's PDO",
        'connect': """function connect(string $database, $timeout = 5.0, $row_factory = null): Connection
{
    $pdo = \\dbapi\\dbapi_open('sqlite:' . $database, null, null, __NAMESPACE__);
    $pdo->setAttribute(\\PDO::ATTR_TIMEOUT, (int) $timeout);
    return new Connection($pdo, $row_factory, false, __NAMESPACE__, Row::class);
}""",
        'pyconnect': 'def connect(database: str, timeout: float = 5.0, row_factory: Any = None) -> Connection: ...',
        'example': 'conn = sqlite3.connect("app.db")\nconn.row_factory = sqlite3.Row',
    },
    'pymysql': {
        'row': 'DictCursor', 'rowname': 'pymysql.connect(..., cursorclass=pymysql.DictCursor)', 'format': 'true',
        'about': "Python's PyMySQL (DB-API) for phpyon, over PHP's PDO: MySQL and MariaDB",
        'connect': """function connect($host = 'localhost', $user = null, $password = '', $database = null, int $port = 3306, string $charset = 'utf8mb4', $cursorclass = null, $db = null, $passwd = null, $unix_socket = null): Connection
{
    $dsn = $unix_socket ? "mysql:unix_socket={$unix_socket}" : "mysql:host={$host};port={$port}";
    $name = $database ?? $db;
    $dsn .= ($name ? ";dbname={$name}" : '') . ";charset={$charset}";
    return new Connection(\\dbapi\\dbapi_open($dsn, $user, $passwd ?? $password, __NAMESPACE__), $cursorclass, true, __NAMESPACE__, DictCursor::class);
}""",
        'pyconnect': 'def connect(host: str = "localhost", user: str | None = None, password: str = "", database: str | None = None, port: int = 3306, charset: str = "utf8mb4", cursorclass: Any = None, db: str | None = None, passwd: str | None = None, unix_socket: str | None = None) -> Connection: ...',
        'example': 'conn = pymysql.connect(host="localhost", user="app", password="...", database="shop",\n                       cursorclass=pymysql.DictCursor)',
    },
    'psycopg': {
        'row': 'dict_row', 'rowname': 'psycopg.connect(..., row_factory=psycopg.dict_row)', 'format': 'true',
        'about': "Python's psycopg (DB-API) for phpyon, over PHP's PDO: PostgreSQL",
        'connect': """function connect(string $conninfo = '', $host = null, $dbname = null, $user = null, $password = null, $port = null, $row_factory = null): Connection
{
    $parts = [];
    foreach (preg_split('/\\s+/', trim($conninfo), -1, PREG_SPLIT_NO_EMPTY) as $pair) {
        [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
        $parts[$key] = $value;
    }
    $host = $host ?? $parts['host'] ?? 'localhost';
    $port = $port ?? $parts['port'] ?? 5432;
    $dbname = $dbname ?? $parts['dbname'] ?? null;
    $dsn = "pgsql:host={$host};port={$port}" . ($dbname ? ";dbname={$dbname}" : '');
    return new Connection(\\dbapi\\dbapi_open($dsn, $user ?? $parts['user'] ?? null, $password ?? $parts['password'] ?? null, __NAMESPACE__), $row_factory, true, __NAMESPACE__, dict_row::class);
}""",
        'pyconnect': 'def connect(conninfo: str = "", host: str | None = None, dbname: str | None = None, user: str | None = None, password: str | None = None, port: int | None = None, row_factory: Any = None) -> Connection: ...',
        'example': 'conn = psycopg.connect("host=localhost dbname=shop user=app password=...",\n                       row_factory=psycopg.dict_row)',
    },
}

STUB = '''"""{name} for phpyon: {about}. This file is for your editor."""
from typing import Any, Iterator
import dbapi


class Error(Exception): ...
class DatabaseError(Error): ...
class IntegrityError(DatabaseError): ...
class OperationalError(DatabaseError): ...
class ProgrammingError(DatabaseError): ...
class {row}:
    """Rows as dicts: {rowname}"""


class Cursor:
    rowcount: int
    lastrowid: Any
    description: list | None
    arraysize: int
    connection: "Connection"

    def execute(self, sql: str, params: Any = ()) -> "Cursor": ...
    def executemany(self, sql: str, rows: list) -> "Cursor": ...
    def fetchone(self) -> Any: ...
    def fetchmany(self, size: int | None = None) -> list: ...
    def fetchall(self) -> list: ...
    def close(self) -> None: ...
    def __iter__(self) -> Iterator[Any]: ...
    def __enter__(self) -> "Cursor": ...
    def __exit__(self, *args: Any) -> bool: ...


class Connection:
    row_factory: Any

    def cursor(self, cursorclass: Any = None) -> Cursor: ...
    def execute(self, sql: str, params: Any = ()) -> Cursor: ...
    def executemany(self, sql: str, rows: list) -> Cursor: ...
    def commit(self) -> None: ...
    def rollback(self) -> None: ...
    def close(self) -> None: ...
    def __enter__(self) -> "Connection": ...
    def __exit__(self, *args: Any) -> bool: ...


{pyconnect}
'''

README = '''# phpyon-{name}

{about}. Works on shared hosting: it uses PHP's PDO, which every host has.

```
phpyon add {name}
```

```python
import {name}

{example}
cur = conn.cursor()
cur.execute("SELECT id, name FROM users WHERE age > {ph}", (18,))
for row in cur.fetchall():
    print(row)

with conn:                                   # commits, or rolls back on an error
    conn.cursor().execute("INSERT INTO users (name) VALUES ({ph})", ("Ann",))
```

`cursor()`, `execute`, `executemany`, `fetchone`, `fetchmany`, `fetchall`, `rowcount`, `lastrowid`,
`description`, `commit`, `rollback`, `with conn:`, and the errors `IntegrityError`, `OperationalError`,
`ProgrammingError` (all `DatabaseError`). Placeholders: {placeholders}.

## Licence

MIT
'''

for name, d in DRIVERS.items():
    folder = os.path.join(ROOT, name)
    os.makedirs(folder, exist_ok=True)
    old = os.path.join(folder, name, 'dbapi.php')
    if os.path.exists(old):
        os.remove(old)
        os.rmdir(os.path.join(folder, name))
    main = (f"<?php\n// {name}: {d['about']}.\n// The connection and cursor come from phpyon-dbapi (a dependency).\n\nnamespace {name};\n\n"
            f"require_once __DIR__ . '/dbapi.php';\n\n{ERRORS}\n/** Rows as dicts: {d['rowname']} */\nclass {d['row']}\n{{\n}}\n\n{d['connect']}\n")
    open(os.path.join(folder, name + '.php'), 'w', encoding='utf-8', newline='\n').write(main)
    open(os.path.join(folder, name + '.pyi'), 'w', encoding='utf-8', newline='\n').write(STUB.format(name=name, **d))
    ph = '?' if name == 'sqlite3' else '%s'
    places = '`?` and `:name`' if name == 'sqlite3' else '`%s` and `%(name)s`'
    open(os.path.join(folder, 'README.md'), 'w', encoding='utf-8', newline='\n').write(README.format(name=name, ph=ph, placeholders=places, **d))
    pkg = {
        'name': 'phpyon-' + name, 'version': '0.1.0', 'description': d['about'],
        'keywords': ['phpyon', name, 'database', 'sql'], 'license': 'MIT',
        'files': ['**/*.py', '**/*.pyi', '**/*.php'],
        'homepage': 'https://github.com/olwethumlimi/phpyon-packages',
        'bugs': {'url': 'https://github.com/olwethumlimi/phpyon-packages/issues'},
        'repository': {'type': 'git', 'url': 'git+https://github.com/olwethumlimi/phpyon-packages.git', 'directory': name},
        'phpyon': {'module': name},
        'dependencies': {'phpyon-dbapi': '^0.1.0'},
    }
    open(os.path.join(folder, 'package.json'), 'w', encoding='utf-8', newline='\n').write(json.dumps(pkg, indent=2) + '\n')
    print('wrote', name)
