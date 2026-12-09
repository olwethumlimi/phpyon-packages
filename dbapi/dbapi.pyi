"""dbapi: the shared core of phpyon's database drivers. Use sqlite3, pymysql or psycopg instead."""
from typing import Any


class Cursor:
    rowcount: int
    lastrowid: Any


class Connection:
    row_factory: Any
