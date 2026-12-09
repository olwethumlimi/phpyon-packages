<?php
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
