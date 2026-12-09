# pyphp-flasky

A small Flask for [pyphp](https://www.npmjs.com/package/pyphp), written in PHP.

## Install

```
pyphp add flasky
```

## Use it

```python
# index.py
from flasky import Flasky, request, jsonify, redirect, abort, escape

app = Flasky(__name__)

@app.route("/")
def home():
    return "<h1>Hello</h1>"

@app.get("/users/<int:id>")
def user(id):
    return jsonify({"id": id, "q": request().arg("q")})

@app.post("/users")
def add_user():
    data = request().json()
    if not data:
        abort(400, "JSON body required")
    return jsonify(data, 201)

@app.errorhandler(404)
def not_found(error):
    return jsonify({"error": error.getMessage()}, 404)

app.run()
```

## What it has

| | |
|---|---|
| `@app.route(path, methods=[...])` | a route; also `@app.get`, `@app.post`, `@app.put`, `@app.delete` |
| `<name>`, `<int:id>` | parts of the path passed to the function |
| `request()` | `.method`, `.path`, `.arg(name)`, `.field(name)`, `.header(name)`, `.json()` |
| return values | a string, a `Response`, or `(body, status, headers)` |
| `jsonify(data, status)` | a JSON answer |
| `redirect(url, status)` | a redirect (302 by default) |
| `abort(status, message)` | stop and answer with that status |
| `@app.errorhandler(404)` | your own error pages |
| `@app.before_request` | runs before every route; returning something answers instead |
| `escape(text)` | text made safe for HTML |

Every request must reach `index.php`. pyphp's `.htaccess` and `nginx.conf`
already send them there.

## Licence

MIT
