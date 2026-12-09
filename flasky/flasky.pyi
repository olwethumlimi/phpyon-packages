"""flasky: Flask for phpyon, written in PHP, with CORS, sessions, cookies, blueprints and uploads. This file is for your editor."""
from typing import Any, Callable


class UploadedFile:
    """An upload: request().file("photo")."""
    filename: str
    content_type: str
    size: int

    def extension(self) -> str:
        """"photo.JPG" => "jpg" """
    def save(self, path: str) -> bool:
        """Moves the upload to path."""


class Request:
    """What was asked."""
    method: str
    path: str
    args: dict[str, str]
    form: dict[str, str]
    headers: dict[str, str]
    cookies: dict[str, str]
    body: str
    remote_addr: str

    def __init__(self, method: str = "GET", path: str = "/", args: dict = {}, form: dict = {}, headers: dict = {}, body: str = "", cookies: dict = {}, files: dict = {}, remote_addr: str = "") -> None: ...
    def arg(self, name: str, default: Any = None) -> Any:
        """A query value: /search?q=hat => request().arg("q")"""
    def field(self, name: str, default: Any = None) -> Any:
        """A form value."""
    def header(self, name: str, default: Any = None) -> Any: ...
    def cookie(self, name: str, default: Any = None) -> Any: ...
    def file(self, name: str) -> UploadedFile | None:
        """An upload, or None when none was sent."""
    def json(self) -> Any:
        """The JSON body, or None."""
    def is_json(self) -> bool: ...


class Response:
    body: str
    status: int
    headers: dict[str, str]

    def __init__(self, body: str = "", status: int = 200, headers: dict = {}) -> None: ...
    def set_cookie(self, key: str, value: str = "", max_age: int | None = None, path: str = "/", domain: str = "", secure: bool = False, httponly: bool = True, samesite: str = "Lax") -> "Response": ...
    def delete_cookie(self, key: str, path: str = "/") -> "Response": ...


class HttpError(Exception):
    status: int


class Session:
    """Kept between requests: session().set("user", 7)"""
    def get(self, key: str, default: Any = None) -> Any: ...
    def set(self, key: str, value: Any) -> None: ...
    def has(self, key: str) -> bool: ...
    def pop(self, key: str, default: Any = None) -> Any: ...
    def clear(self) -> None: ...
    def regenerate(self) -> None:
        """A new session id: call it after a login."""


class Flasky:
    name: str

    def __init__(self, name: str = "app") -> None: ...
    def route(self, path: str, methods: list[str] = ["GET"]) -> Callable[[Callable], Callable]:
        """@app.route("/users/<int:id>", methods=["GET", "POST"])"""
    def get(self, path: str) -> Callable[[Callable], Callable]: ...
    def post(self, path: str) -> Callable[[Callable], Callable]: ...
    def put(self, path: str) -> Callable[[Callable], Callable]: ...
    def patch(self, path: str) -> Callable[[Callable], Callable]: ...
    def delete(self, path: str) -> Callable[[Callable], Callable]: ...
    def errorhandler(self, code: int) -> Callable[[Callable], Callable]:
        """@app.errorhandler(404); errorhandler(500) also catches crashes"""
    def before_request(self, handler: Callable) -> Callable:
        """Runs before every route; returning something answers instead."""
    def after_request(self, handler: Callable) -> Callable:
        """Gets the response and returns it (changed or new)."""
    def register_blueprint(self, blueprint: "Flasky", url_prefix: str | None = None) -> None: ...
    def handle(self, request: Request) -> Response:
        """The answer to a request, without sending it (for tests)."""
    def run(self) -> None:
        """Answers the current request."""


class Blueprint(Flasky):
    """A group of routes: api = Blueprint("api", "/api"); app.register_blueprint(api)"""
    url_prefix: str

    def __init__(self, name: str, url_prefix: str = "") -> None: ...


def CORS(app: Flasky, origins: str | list[str] = "*", methods: list[str] = ["GET", "HEAD", "POST", "PUT", "PATCH", "DELETE", "OPTIONS"], allow_headers: list[str] | None = None, supports_credentials: bool = False, max_age: int = 600, expose_headers: list[str] = []) -> Flasky:
    """Lets other sites call the app from a browser: CORS(app, origins=["https://site.com"])"""
def request() -> Request:
    """The request being answered."""
def session() -> Session:
    """The session: kept between requests in a cookie."""
def jsonify(data: Any, status: int = 200) -> Response: ...
def make_response(body: Any = "", status: int = 200, headers: dict = {}) -> Response: ...
def redirect(location: str, status: int = 302) -> Response: ...
def abort(status: int, message: str = "") -> None:
    """Stops the route and answers with that status (404, 403...)."""
def send_file(path: str, mimetype: str | None = None, as_attachment: bool = False, download_name: str | None = None) -> Response: ...
def render_template_string(source: str, context: dict = {}) -> str:
    """"<h1>{{ user.name }}</h1>": values escaped; "{{ html|safe }}" as it is"""
def escape(text: Any) -> str:
    """Text made safe for HTML."""
