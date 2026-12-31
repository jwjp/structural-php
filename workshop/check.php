<?php

/**
 * Checks one solution and prints the result as JSON:
 *
 *     php workshop/check.php 1-container path/to/your/file.php [ko]
 *
 * bin/workshop runs it in its own process, so a fatal error or an endless
 * loop in the solution ends this script and not the tool.
 */

declare(strict_types=1);

namespace Workshop;

use RuntimeException;
use Throwable;

final class Failed extends RuntimeException {
}

/** Explains failures in another language when the lesson has a file for it, such as ko.php. */
final class Words {
    /** @var array<string, string>|null English text => translation. */
    public static ?array $known = null;
    /** @var array<string, true> Texts without a translation; tests/workshop.php makes sure there are none. */
    public static array $unknown = [];

    /** "a: b" is translated part by part, because a or b may be a value. */
    public static function say(string $text): string {
        if (self::$known === null) {
            return $text;
        }
        $parts = explode(': ', $text);
        $translated = array_map(static fn (string $part): string => self::$known[$part] ?? $part, $parts);
        // Requests such as "GET /foo" are the same in every language.
        if ($translated === $parts && !preg_match('/^[A-Z]+ \S+$/', $text)) {
            self::$unknown[$text] = true;
        }
        return implode(': ', $translated);
    }
}

function expect(mixed $expected, mixed $actual, string $what): void {
    $what = Words::say($what);
    if ($expected !== $actual) {
        throw new Failed("{$what}\n  " . Words::say('expected') . ': ' . show($expected) . "\n  " . Words::say('received') . ': ' . show($actual));
    }
}

/** Runs $work and returns the exception it must throw. */
function expectException(callable $work, string $what): Throwable {
    $what = Words::say($what);
    try {
        $work();
    } catch (\Exception $exception) {
        return $exception;
    }
    throw new Failed("{$what}\n  " . Words::say('expected') . ': ' . Words::say('an exception') . "\n  " . Words::say('received') . ': ' . Words::say('none'));
}

function show(mixed $value): string {
    return is_object($value) ? 'an object of ' . $value::class : (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
}

(static function (string $lesson, string $file, string $language): void {
    $result = ['passed' => 0, 'total' => 0, 'step' => null, 'error' => null, 'output' => ''];
    $finished = false;
    ini_set('display_errors', '0');
    ini_set('log_errors', '0');
    // Endless recursion must hit the memory limit, also where php.ini sets none; an endless loop hits the time limit.
    ini_set('memory_limit', '128M');
    set_time_limit(2);
    set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
        throw new \ErrorException($message, 0, $severity, $file, $line);
    });
    ob_start();
    $answer = static function () use (&$result, &$finished): void {
        if ($finished) {
            return;
        }
        $finished = true;
        while (ob_get_level() > 1) {
            ob_end_clean();
        }
        $result['output'] = (string) ob_get_clean();
        if ($result['step'] !== null && $result['error'] === null) {
            $error = error_get_last();
            $result['error'] = $error === null ? Words::say('The script stopped early. Is there an exit in your code?')
                : strtok($error['message'], "\n") . ' (' . sprintf(Words::say('line %d'), $error['line']) . ')';
        }
        if (Words::$known !== null) {
            $result['untranslated'] = array_keys(Words::$unknown);
        }
        echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
    };
    // Shutdown functions run even after a fatal error, so there is always an answer.
    register_shutdown_function($answer);

    $steps = [];
    try {
        // Load the lesson first, so even a syntax error is reported together with its task.
        $steps = (require __DIR__ . "/{$lesson}/lesson.php")['steps'];
        $result['total'] = count($steps);
        if (preg_match('/^[a-z]{2}$/D', $language) && is_file(__DIR__ . "/{$lesson}/{$language}.php")) {
            $translation = require __DIR__ . "/{$lesson}/{$language}.php";
            Words::$known = $translation['messages'] + require __DIR__ . "/{$language}.php";
            foreach ($steps as $index => $step) {
                $steps[$index] = array_combine(['title', 'task', 'hint'], $translation['steps'][$index]) + $step;
            }
        }
        $result['step'] = array_diff_key($steps[0], ['check' => 0]);
        require $file;
        foreach ($steps as $step) {
            $result['step'] = array_diff_key($step, ['check' => 0]);
            $step['check']();
            $result['passed']++;
        }
        $result['step'] = null;
    } catch (Failed $exception) {
        $result['error'] = $exception->getMessage();
    } catch (Throwable $exception) {
        $where = $exception->getFile() === realpath($file) ? ' (' . sprintf(Words::say('line %d'), $exception->getLine()) . ')' : '';
        $result['error'] = $exception::class . ': ' . $exception->getMessage() . $where;
    }
    $answer();
})($argv[1], $argv[2], $argv[3] ?? 'en');
