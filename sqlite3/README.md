# phpyon-sqlite3

Python's sqlite3 (DB-API) for phpyon, over PHP's PDO. Works on shared hosting: it uses PHP's PDO, which every host has.

```
phpyon add sqlite3
```

```python
import sqlite3

conn = sqlite3.connect("app.db")
conn.row_factory = sqlite3.Row
cur = conn.cursor()
cur.execute("SELECT id, name FROM users WHERE age > ?", (18,))
for row in cur.fetchall():
    print(row)

with conn:                                   # commits, or rolls back on an error
    conn.cursor().execute("INSERT INTO users (name) VALUES (?)", ("Ann",))
```

`cursor()`, `execute`, `executemany`, `fetchone`, `fetchmany`, `fetchall`, `rowcount`, `lastrowid`,
`description`, `commit`, `rollback`, `with conn:`, and the errors `IntegrityError`, `OperationalError`,
`ProgrammingError` (all `DatabaseError`). Placeholders: `?` and `:name`.

## Licence

MIT
