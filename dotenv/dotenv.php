<?php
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
