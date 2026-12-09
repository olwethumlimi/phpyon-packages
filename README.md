# phpyon-packages

Packages for [phpyon](https://www.npmjs.com/package/phpyon), one folder each.
Each folder is published to npm on its own as `phpyon-<name>`.

| Folder | npm | What it is |
|---|---|---|
| [flasky](flasky/) | `phpyon-flasky` | Flask with CORS, sessions, blueprints, uploads |
| [requests](requests/) | `phpyon-requests` | Python's requests: HTTP calls to other APIs |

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
