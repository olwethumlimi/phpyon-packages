# phpyon-pymysql

Python's PyMySQL (DB-API) for phpyon, over PHP's PDO: MySQL and MariaDB. Works on shared hosting: it uses PHP's PDO, which every host has.

```
phpyon add pymysql
```

```python
import pymysql

conn = pymysql.connect(host="localhost", user="app", password="...", database="shop",
                       cursorclass=pymysql.DictCursor)
cur = conn.cursor()
cur.execute("SELECT id, name FROM users WHERE age > %s", (18,))
for row in cur.fetchall():
    print(row)

with conn:                                   # commits, or rolls back on an error
    conn.cursor().execute("INSERT INTO users (name) VALUES (%s)", ("Ann",))
```

`cursor()`, `execute`, `executemany`, `fetchone`, `fetchmany`, `fetchall`, `rowcount`, `lastrowid`,
`description`, `commit`, `rollback`, `with conn:`, and the errors `IntegrityError`, `OperationalError`,
`ProgrammingError` (all `DatabaseError`). Placeholders: `%s` and `%(name)s`.

## Licence

MIT
