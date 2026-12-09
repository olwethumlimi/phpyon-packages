# pyphp-packages

Packages for [pyphp](https://www.npmjs.com/package/pyphp), one folder each.
Each folder is published to npm on its own as `pyphp-<name>`.

| Folder | npm | What it is |
|---|---|---|
| [flasky](flasky/) | `pyphp-flasky` | A small Flask, written in PHP |

## Use one

In a pyphp project:

```
pyphp add flasky
```

```python
from flasky import Flasky
```

## Add a package

```
pyphp new-package mylib
```

This makes `mylib/` with a `package.json`, `mylib.py` and a README. Write the
code in `mylib.py`, or in `mylib.php` with a `mylib.pyi` for the editor.

## Test one before publishing

```
cd mylib
npm pack
cd ../../my-app
pyphp add ../silanou-pyphp-packages/mylib/pyphp-mylib-0.1.0.tgz
```

## Publish one

```
cd mylib
npm publish
```

Change `"version"` in its `package.json` before each new publish.

## Report a problem

Found a bug in pyphp or one of these packages? [Open an issue](../../issues/new/choose):
the smallest code that shows it, what happened, and your pyphp and PHP versions.
