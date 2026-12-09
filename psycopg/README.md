# phpyon-psycopg

Python's psycopg (DB-API) for phpyon, over PHP's PDO: PostgreSQL. Works on shared hosting: it uses PHP's PDO, which every host has.

```
phpyon add psycopg
```

```python
import psycopg

conn = psycopg.connect("host=localhost dbname=shop user=app password=...",
                       row_factory=psycopg.dict_row)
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
