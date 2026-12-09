"""Writes the small web packages: jwt, bcrypt, dotenv (jinja2 has its own folder)."""
import json
import os

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))

PACKAGES = {
    "jwt": ("PyJWT for phpyon: HS256/HS384/HS512 JSON Web Tokens", r'''<?php
// jwt: PyJWT for phpyon (HMAC tokens).

namespace jwt;

class InvalidTokenError extends \Exception {}
class DecodeError extends InvalidTokenError {}
class InvalidSignatureError extends DecodeError {}
class ExpiredSignatureError extends InvalidTokenError {}

const ALGORITHMS = ['HS256' => 'sha256', 'HS384' => 'sha384', 'HS512' => 'sha512'];

function b64(string $raw): string { return rtrim(strtr(base64_encode($raw), '+/', '-_'), '='); }

function unb64(string $text): string
{
    $raw = base64_decode(strtr($text, '-_', '+/'), true);
    if ($raw === false) { throw new DecodeError('Invalid token encoding'); }
    return $raw;
}

function key($key): string { return $key instanceof \PyBytes ? $key->value : (string) $key; }

function sign(string $input, $key, string $algorithm): string
{
    if (!isset(ALGORITHMS[$algorithm])) { throw new InvalidTokenError("Algorithm not supported: {$algorithm}"); }
    return hash_hmac(ALGORITHMS[$algorithm], $input, key($key), true);
}

function encode($payload, $key, string $algorithm = 'HS256'): string
{
    $json = fn($v) => json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $input = b64($json(['alg' => $algorithm, 'typ' => 'JWT'])) . '.' . b64($json((object) \py_to_php($payload)));
    return $input . '.' . b64(sign($input, $key, $algorithm));
}

function decode(string $token, $key = '', $algorithms = null, $options = null)
{
    $parts = explode('.', $token);
    if (count($parts) !== 3) { throw new DecodeError('Not enough segments'); }
    $header = json_decode(unb64($parts[0]), true);
    $payload = json_decode(unb64($parts[1]), true);
    if (!is_array($header) || !is_array($payload)) { throw new DecodeError('Invalid token'); }
    $alg = (string) ($header['alg'] ?? '');
    $allowed = $algorithms === null ? ['HS256'] : \py_to_php($algorithms);
    if (!in_array($alg, $allowed, true)) { throw new InvalidTokenError('The specified alg value is not allowed'); }
    if (!hash_equals(sign($parts[0] . '.' . $parts[1], $key, $alg), unb64($parts[2]))) {
        throw new InvalidSignatureError('Signature verification failed');
    }
    if (isset($payload['exp']) && $payload['exp'] < time()) { throw new ExpiredSignatureError('Signature has expired'); }
    return \py_from_php($payload);
}
''', '''from typing import Any

class InvalidTokenError(Exception): ...
class DecodeError(InvalidTokenError): ...
class InvalidSignatureError(DecodeError): ...
class ExpiredSignatureError(InvalidTokenError): ...

def encode(payload: dict, key: str | bytes, algorithm: str = "HS256") -> str: ...
def decode(token: str, key: str | bytes = "", algorithms: list[str] | None = None, options: dict | None = None) -> dict: ...
'''),
    "bcrypt": ("bcrypt for phpyon: password hashing over PHP's password_hash", r'''<?php
// bcrypt: hashpw / checkpw / gensalt, over PHP's own bcrypt.

namespace bcrypt;

function raw($v): string { return $v instanceof \PyBytes ? $v->value : (string) $v; }

function gensalt(int $rounds = 12, $prefix = null): \PyBytes
{
    $chars = './ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
    $salt = '';
    for ($i = 0; $i < 22; $i++) { $salt .= $chars[random_int(0, 63)]; }
    return new \PyBytes(sprintf('$2b$%02d$', $rounds) . $salt);
}

function hashpw($password, $salt): \PyBytes
{
    $hash = crypt(raw($password), str_replace('$2b$', '$2y$', raw($salt)));
    if (strlen($hash) < 60) { throw new \ValueError('Invalid salt'); }
    return new \PyBytes(str_replace('$2y$', '$2b$', $hash));
}

function checkpw($password, $hashed): bool
{
    return password_verify(raw($password), str_replace('$2b$', '$2y$', raw($hashed)));
}
''', '''def gensalt(rounds: int = 12, prefix: bytes | None = None) -> bytes: ...
def hashpw(password: bytes, salt: bytes) -> bytes: ...
def checkpw(password: bytes, hashed_password: bytes) -> bool: ...
'''),
    "dotenv": ("python-dotenv for phpyon: settings from a .env file", r'''<?php
// dotenv: load_dotenv / dotenv_values. Values land in getenv() and $_ENV (os.environ, os.getenv).

namespace dotenv;

function values_of(string $path): array
{
    $out = [];
    if (!is_file($path)) { return $out; }
    foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') { continue; }
        if (strncmp($line, 'export ', 7) === 0) { $line = ltrim(substr($line, 7)); }
        $at = strpos($line, '=');
        if ($at === false) { continue; }
        $value = trim(substr($line, $at + 1));
        $quote = $value[0] ?? '';
        if (($quote === '"' || $quote === "'") && substr($value, -1) === $quote && strlen($value) > 1) {
            $value = substr($value, 1, -1);
            if ($quote === '"') { $value = stripcslashes($value); }
        } elseif (($hash = strpos($value, ' #')) !== false) {
            $value = rtrim(substr($value, 0, $hash));
        }
        $out[trim(substr($line, 0, $at))] = $value;
    }
    return $out;
}

function find(string $path): string
{
    if ($path !== '') { return $path; }
    $dir = getcwd();
    while (true) {
        if (is_file($dir . '/.env')) { return $dir . '/.env'; }
        $up = dirname($dir);
        if ($up === $dir) { return '.env'; }
        $dir = $up;
    }
}

function load_dotenv(string $dotenv_path = '', bool $override = false): bool
{
    $values = values_of(find($dotenv_path));
    foreach ($values as $key => $value) {
        if ($override || getenv($key) === false) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
        }
    }
    return $values !== [];
}

function dotenv_values(string $dotenv_path = ''): \PyDict
{
    return new \PyDict(values_of(find($dotenv_path)));
}
''', '''def load_dotenv(dotenv_path: str = "", override: bool = False) -> bool: ...
def dotenv_values(dotenv_path: str = "") -> dict[str, str]: ...
'''),
}


def manifest(name, description):
    return {
        "name": f"phpyon-{name}", "version": "0.1.0", "description": description,
        "keywords": ["phpyon", name], "license": "MIT",
        "files": ["**/*.py", "**/*.pyi", "**/*.php"],
        "homepage": "https://github.com/olwethumlimi/phpyon-packages",
        "bugs": {"url": "https://github.com/olwethumlimi/phpyon-packages/issues"},
        "repository": {"type": "git", "url": "git+https://github.com/olwethumlimi/phpyon-packages.git", "directory": name},
        "phpyon": {"module": name},
    }


def write(path, text):
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with open(path, "w", newline="\n") as f:
        f.write(text)


for name, (description, php, stub) in PACKAGES.items():
    write(f"{ROOT}/{name}/{name}.php", php)
    write(f"{ROOT}/{name}/{name}.pyi", stub)
    write(f"{ROOT}/{name}/package.json", json.dumps(manifest(name, description), indent=2) + "\n")
    write(f"{ROOT}/{name}/README.md", f"# phpyon-{name}\n\n{description}.\n\n```\nphpyon add {name}\n```\n")
print("ok")
