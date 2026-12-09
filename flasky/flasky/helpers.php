<?php
// flasky.helpers: request(), session(), jsonify, redirect, abort, send_file, templates and escaping.

/** The request being answered. */
function request(): Request
{
    return Request::$active ?? (Request::$active = Request::current());
}

/** session().get("user"), session().set("user", 7): kept between requests (PHP's session, in a cookie). */
class Session
{
    private static function start(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
            session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);
        }
    }

    public function get(string $key, $default = null)
    {
        self::start();
        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, $value): void
    {
        self::start();
        $_SESSION[$key] = flasky_plain($value);
    }

    public function has(string $key): bool
    {
        self::start();
        return array_key_exists($key, $_SESSION);
    }

    public function pop(string $key, $default = null)
    {
        self::start();
        $value = $_SESSION[$key] ?? $default;
        unset($_SESSION[$key]);
        return $value;
    }

    public function clear(): void
    {
        self::start();
        $_SESSION = [];
    }

    /** A new session id: call it after a login. */
    public function regenerate(): void
    {
        self::start();
        session_regenerate_id(true);
    }
}

function session(): Session
{
    static $session = null;
    return $session ?? ($session = new Session());
}

/** jsonify({"ok": True}): a JSON answer. */
function jsonify($data, int $status = 200): Response
{
    $json = json_encode(flasky_plain($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    return new Response((string) $json, $status, ['Content-Type' => 'application/json']);
}

function make_response($body = '', int $status = 200, $headers = []): Response
{
    $response = Response::of($body);
    $response->status = $status;
    $response->headers->merge($headers);
    return $response;
}

function redirect(string $location, int $status = 302): Response
{
    return new Response('', $status, ['Location' => $location]);
}

function abort(int $status, string $message = ''): void
{
    throw new HttpError($status, $message);
}

/** send_file("files/report.pdf", as_attachment=True) */
function send_file(string $path, ?string $mimetype = null, bool $as_attachment = false, ?string $download_name = null): Response
{
    if (!is_file($path)) {
        abort(404);
    }
    $type = $mimetype ?? (function_exists('mime_content_type') ? (mime_content_type($path) ?: 'application/octet-stream') : 'application/octet-stream');
    $name = str_replace('"', '', $download_name ?? basename($path));
    $response = new Response((string) file_get_contents($path), 200, ['Content-Type' => $type]);
    $response->headers['Content-Disposition'] = ($as_attachment ? 'attachment' : 'inline') . '; filename="' . $name . '"';
    return $response;
}

/** render_template_string("<h1>{{ user.name }}</h1>", {"user": user}): values escaped; "{{ html|safe }}" as it is */
function render_template_string(string $source, $context = []): string
{
    $context = flasky_plain($context);
    return (string) preg_replace_callback('/\{\{\s*([\w.]+)\s*(\|\s*safe\s*)?\}\}/', function (array $m) use ($context) {
        $value = $context;
        foreach (explode('.', $m[1]) as $key) {
            $value = is_array($value) ? ($value[$key] ?? '') : (is_object($value) ? ($value->$key ?? '') : '');
        }
        $text = is_array($value) ? (string) json_encode($value) : (string) $value;
        return ($m[2] ?? '') !== '' ? $text : escape($text);
    }, $source);
}

/** Text with <, >, & and quotes made safe for HTML. */
function escape($text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

/** phpyon's lists and dicts (PyList, PyDict) as plain PHP arrays. */
function flasky_plain($value)
{
    if ($value instanceof PyList || $value instanceof PyDict) {
        $value = $value->items;
    }
    return is_array($value) ? array_map('flasky_plain', $value) : $value;
}
