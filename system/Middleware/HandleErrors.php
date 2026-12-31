<?php

namespace App\system\Middleware;

use App\system\HttpException;
use App\system\Request;
use App\system\Response;
use Throwable;

/**
 * Turns exceptions thrown further down the pipeline into error responses: a
 * small page for browsers, JSON for everyone else.
 *
 * Put it first in the global middleware list so it wraps everything else.
 * HttpException messages are written for clients and are shown as-is. Any
 * other exception is logged and answered with a generic 500 so internal
 * details such as SQL errors or file paths do not leak.
 */
class HandleErrors implements Middleware {
    public function process(Request $request, callable $next): Response {
        try {
            return $next($request);
        } catch (Throwable $exception) {
            return self::render($exception, $request);
        }
    }

    public static function render(Throwable $exception, ?Request $request = null): Response {
        if ($exception instanceof HttpException) {
            return self::respond($exception->status(), self::utf8($exception->getMessage()), $request, $exception->headers());
        }

        error_log($exception::class . ': ' . $exception->getMessage() . ' in ' . $exception->getFile() . ':' . $exception->getLine());
        return self::respond(500, HttpException::defaultMessage(500), $request);
    }

    private static function respond(int $status, string $message, ?Request $request, array $headers = []): Response {
        $headers += ['Vary' => 'Accept'];
        if ($request?->wantsHtml() !== true) {
            return Response::json(['message' => $message, 'code' => $status], $status, $headers);
        }
        // Written by hand, not with the template engine, so it also works when the engine is what failed.
        $text = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return Response::html(
            "<!doctype html><html lang=\"en\"><meta charset=\"UTF-8\"><meta name=\"viewport\" content=\"width=device-width\">"
            . "<title>{$status}</title><link rel=\"stylesheet\" href=\"/assets/css/app.css\">"
            . "<main class=\"page\"><h1>{$status}</h1><p>{$text}</p><p><a href=\"/\">Home</a></p></main></html>",
            $status,
            $headers
        );
    }

    /** Messages can quote the request path, and a path may contain bytes that JSON cannot encode. */
    private static function utf8(string $message): string {
        return preg_match('//u', $message) ? $message : preg_replace('/[^\x20-\x7E]/', '?', $message);
    }
}
