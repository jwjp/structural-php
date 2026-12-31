<?php

/** Router script of "php bin/workshop run": the normal front controller with your parts in place. */

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once __DIR__ . '/parts.php';

try {
    $files = [];
    foreach (array_filter(explode(',', (string) getenv('WORKSHOP_PARTS'))) as $lesson) {
        $files[$lesson] = __DIR__ . "/my/{$lesson}.php";
    }
    Workshop\plugIn($files);
} catch (Throwable $exception) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo $exception::class, ': ', $exception->getMessage(), "\n", $exception->getFile(), ':', $exception->getLine(), "\n";
    return true;
}

// Returns false for files such as style sheets, which PHP's server then sends itself.
return require dirname(__DIR__) . '/public/index.php';
