<?php
// requests: Python's requests for phpyon, in PHP (curl when it is there, PHP streams otherwise).
//
//   import requests
//   r = requests.get("https://api.github.com/users/octocat", timeout=5)
//   print(r.status_code, r.json()["name"])

require_once __DIR__ . '/requests/Response.php';

/** requests.request("GET", url, params=..., json=..., data=..., headers=..., timeout=...) */
function request(string $method, string $url, $params = null, $data = null, $json = null, $headers = null, $timeout = 30, $auth = null, bool $allow_redirects = true, bool $verify = true): Response
{
    $params = requests_plain($params);
    $headers = requests_plain($headers) ?? [];
    if ($params) {
        $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($params);
    }
    $body = null;
    if ($json !== null) {
        $body = json_encode(requests_plain($json), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers += ['Content-Type' => 'application/json'];
    } elseif ($data !== null) {
        $data = requests_plain($data);
        $body = is_array($data) ? http_build_query($data) : (string) $data;
        if (is_array($data)) {
            $headers += ['Content-Type' => 'application/x-www-form-urlencoded'];
        }
    }
    $auth = requests_plain($auth);
    if (is_array($auth) && count($auth) === 2) {
        $headers += ['Authorization' => 'Basic ' . base64_encode($auth[0] . ':' . $auth[1])];
    }
    $headers += ['User-Agent' => 'phpyon-requests/0.1'];
    return function_exists('curl_init')
        ? requests_curl(strtoupper($method), $url, $headers, $body, (float) $timeout, $allow_redirects, $verify)
        : requests_stream(strtoupper($method), $url, $headers, $body, (float) $timeout, $allow_redirects, $verify);
}

function get(string $url, $params = null, $headers = null, $timeout = 30, $auth = null, bool $allow_redirects = true, bool $verify = true): Response
{
    return request('GET', $url, $params, null, null, $headers, $timeout, $auth, $allow_redirects, $verify);
}

function post(string $url, $data = null, $json = null, $headers = null, $params = null, $timeout = 30, $auth = null, bool $verify = true): Response
{
    return request('POST', $url, $params, $data, $json, $headers, $timeout, $auth, true, $verify);
}

function put(string $url, $data = null, $json = null, $headers = null, $timeout = 30, $auth = null): Response
{
    return request('PUT', $url, null, $data, $json, $headers, $timeout, $auth);
}

function patch(string $url, $data = null, $json = null, $headers = null, $timeout = 30, $auth = null): Response
{
    return request('PATCH', $url, null, $data, $json, $headers, $timeout, $auth);
}

function delete(string $url, $headers = null, $timeout = 30, $auth = null): Response
{
    return request('DELETE', $url, null, null, null, $headers, $timeout, $auth);
}

function head(string $url, $headers = null, $timeout = 30): Response
{
    return request('HEAD', $url, null, null, null, $headers, $timeout);
}

function requests_curl(string $method, string $url, array $headers, ?string $body, float $timeout, bool $redirects, bool $verify): Response
{
    $curl = curl_init($url);
    $lines = [];
    foreach ($headers as $name => $value) {
        $lines[] = "{$name}: {$value}";
    }
    $received = [];
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $lines,
        CURLOPT_TIMEOUT_MS => (int) ($timeout * 1000),
        CURLOPT_FOLLOWLOCATION => $redirects,
        CURLOPT_SSL_VERIFYPEER => $verify,
        CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
        CURLOPT_NOBODY => $method === 'HEAD',
        CURLOPT_HEADERFUNCTION => function ($c, string $line) use (&$received) {
            if (strpos($line, ':') !== false) {
                [$name, $value] = explode(':', $line, 2);
                $received[strtolower(trim($name))] = trim($value);
            } elseif (stripos($line, 'HTTP/') === 0) {
                $received = []; // a redirect: keep the last answer's headers
            }
            return strlen($line);
        },
    ]);
    if ($body !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
    }
    $text = curl_exec($curl);
    if ($text === false) {
        $error = curl_error($curl);
        $timedOut = curl_errno($curl) === CURLE_OPERATION_TIMEDOUT;
        curl_close($curl);
        throw new RequestException(($timedOut ? 'Timeout: ' : 'Connection error: ') . $error);
    }
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $final = (string) curl_getinfo($curl, CURLINFO_EFFECTIVE_URL);
    curl_close($curl);
    return new Response($status, (string) $text, $received, $final);
}

function requests_stream(string $method, string $url, array $headers, ?string $body, float $timeout, bool $redirects, bool $verify): Response
{
    $lines = '';
    foreach ($headers as $name => $value) {
        $lines .= "{$name}: {$value}\r\n";
    }
    $context = stream_context_create([
        'http' => ['method' => $method, 'header' => $lines, 'content' => $body ?? '', 'timeout' => $timeout,
            'ignore_errors' => true, 'follow_location' => $redirects ? 1 : 0],
        'ssl' => ['verify_peer' => $verify, 'verify_peer_name' => $verify],
    ]);
    $text = @file_get_contents($url, false, $context);
    if ($text === false) {
        throw new RequestException('Connection error: ' . (error_get_last()['message'] ?? $url));
    }
    $status = 0;
    $received = [];
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) {
            $status = (int) $m[1];
            $received = [];
        } elseif (strpos($line, ':') !== false) {
            [$name, $value] = explode(':', $line, 2);
            $received[strtolower(trim($name))] = trim($value);
        }
    }
    return new Response($status, $text, $received, $url);
}

/** phpyon's lists and dicts as plain PHP arrays. */
function requests_plain($value)
{
    if ($value instanceof PyList || $value instanceof PyDict) {
        $value = $value->items;
    }
    return is_array($value) ? array_map('requests_plain', $value) : $value;
}
