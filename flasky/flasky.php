<?php
// flasky: a small Flask, written in PHP. Used from Python as:
//
//   from flasky import Flasky, request, jsonify
//   app = Flasky(__name__)
//
//   @app.route("/users/<int:id>")
//   def user(id):
//       return jsonify({"id": id, "q": request().arg("q")})
//
//   app.run()

/** The app: routes by path and method, error pages, and the request/response cycle. */
class Flasky
{
    /** @var string */
    public $name;
    /** @var array<int, array{string, string[], callable, string[]}> regex, methods, handler, parameter types */
    private $routes = [];
    /** @var array<int, callable> status code => handler */
    private $errors = [];
    /** @var callable[] run before every request */
    private $before = [];

    public function __construct(string $name = 'app')
    {
        $this->name = $name;
    }

    /** @app.route("/users/<int:id>", methods=["GET", "POST"]) */
    public function route(string $path, $methods = ['GET']): Closure
    {
        $methods = array_map('strtoupper', flasky_plain($methods));
        return function (callable $handler) use ($path, $methods) {
            $this->add($path, $methods, $handler);
            return $handler;
        };
    }

    public function get(string $path): Closure
    {
        return $this->route($path, ['GET']);
    }

    public function post(string $path): Closure
    {
        return $this->route($path, ['POST']);
    }

    public function put(string $path): Closure
    {
        return $this->route($path, ['PUT']);
    }

    public function delete(string $path): Closure
    {
        return $this->route($path, ['DELETE']);
    }

    /** @app.errorhandler(404) */
    public function errorhandler(int $code): Closure
    {
        return function (callable $handler) use ($code) {
            $this->errors[$code] = $handler;
            return $handler;
        };
    }

    /** @app.before_request: runs before every route; returning something answers instead */
    public function before_request(callable $handler): callable
    {
        $this->before[] = $handler;
        return $handler;
    }

    /** "/users/<int:id>/<name>" => a regular expression and the types of its parts */
    private function add(string $path, array $methods, callable $handler): void
    {
        $types = [];
        $regex = '';
        foreach (preg_split('/(<(?:\w+:)?\w+>)/', $path, -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
            if (preg_match('/^<(?:(int|float|path|str):)?\w+>$/', $part, $m)) {
                $types[] = ($m[1] ?? '') ?: 'str';
                $regex .= ['int' => '(-?\d+)', 'float' => '(-?\d+(?:\.\d+)?)', 'path' => '(.+)'][$m[1] ?? ''] ?? '([^/]+)';
            } else {
                $regex .= preg_quote($part, '#');
            }
        }
        $this->routes[] = ['#^' . $regex . '$#', $methods, $handler, $types];
    }

    /** Answers the current request and sends the answer. */
    public function run(): void
    {
        $this->handle(Request::current())->send();
    }

    /** The answer to a request (also usable in tests: app.handle(Request("GET", "/"))). */
    public function handle(Request $request): Response
    {
        Request::$active = $request;
        try {
            foreach ($this->before as $hook) {
                $early = $hook();
                if ($early !== null) {
                    return Response::of($early);
                }
            }
            $allowed = false;
            foreach ($this->routes as [$regex, $methods, $handler, $types]) {
                if (!preg_match($regex, $request->path, $m)) {
                    continue;
                }
                if (!in_array($request->method, $methods, true) && !($request->method === 'HEAD' && in_array('GET', $methods, true))) {
                    $allowed = true;
                    continue;
                }
                $args = [];
                foreach (array_slice($m, 1) as $i => $value) {
                    $args[] = $types[$i] === 'int' ? (int) $value : ($types[$i] === 'float' ? (float) $value : urldecode($value));
                }
                return Response::of($handler(...$args));
            }
            throw new HttpError($allowed ? 405 : 404);
        } catch (HttpError $e) {
            $handler = $this->errors[$e->status] ?? null;
            $response = $handler !== null ? Response::of($handler($e)) : new Response($e->getMessage(), $e->status);
            $response->status = $handler !== null && $response->status === 200 ? $e->status : $response->status;
            return $response;
        }
    }
}

/** What was asked: method, path, query (args), form fields, JSON body and headers. */
class Request
{
    /** @var Request|null the request being answered */
    public static $active;
    /** @var string */
    public $method;
    /** @var string */
    public $path;
    /** @var array<string, string> */
    public $args;
    /** @var array<string, string> */
    public $form;
    /** @var array<string, string> lower-case names */
    public $headers;
    /** @var string */
    public $body;

