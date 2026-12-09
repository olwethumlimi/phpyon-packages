# phpyon-packages

Packages for [phpyon](https://www.npmjs.com/package/phpyon), one folder each.
Each folder is published to npm on its own as `phpyon-<name>`.

| Folder | npm | What it is |
|---|---|---|
| [flasky](flasky/) | `phpyon-flasky` | Flask with CORS, sessions, blueprints, uploads |
| [requests](requests/) | `phpyon-requests` | Python's requests: HTTP calls to other APIs |
| [sqlite3](sqlite3/) | `phpyon-sqlite3` | Python's sqlite3 |
| [pymysql](pymysql/) | `phpyon-pymysql` | MySQL and MariaDB (PyMySQL) |
| [psycopg](psycopg/) | `phpyon-psycopg` | PostgreSQL (psycopg) |
| [dbapi](dbapi/) | `phpyon-dbapi` | the shared core of the three database drivers |
| [bs4](bs4/) | `phpyon-bs4` | BeautifulSoup: parse HTML, CSS select |

## Use one

In a phpyon project:

```
phpyon add flasky
```

```python
from flasky import Flasky
```

## Add a package

```
phpyon new-package mylib
```

This makes `mylib/` with a `package.json`, `mylib.py` and a README. Write the
code in `mylib.py`, or in `mylib.php` with a `mylib.pyi` for the editor.

## Test one before publishing

```
cd mylib
npm pack
cd ../../my-app
phpyon add ../silanou-phpyon-packages/mylib/phpyon-mylib-0.1.0.tgz
```

## Publish one

```
cd mylib
npm publish
```

Change `"version"` in its `package.json` before each new publish.

## Report a problem

Found a bug in phpyon or one of these packages? [Open an issue](../../issues/new/choose):
the smallest code that shows it, what happened, and your phpyon and PHP versions.

## Packages that use other packages

List the package in `"dependencies"` in `package.json` and import it in the `.pyi`
(`import dbapi`); the PHP file loads it with `require_once __DIR__ . '/dbapi.php';`.
phpyon builds and copies it once, whoever uses it. See `sqlite3/`.

## Testing without npm

A local registry (Verdaccio) stands in for npm until the packages are published:
`npm publish --registry http://127.0.0.1:4873/` in a package folder, then in a project
`NPM_CONFIG_REGISTRY=http://127.0.0.1:4873/ phpyon add sqlite3`.
