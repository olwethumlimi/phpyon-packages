<?php
// flasky.http: the request, the response, uploads and errors.

/** What was asked: method, path, query (args), form fields, JSON body, headers, cookies and files. */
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
    /** @var array<string, string> */
    public $cookies;
    /** @var array<string, array> PHP's $_FILES entries */
    public $files;
    /** @var string */
    public $remote_addr;

    public function __construct(string $method = 'GET', string $path = '/', $args = [], $form = [], $headers = [], string $body = '', $cookies = [], $files = [], string $remote_addr = '')
    {
        $this->method = strtoupper($method);
        $this->path = $path;
        $this->args = flasky_plain($args);
        $this->form = flasky_plain($form);
        $this->headers = array_change_key_case(flasky_plain($headers), CASE_LOWER);
        $this->body = $body;
        $this->cookies = flasky_plain($cookies);
        $this->files = flasky_plain($files);
        $this->remote_addr = $remote_addr;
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
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = $_SERVER['CONTENT_TYPE'];
        }
        $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        return new Request($_SERVER['REQUEST_METHOD'] ?? 'GET', $path, $_GET, $_POST, $headers,
            (string) file_get_contents('php://input'), $_COOKIE, $_FILES, $_SERVER['REMOTE_ADDR'] ?? '');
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

    public function cookie(string $name, $default = null)
    {
        return $this->cookies[$name] ?? $default;
    }

    /** request().file("photo"): an upload, or None when none was sent */
    public function file(string $name): ?UploadedFile
    {
        $entry = $this->files[$name] ?? null;
        if (!is_array($entry) || ($entry['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return null;
        }
        return new UploadedFile($entry);
    }

    /** The JSON body as a dict, or None. */
    public function json()
    {
        if (trim($this->body) === '') {
            return null;
        }
        try {
            return \py_json_decode($this->body); // dicts and lists, as Python's json gives them
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function is_json(): bool
    {
        return str_contains((string) $this->header('content-type', ''), 'json');
    }
}

/** An upload: filename, content_type, size, save(path). */
class UploadedFile
{
    /** @var string the name on the sender's computer, without folders */
    public $filename;
    /** @var string */
    public $content_type;
    /** @var int */
    public $size;
    /** @var string */
    private $tmp;

    public function __construct(array $entry)
    {
        $this->filename = basename((string) $entry['name']);
        $this->content_type = (string) ($entry['type'] ?? '');
        $this->size = (int) ($entry['size'] ?? 0);
        $this->tmp = (string) $entry['tmp_name'];
    }

    /** "photo.JPG" => "jpg" */
    public function extension(): string
    {
        return strtolower(pathinfo($this->filename, PATHINFO_EXTENSION));
    }

    /** Moves the upload to path; True when it worked. */
    public function save(string $path): bool
    {
        return is_uploaded_file($this->tmp) ? move_uploaded_file($this->tmp, $path) : rename($this->tmp, $path);
    }
}

/** An answer: body, status, headers and cookies. */
class Response
{
    /** @var string */
    public $body;
    /** @var int */
    public $status;
    /** @var Headers response.headers["X-App"] = "shop" */
    public $headers;
    /** @var array<string, array{string, array}> name => value, options */
    public $cookies = [];

    public function __construct(string $body = '', int $status = 200, $headers = [])
    {
        $this->body = $body;
        $this->status = $status;
        $this->headers = new Headers(flasky_plain($headers) + ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /** What a route returned: a str, a dict or list (JSON), a Response, or a tuple (body, status[, headers]). */
    public static function of($value): Response
    {
        if ($value instanceof Response) {
            return $value;
        }
        if (is_array($value) && (array_keys($value) === [0, 1] || array_keys($value) === [0, 1, 2]) && is_int($value[1])) {
            $response = self::of($value[0]);
            $response->status = $value[1];
            $response->headers->merge($value[2] ?? []);
            return $response;
        }
        if (is_array($value) || is_object($value) && !method_exists($value, '__toString')) {
            return jsonify($value);
        }
        return new Response($value === null ? '' : (string) $value);
    }

    /** response.set_cookie("theme", "dark", max_age=3600) */
    public function set_cookie(string $key, string $value = '', ?int $max_age = null, string $path = '/', string $domain = '', bool $secure = false, bool $httponly = true, string $samesite = 'Lax'): Response
    {
        $options = ['path' => $path, 'domain' => $domain, 'secure' => $secure, 'httponly' => $httponly, 'samesite' => $samesite];
        if ($max_age !== null) {
            $options['expires'] = time() + $max_age;
        }
        $this->cookies[$key] = [$value, $options];
        return $this;
    }

    public function delete_cookie(string $key, string $path = '/'): Response
    {
        $this->cookies[$key] = ['', ['path' => $path, 'expires' => 1]];
        return $this;
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}");
        }
        foreach ($this->cookies as $name => [$value, $options]) {
            setcookie($name, $value, $options);
        }
        echo $this->body;
    }
}

/** The response's headers: headers["X-App"] = "shop", "X-App" in headers, del headers["X-App"]. */
class Headers implements ArrayAccess, IteratorAggregate, Countable
{
    /** @var array<string, string> */
    private $items;

    public function __construct(array $items = [])
    {
        $this->items = $items;
    }

    /** Adds or replaces headers. */
    public function merge($headers): void
    {
        $this->items = flasky_plain($headers) + $this->items;
    }

    public function get(string $name, $default = null)
    {
        return $this->items[$name] ?? $default;
    }

    public function offsetExists($name): bool
    {
        return isset($this->items[$name]);
    }

    #[\ReturnTypeWillChange]
    public function offsetGet($name)
    {
        return $this->items[$name] ?? null;
    }

    public function offsetSet($name, $value): void
    {
        $this->items[$name] = (string) $value;
    }

    public function offsetUnset($name): void
    {
        unset($this->items[$name]);
    }

    public function getIterator(): ArrayIterator
    {
        return new ArrayIterator($this->items);
    }

    public function count(): int
    {
        return count($this->items);
    }
}

/** abort(404): stops the route and answers with that status. */
class HttpError extends Exception
{
    const NAMES = [400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found',
        405 => 'Method Not Allowed', 409 => 'Conflict', 413 => 'Payload Too Large', 422 => 'Unprocessable Entity',
        429 => 'Too Many Requests', 500 => 'Internal Server Error'];
    /** @var int */
    public $status;

    public function __construct(int $status, string $message = '')
    {
        parent::__construct($message !== '' ? $message : (self::NAMES[$status] ?? 'Error'));
        $this->status = $status;
    }
}