    public function __construct(string $method = 'GET', string $path = '/', $args = [], $form = [], $headers = [], string $body = '')
    {
        $this->method = strtoupper($method);
        $this->path = $path;
        $this->args = flasky_plain($args);
        $this->form = flasky_plain($form);
        $this->headers = array_change_key_case(flasky_plain($headers), CASE_LOWER);
        $this->body = $body;
    }

    /** The request PHP received (after WEB_RULES rewrites). */
    public static function current(): Request
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (strncmp($key, 'HTTP_', 5) === 0) {
                $headers[str_replace('_', '-', strtolower(substr($key, 5)))] = $value;
            }
        }
        $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        return new Request($_SERVER['REQUEST_METHOD'] ?? 'GET', $path, $_GET, $_POST, $headers, (string) file_get_contents('php://input'));
    }

    /** request().arg("page", "1"): a query value */
    public function arg(string $name, $default = null)
    {
        return $this->args[$name] ?? $default;
    }

    /** request().field("email"): a form value */
    public function field(string $name, $default = null)
    {
        return $this->form[$name] ?? $default;
    }

    public function header(string $name, $default = null)
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    /** The JSON body as a dict, or None. */
    public function json()
    {
        return json_decode($this->body, true);
    }
}

/** An answer: body, status and headers. */
class Response
{
    /** @var string */
    public $body;
    /** @var int */
    public $status;
    /** @var array<string, string> */
    public $headers;

    public function __construct(string $body = '', int $status = 200, $headers = [])
    {
        $this->body = $body;
        $this->status = $status;
        $this->headers = flasky_plain($headers) + ['Content-Type' => 'text/html; charset=utf-8'];
    }

    /** What a route returned: a str, a dict or list (JSON), a Response, or a tuple (body, status[, headers]). */
    public static function of($value): Response
    {
        if ($value instanceof Response) {
            return $value;
        }
        if (is_array($value) && array_keys($value) === [0, 1] || is_array($value) && array_keys($value) === [0, 1, 2]) {
            $response = self::of($value[0]);
            $response->status = (int) $value[1];
            $response->headers = flasky_plain($value[2] ?? []) + $response->headers;
            return $response;
        }
        if (is_array($value) || is_object($value) && !method_exists($value, '__toString')) {
            return jsonify($value);
        }
        return new Response($value === null ? '' : (string) $value);
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}");
        }
        echo $this->body;
    }
}

/** abort(404): stops the route and answers with that status. */
class HttpError extends Exception
{
    const NAMES = [400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found',
        405 => 'Method Not Allowed', 409 => 'Conflict', 422 => 'Unprocessable Entity', 500 => 'Internal Server Error'];
    /** @var int */
    public $status;

    public function __construct(int $status, string $message = '')
    {
        parent::__construct($message !== '' ? $message : (self::NAMES[$status] ?? 'Error'));
        $this->status = $status;
    }
}

/** The request being answered. */
function request(): Request
{
    return Request::$active ?? (Request::$active = Request::current());
}

/** jsonify({"ok": True}): a JSON answer. */
function jsonify($data, int $status = 200): Response
{
    $json = json_encode(flasky_plain($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    return new Response((string) $json, $status, ['Content-Type' => 'application/json']);
}

function redirect(string $location, int $status = 302): Response
{
    return new Response('', $status, ['Location' => $location]);
}

function abort(int $status, string $message = ''): void
{
    throw new HttpError($status, $message);
}

/** Text with <, >, & and quotes made safe for HTML. */
function escape($text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

/** pyphp's lists and dicts (PyList, PyDict) as plain PHP arrays. */
function flasky_plain($value)
{
    if (is_object($value) && property_exists($value, 'items') && ($value instanceof PyList || $value instanceof PyDict)) {
        $value = $value->items;
    }
    return is_array($value) ? array_map('flasky_plain', $value) : $value;
}
