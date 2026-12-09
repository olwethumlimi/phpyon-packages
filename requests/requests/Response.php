<?php
// requests.Response and the errors.

/** What came back: status_code, text, json(), headers, ok, raise_for_status(). */
class Response
{
    /** @var int */
    public $status_code;
    /** @var string */
    public $text;
    /** @var string */
    public $content;
    /** @var array<string, string> lower-case names */
    public $headers;
    /** @var string the last URL, after redirects */
    public $url;
    /** @var bool status below 400 */
    public $ok;

    public function __construct(int $status, string $text, array $headers, string $url)
    {
        $this->status_code = $status;
        $this->text = $text;
        $this->content = $text;
        $this->headers = $headers;
        $this->url = $url;
        $this->ok = $status > 0 && $status < 400;
    }

    /** The body as JSON; a JSONDecodeError when it is not. */
    public function json()
    {
        $value = json_decode($this->text, true);
        if ($value === null && json_last_error() !== JSON_ERROR_NONE) {
            throw new JSONDecodeError('Response is not JSON: ' . json_last_error_msg());
        }
        return $value;
    }

    public function header(string $name, $default = null)
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    /** An HTTPError for 4xx and 5xx answers. */
    public function raise_for_status(): void
    {
        if (!$this->ok) {
            throw new HTTPError("{$this->status_code} Error for url: {$this->url}", $this);
        }
    }
}

class RequestException extends Exception
{
}

class HTTPError extends RequestException
{
    /** @var Response */
    public $response;

    public function __construct(string $message, Response $response)
    {
        parent::__construct($message);
        $this->response = $response;
    }
}

class JSONDecodeError extends RequestException
{
}
