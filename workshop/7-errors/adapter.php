<?php

namespace App\system\Middleware;

use App\system\HttpException;
use App\system\Request;
use App\system\Response;
use Closure;
use Throwable;
use Workshop\Alarm\HttpError;

/**
 * The framework's error middleware on top of your error handler.
 *
 * Yours decides about status, message and log. This class turns that into a
 * page or JSON, and translates between HttpException and the lesson's HttpError.
 */
class HandleErrors implements Middleware {
    public function process(Request $request, callable $next): Response {
        return self::run(static fn (): Response => $next($request), $request);
    }

    public static function render(Throwable $exception, ?Request $request = null): Response {
        return self::run(static fn (): never => throw $exception, $request);
    }

    private static function run(Closure $work, ?Request $request): Response {
        $response = null;
        $headers = ['Vary' => 'Accept'];
        [$status, $text] = (new \Workshop\ErrorHandler(static function (string $line): void {
            error_log($line);
        }))->handle(static function () use ($work, &$response, &$headers): string {
            try {
                $response = $work();
            } catch (HttpException $exception) {
                $headers += $exception->headers();
                throw new HttpError($exception->status(), $exception->getMessage());
            }
            return '';
        });
        if ($status === 200 && $response !== null) {
            return $response;
        }
        if ($request?->wantsHtml() !== true) {
            return Response::json(['message' => $text, 'code' => $status], $status, $headers);
        }
        $text = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return Response::html(
            "<!doctype html><html lang=\"en\"><meta charset=\"UTF-8\"><meta name=\"viewport\" content=\"width=device-width\">"
            . "<title>{$status}</title><link rel=\"stylesheet\" href=\"/assets/css/app.css\">"
            . "<main class=\"page\"><h1>{$status}</h1><p>{$text}</p><p><a href=\"/\">Home</a></p></main></html>",
            $status,
            $headers
        );
    }
}
