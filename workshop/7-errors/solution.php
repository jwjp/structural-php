<?php

namespace Workshop;

use Workshop\Alarm\HttpError;

class ErrorHandler {
    /** @param \Closure $log Takes one line of text. */
    public function __construct(private \Closure $log) {
    }

    /** @return array{int, string} The status and the text of the answer. */
    public function handle(callable $action): array {
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return true;
            }
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });
        ob_start();
        try {
            $text = $action();
            ob_end_flush();
            return [200, $text];
        } catch (HttpError $error) {
            ob_end_clean();
            return [$error->status, $error->getMessage()];
        } catch (\Throwable $exception) {
            ob_end_clean();
            ($this->log)($exception::class . ': ' . $exception->getMessage());
            return [500, 'Internal Server Error'];
        } finally {
            restore_error_handler();
        }
    }
}
