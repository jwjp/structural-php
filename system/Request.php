<?php

namespace App\system;

class Request {
    public function __construct(
        public readonly string $method,
        public readonly string $uri,
        public readonly array $query = [],
        public readonly array $body = [],
        public readonly array $headers = [],
        public readonly ?string $rawBody = null
    ) {
    }

    public function path(): string {
        // Not parse_url(): it rejects valid request targets such as "/foo/7:1" and reads "//foo/bar" as a host name.
        $path = preg_replace('~^[a-z][a-z0-9+.-]*://[^/?#]*~i', '', $this->uri);
        return '/' . trim(substr($path, 0, strcspn($path, '?#')), '/');
    }

    /** Reads a header case-insensitively. */
    public function header(string $name): ?string {
        return array_change_key_case($this->headers)[strtolower($name)] ?? null;
    }

    /** Browsers ask for text/html when a page is opened; API clients usually do not. */
    public function wantsHtml(): bool {
        return str_contains(strtolower((string) $this->header('Accept')), 'text/html');
    }

    /** Query parameters for reads, the parsed body for writes. HEAD must see what GET sees. */
    public function input(): array {
        return in_array($this->method, ['GET', 'HEAD'], true) ? $this->query : $this->body;
    }

    public static function fromGlobals(?string $rawBodyOverride = null): self {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $headers = self::headersFromGlobals();
        $rawBody = $rawBodyOverride ?? (file_get_contents('php://input') ?: '');
        $body = $_POST;

        if ($method === 'POST' && is_string($body['_method'] ?? null)) {
            $override = strtoupper($body['_method']);
            if (in_array($override, ['PATCH', 'PUT', 'DELETE'], true)) {
                $method = $override;
                unset($body['_method']);
            }
        }

        if ($body === [] && $rawBody !== '' && $method !== 'GET') {
            $contentType = strtolower(strtok($headers['content-type'] ?? '', ';') ?: '');
            if ($contentType === 'application/json') {
                $decoded = json_decode($rawBody, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    throw new HttpException(400, 'Request body must contain valid JSON.');
                }
                // {} and [] both decode to an empty array, so look at the text to tell them apart.
                if (!is_array($decoded) || ltrim($rawBody)[0] !== '{') {
                    throw new HttpException(400, 'JSON request body must be an object.');
                }
                $body = $decoded;
            } elseif ($contentType === 'application/x-www-form-urlencoded' || $contentType === '') {
                parse_str($rawBody, $body);
            } else {
                throw new HttpException(415, 'Unsupported request content type.');
            }
        }

        return new self($method, $_SERVER['REQUEST_URI'] ?? '/', $_GET, $body, $headers, $rawBody);
    }

    private static function headersFromGlobals(): array {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = (string) $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        return $headers;
    }
}
