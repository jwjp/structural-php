<?php

namespace Workshop\Alarm;

use Workshop\ErrorHandler;
use function Workshop\expect;

/** An error that is meant for the client, such as "this page does not exist". */
class HttpError extends \RuntimeException {
    public function __construct(public readonly int $status, string $message) {
        parent::__construct($message);
    }
}

const GENERIC = [500, 'Internal Server Error'];

/** Runs $action in a handler with a fresh log. Returns [answer, log]. */
$run = static function (callable $action): array {
    $log = [];
    $answer = (new ErrorHandler(static function (string $line) use (&$log): void {
        $log[] = $line;
    }))->handle($action);
    return [$answer, $log];
};

return [
    'title' => 'Error handling',
    'goal' => 'Answer every failure, tell the client what helps, and tell the log the rest.',
    'compare' => 'system/Middleware/HandleErrors.php',
    'steps' => [
        [
            'title' => 'When nothing fails',
            'task' => 'handle($action) calls $action(), which returns a text, and returns [200, that text].',
            'hint' => 'return [200, $action()];',
            'check' => static fn () => expect([200, 'Hello'], $run(static fn (): string => 'Hello')[0], 'The answer'),
        ],
        [
            'title' => 'Keep details to yourself',
            'task' => 'When $action throws, return [500, "Internal Server Error"]. The message may contain a password or a path, so it must not be in the answer.',
            'hint' => 'try { ... } catch (\Exception $exception) { ... }',
            'check' => static fn () => expect(GENERIC, $run(static fn () => throw new \RuntimeException('Access denied for root, password secret'))[0], 'The answer'),
        ],
        [
            'title' => 'Tell the log',
            'task' => 'Nobody can repair what nobody sees. Call the $log function once for each failure, with a line that contains the class and the message of the exception. Log nothing when all is well.',
            'hint' => '($this->log)($exception::class . ": " . $exception->getMessage()). The parentheses around $this->log are needed.',
            'check' => static function () use ($run): void {
                [, $log] = $run(static fn () => throw new \DomainException('disk full'));
                expect(1, count($log), 'Number of log lines');
                expect(true, str_contains($log[0], 'DomainException') && str_contains($log[0], 'disk full'), "The line must contain the class and the message. It was: {$log[0]}");
                expect([], $run(static fn (): string => 'Hello')[1], 'The log without a failure');
            },
        ],
        [
            'title' => 'Exceptions are not everything',
            'task' => 'Calling a method on null or passing a wrong type throws an \Error, which is not an \Exception. Handle it the same way.',
            'hint' => 'Both implement \Throwable.',
            'check' => static function () use ($run): void {
                [$answer, $log] = $run(static fn () => null->missing());
                expect(GENERIC, $answer, 'The answer');
                expect(1, count($log), 'Number of log lines');
            },
        ],
        [
            'title' => 'Errors for the client',
            'task' => 'throw new HttpError(404, "There is no book 7") is written for the client: return [404, "There is no book 7"]. It is not a defect, so do not log it.',
            'hint' => 'Catch the special class first: catch (HttpError $error), then catch (\Throwable $exception).',
            'check' => static function () use ($run): void {
                [$answer, $log] = $run(static fn () => throw new HttpError(404, 'There is no book 7'));
                expect([404, 'There is no book 7'], $answer, 'The answer');
                expect([], $log, 'The log');
            },
        ],
        [
            'title' => 'Warnings are failures too',
            'task' => 'After reading a missing array key, PHP only warns and goes on with null. Turn warnings into exceptions while $action runs, and restore the previous handler afterwards. A call silenced with @ stays silent.',
            'hint' => 'set_error_handler() with a function that throws new \ErrorException($message, 0, $severity, $file, $line), and restore_error_handler() in finally. For @, the function returns true when (error_reporting() & $severity) is 0.',
            'check' => static function () use ($run): void {
                $outside = [];
                set_error_handler(static function (int $severity, string $message) use (&$outside): bool {
                    $outside[] = $message;
                    return true;
                });
                try {
                    $price = static fn (array $book): string => 'Price: ' . $book['price'];
                    [$answer, $log] = $run(static fn (): string => $price([]));
                    expect(GENERIC, $answer, 'The answer after a warning');
                    expect(1, count($log), 'Number of log lines');
                    expect([200, 'none'], $run(static fn (): string => @$GLOBALS['workshop']['missing'] ?: 'none')[0], 'A silenced warning');
                    $outside = [];
                    trigger_error('outside', E_USER_WARNING);
                    expect(['outside'], $outside, 'The previous handler must be back afterwards');
                } finally {
                    restore_error_handler();
                }
            },
        ],
        [
            'title' => 'No half pages',
            'task' => '$action may print something before it fails. Throw that text away, so the error is the whole answer. When $action succeeds, its text is printed as usual.',
            'hint' => 'ob_start() before the call. Afterwards ob_end_flush() prints the text, and ob_end_clean() discards it.',
            'check' => static function () use ($run): void {
                $printed = static function (callable $action) use ($run): string {
                    $level = ob_get_level();
                    ob_start();
                    $run($action);
                    expect($level + 1, ob_get_level(), 'Every ob_start() needs an end');
                    return (string) ob_get_clean();
                };
                expect('', $printed(static function (): string {
                    echo '<table><tr>';
                    throw new \RuntimeException('failed in the middle');
                }), 'What is printed before a failure');
                expect('', $printed(static function (): string {
                    echo '<table><tr>';
                    throw new HttpError(404, 'There is no book 7');
                }), 'What is printed before an error for the client');
                expect('note', $printed(static function (): string {
                    echo 'note';
                    return 'Hello';
                }), 'What is printed without a failure');
            },
        ],
    ],
];
