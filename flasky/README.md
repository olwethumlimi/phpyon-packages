# phpyon-flasky

Flask for [phpyon](https://www.npmjs.com/package/phpyon), written in PHP. CORS,
sessions, cookies, blueprints and uploads are built in: one package, nothing
else to install.

Needs phpyon 0.1.0-beta.3 or newer.

## Install

```
phpyon add flasky
```

## Use it

```python
# index.py
from flasky import Flasky, CORS, Blueprint, request, session, jsonify, abort

app = Flasky(__name__)
CORS(app, origins=["https://my-site.com"], supports_credentials=True)

api = Blueprint("api", "/api")


@api.before_request
def need_login():
    if request().path != "/api/login" and not session().has("user"):
        return jsonify({"error": "login first"}, 401)


@api.post("/login")
def login():
    body = request().json()
    session().set("user", body["name"])
    session().regenerate()
    return jsonify({"hello": body["name"]})


@api.get("/users/<int:id>")
def user(id):
    return jsonify({"id": id, "q": request().arg("q")})


app.register_blueprint(api)


@app.errorhandler(404)
def not_found(error):
    return jsonify({"error": error.getMessage()}, 404)


app.run()
```

## What it has

| Flask | flasky |
|---|---|
| routes | `@app.route(path, methods=[...])`, `@app.get`, `post`, `put`, `patch`, `delete` |
| path parts | `<name>`, `<int:id>`, `<float:x>`, `<path:rest>` |
| return values | a str, a dict or list (JSON), a `Response`, or `(body, status, headers)` |
| request | `request()`: `.method`, `.path`, `.arg()`, `.field()`, `.header()`, `.cookie()`, `.json()`, `.file()`, `.remote_addr` |
| responses | `jsonify(data, status)`, `make_response(body, status, headers)`, `redirect(url)`, `send_file(path, as_attachment=True)` |
| headers | `response.headers["X-App"] = "shop"` |
| cookies | `response.set_cookie("theme", "dark", max_age=3600)`, `response.delete_cookie("theme")` |
| sessions | `session().get/set/has/pop/clear()`, `session().regenerate()` after a login |
| errors | `abort(404, "message")`, `@app.errorhandler(404)`; `errorhandler(500)` also catches crashes |
| hooks | `@app.before_request` (return something to answer early), `@app.after_request` (gets the response) |
| Blueprints | `Blueprint("api", "/api")`, `app.register_blueprint(api)`; its hooks run only for its paths |
| Flask-CORS | `CORS(app, origins="*" or [...], supports_credentials=False, allow_headers=None, expose_headers=[], max_age=600)` |
| uploads | `f = request().file("photo")`: `f.filename`, `f.size`, `f.extension()`, `f.save(path)` |
| templates | `render_template_string("<h1>{{ user.name }}</h1>", {"user": u})`: escaped; `{{ html\|safe }}` as it is |
| tests | `app.handle(Request("GET", "/users/1"))` gives the response without a server |

Every request must reach `index.php`. phpyon's `.htaccess` and `nginx.conf`
already send them there.

## Files

- `flasky.php`: the app, routes, blueprints and CORS
- `flasky/http.php`: request, response, headers, uploads and errors
- `flasky/helpers.php`: `request()`, `session()`, `jsonify` and the other helpers
- `flasky.pyi`: what your editor sees

phpyon copies the two files in `flasky/` with `flasky.php`, because it loads
them with `require_once __DIR__ . '/...'`.

## Licence

MIT
