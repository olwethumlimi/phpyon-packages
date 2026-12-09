"""flasky: a small Flask, written in PHP (flasky.php). This file is for your editor."""
from typing import Any, Callable


class Request:
    """What was asked."""
    method: str
    path: str
    args: dict[str, str]
    form: dict[str, str]
    headers: dict[str, str]
    body: str

    def __init__(self, method: str = "GET", path: str = "/", args: dict = {}, form: dict = {}, headers: dict = {}, body: str = "") -> None: ...
    def arg(self, name: str, default: Any = None) -> Any:
        """A query value: /search?q=hat => request().arg("q")"""
    def field(self, name: str, default: Any = None) -> Any:
        """A form value."""
    def header(self, name: str, default: Any = None) -> Any: ...
    def json(self) -> Any:
        """The JSON body, or None."""


class Response:
    body: str
    status: int
    headers: dict[str, str]

    def __init__(self, body: str = "", status: int = 200, headers: dict = {}) -> None: ...


class HttpError(Exception):
    status: int


class Flasky:
    name: str

    def __init__(self, name: str = "app") -> None: ...
    def route(self, path: str, methods: list[str] = ["GET"]) -> Callable[[Callable], Callable]:
        """@app.route("/users/<int:id>", methods=["GET", "POST"])"""
    def get(self, path: str) -> Callable[[Callable], Callable]: ...
    def post(self, path: str) -> Callable[[Callable], Callable]: ...
    def put(self, path: str) -> Callable[[Callable], Callable]: ...
    def delete(self, path: str) -> Callable[[Callable], Callable]: ...
    def errorhandler(self, code: int) -> Callable[[Callable], Callable]:
        """@app.errorhandler(404)"""
    def before_request(self, handler: Callable) -> Callable:
        """Runs before every route; returning something answers instead."""
    def handle(self, request: Request) -> Response:
        """The answer to a request, without sending it (for tests)."""
    def run(self) -> None:
        """Answers the current request."""


def request() -> Request:
    """The request being answered."""
def jsonify(data: Any, status: int = 200) -> Response: ...
def redirect(location: str, status: int = 302) -> Response: ...
def abort(status: int, message: str = "") -> None:
    """Stops the route and answers with that status (404, 403...)."""
def escape(text: Any) -> str:
    """Text made safe for HTML."""
