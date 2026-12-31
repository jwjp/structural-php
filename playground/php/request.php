<?php

/**
 * Handles one request in the browser. The page writes /input.json and reads
 * /output.json; the SQLite file is carried from one run to the next.
 */

declare(strict_types=1);

use App\Application;
use App\system\Database\Migrator;
use App\system\Request;

require __DIR__ . '/autoload.php';

(static function (): void {
    ini_set('display_errors', '0');
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        if (!(error_reporting() & $severity)) {
            return false;
        }
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    $root = dirname(__DIR__);
    try {
        $input = json_decode((string) file_get_contents('/input.json'), true, flags: JSON_THROW_ON_ERROR);

        // A separate application, so that migrating does not appear in the trace.
        $setup = Application::create(debug: false);
        (new Migrator($setup->container()->get(PDO::class), $root . '/database/migrations'))->migrate();
        unset($setup);

        parse_str($input['body'], $body);
        parse_str((string) parse_url($input['path'], PHP_URL_QUERY), $query);
        $kernel = Application::create(debug: true);
        $response = $kernel->handle(new Request($input['method'], $input['path'], $query, $body, ['accept' => $input['accept']]));
        $trace = $response->header('X-Trace');
        $output = [
            'status' => $response->status,
            'headers' => $response->headers,
            'body' => $response->body,
            'trace' => $trace === null ? null : $kernel->handle(new Request('GET', $trace))->body,
        ];
    } catch (Throwable $exception) {
        // The application could not even start, for example because of a syntax error in routes.php.
        $output = ['error' => $exception::class . ': ' . $exception->getMessage()
            . "\n" . str_replace($root . '/', '', $exception->getFile()) . ':' . $exception->getLine()];
    }
    file_put_contents('/output.json', json_encode($output, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
})();
