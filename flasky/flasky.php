<?php
// flasky: Flask for phpyon, written in PHP, with CORS, sessions, cookies, blueprints and uploads built in.
//
//   from flasky import Flasky, CORS, request, jsonify
//   app = Flasky(__name__)
//   CORS(app, origins=["https://site.com"])
//
//   @app.route("/users/<int:id>")
//   def user(id):
//       return jsonify({"id": id, "q": request().arg("q")})
//
//   app.run()

require_once __DIR__ . '/flasky/http.php';
require_once __DIR__ . '/flasky/helpers.php';

/** The app: routes by path and method, hooks, error pages, CORS and the request/response cycle. */
class Flasky
{
    /** @var string */
    public $name;
    /** @var Cors|null set by CORS(app) */
    public $cors;
    /** @var array<int, array{string, string[], callable}> path, methods, handler: as written, for blueprints */
    protected $defined = [];
    /** @var array<int, array{string, string[], callable, string[]}> regex, methods, handler, parameter types */
    protected $routes = [];
    /** @var array<int, callable> status code => handler */
    protected $errors = [];
    /** @var callable[] run before every request */
    protected $before = [];
    /** @var callable[] run after every request, with the response */
    protected $after = [];
    /** @var Closure "@app.before_request" (no brackets) reads this property; PHP keeps it apart from the method */
    public $before_request;
    /** @var Closure the same for "@app.after_request" */
    public $after_request;

    public function __construct(string $name = 'app')
    {
        $this->name = $name;
        $this->before_request = Closure::fromCallable([$this, 'before_request']);
        $this->after_request = Closure::fromCallable([$this, 'after_request']);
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

    public function patch(string $path): Closure
    {
        return $this->route($path, ['PATCH']);
    }

    public function delete(string $path): Closure
    {
        return $this->route($path, ['DELETE']);
    }

    /** @app.errorhandler(404); errorhandler(500) also catches crashes */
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

    /** @app.after_request: gets the response, returns it (changed or new) */
    public function after_request(callable $handler): callable
    {
        $this->after[] = $handler;
        return $handler;
    }

    /** app.register_blueprint(api): its routes under its prefix; its hooks only for its paths */
    public function register_blueprint(Flasky $blueprint, ?string $url_prefix = null): void
    {
        $prefix = rtrim($url_prefix ?? ($blueprint instanceof Blueprint ? $blueprint->url_prefix : ''), '/');
        foreach ($blueprint->defined as [$path, $methods, $handler]) {
            $this->add($prefix . $path, $methods, $handler);
        }
        $inside = function () use ($prefix): bool {
            $path = request()->path;
            return $prefix === '' || $path === $prefix || str_starts_with($path, $prefix . '/');
        };
        foreach ($blueprint->before as $hook) {
            $this->before[] = function () use ($hook, $inside) {
                return $inside() ? $hook() : null;
            };
        }
        foreach ($blueprint->after as $hook) {
            $this->after[] = function ($response) use ($hook, $inside) {
                return $inside() ? $hook($response) : $response;
            };
        }
        $this->errors += $blueprint->errors;
    }

    /** "/users/<int:id>/<name>" => a regular expression and the types of its parts */
    protected function add(string $path, array $methods, callable $handler): void
    {
        $this->defined[] = [$path, $methods, $handler];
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
        $response = $this->dispatch($request);
        foreach ($this->after as $hook) {
            $changed = $hook($response);
            $response = $changed instanceof Response ? $changed : $response;
        }
        if ($this->cors !== null) {
            $this->cors->apply($request, $response);
        }
        return $response;
    }

    private function dispatch(Request $request): Response
    {
        if ($this->cors !== null && $request->method === 'OPTIONS') {
            return new Response('', 204); // a CORS preflight: answered before any hook
        }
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
            return $this->error($e, $request);
        } catch (Throwable $e) {
            if (!isset($this->errors[500])) {
                throw $e; // phpyon shows the traceback
            }
            return $this->error(new HttpError(500, $e->getMessage()), $request);
        }
    }

    /** abort(404, "..."): the error handler's answer, else JSON {"error": ...} for API clients, else text for browsers. */
    private function error(HttpError $e, Request $request): Response
    {
        $handler = $this->errors[$e->status] ?? null;
        $browser = strpos((string) $request->header('Accept', ''), 'text/html') !== false;
        $plain = $browser ? new Response(escape($e->getMessage()), $e->status) : jsonify(['error' => $e->getMessage(), 'status' => $e->status], $e->status);
        $response = $handler !== null ? Response::of($handler($e)) : $plain;
        $response->status = $handler !== null && $response->status === 200 ? $e->status : $response->status;
        return $response;
    }
}

/** A group of routes with a prefix: api = Blueprint("api", "/api"); app.register_blueprint(api) */
class Blueprint extends Flasky
{
    /** @var string */
    public $url_prefix;

    public function __construct(string $name, string $url_prefix = '')
    {
        parent::__construct($name);
        $this->url_prefix = $url_prefix;
    }
}

/** CORS(app, ...): which other sites may call the app from a browser (like Flask-CORS). */
class Cors
{
    /** @var string[] */
    public $origins;
    /** @var string[] */
    public $methods;
    /** @var string[]|null null: whatever the browser asks for */
    public $headers;
    /** @var bool */
    public $credentials;
    /** @var int */
    public $maxAge;
    /** @var string[] */
    public $expose;

    public function apply(Request $request, Response $response): void
    {
        $origin = $request->header('origin');
        if ($origin === null) {
            return;
        }
        if (in_array('*', $this->origins, true) && !$this->credentials) {
            $allow = '*';
        } elseif (in_array('*', $this->origins, true) || in_array($origin, $this->origins, true)) {
            $allow = $origin;
        } else {
            return; // not allowed: the browser blocks it
        }
        $response->headers['Access-Control-Allow-Origin'] = $allow;
        if ($allow !== '*') {
            $response->headers['Vary'] = 'Origin';
        }
        if ($this->credentials) {
            $response->headers['Access-Control-Allow-Credentials'] = 'true';
        }
        if ($this->expose) {
            $response->headers['Access-Control-Expose-Headers'] = implode(', ', $this->expose);
        }
        if ($request->method === 'OPTIONS') {
            $response->headers['Access-Control-Allow-Methods'] = implode(', ', $this->methods);
            $asked = $request->header('access-control-request-headers');
            $headers = $this->headers !== null ? implode(', ', $this->headers) : $asked;
            if ($headers !== null && $headers !== '') {
                $response->headers['Access-Control-Allow-Headers'] = $headers;
            }
            $response->headers['Access-Control-Max-Age'] = (string) $this->maxAge;
        }
    }
}

/** CORS(app), or CORS(app, origins=["https://site.com"], supports_credentials=True) */
function CORS(Flasky $app, $origins = '*', $methods = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], $allow_headers = null, bool $supports_credentials = false, int $max_age = 600, $expose_headers = []): Flasky
{
    $list = function ($value): array {
        $value = flasky_plain($value);
        return is_array($value) ? array_values($value) : [$value];
    };
    $cors = new Cors();
    $cors->origins = $list($origins);
    $cors->methods = array_map('strtoupper', $list($methods));
    $cors->headers = $allow_headers === null ? null : $list($allow_headers);
    $cors->credentials = $supports_credentials;
    $cors->maxAge = $max_age;
    $cors->expose = $list($expose_headers);
    $app->cors = $cors;
    return $app;
}
