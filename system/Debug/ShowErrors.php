<?php

namespace App\system\Debug;

use App\system\HttpException;
use App\system\Middleware\Middleware;
use App\system\Request;
use App\system\Response;
use App\system\View\View;
use Throwable;

/**
 * Explains unexpected exceptions while developing: the message, the code around
 * the line and the calls that led there.
 *
 * It sits inside HandleErrors and only exists in debug mode. HttpExceptions
 * pass through, because they are answers, not mistakes.
 */
class ShowErrors implements Middleware {
    private const CONTEXT = 6;

    public function __construct(private readonly View $view) {
    }

    public function process(Request $request, callable $next): Response {
        try {
            return $next($request);
        } catch (HttpException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            error_log((string) $exception);
            $errors = [];
            for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
                $errors[] = $this->describe($current);
            }
            return $request->wantsHtml()
                ? $this->view->render('error', ['request' => $request, 'errors' => $errors], 500)
                : Response::json(['message' => $errors[0]['message'], 'code' => 500, 'exception' => $errors[0]['class'],
                    'at' => "{$errors[0]['file']}:{$errors[0]['line']}"], 500);
        }
    }

    private function describe(Throwable $exception): array {
        // A compiled template has the same line numbers as its source, so show the source.
        $file = View::sourceOf($exception->getFile()) ?? $exception->getFile();
        $calls = [];
        foreach ($exception->getTrace() as $frame) {
            // Arguments are left out: they may contain passwords.
            $calls[] = [
                'call' => ($frame['class'] ?? '') . ($frame['type'] ?? '') . $frame['function'] . '()',
                'at' => isset($frame['file']) ? (View::sourceOf($frame['file']) ?? $frame['file']) . ':' . $frame['line'] : 'PHP itself',
            ];
        }
        $lines = is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES) ?: []) : [];
        return [
            'class' => $exception::class,
            'message' => preg_match('//u', $exception->getMessage()) ? $exception->getMessage() : 'The message is not valid UTF-8.',
            'file' => $file,
            'line' => $exception->getLine(),
            'code' => array_slice($lines, max(0, $exception->getLine() - 1 - self::CONTEXT), self::CONTEXT * 2 + 1, true),
            'calls' => $calls,
        ];
    }
}
