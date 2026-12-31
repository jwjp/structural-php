<?php

/**
 * Puts your classes from the workshop into the real framework.
 *
 * Lessons are simpler than the framework, so each one has an adapter: a class
 * with the name and the methods of the framework's own class, which leaves the
 * work to yours. Adapters are loaded instead of the original files, and nothing
 * in system/ knows about them.
 */

declare(strict_types=1);

namespace Workshop;

/** Lesson => the framework class it can replace. The other lessons have no direct counterpart. */
const PARTS = [
    '1-container' => \App\system\Container::class,
    '2-pipeline' => \App\system\Middleware\Pipeline::class,
    '3-router' => \App\system\Routing\Route::class,
    '4-templates' => \App\system\View\Compiler::class,
    '7-errors' => \App\system\Middleware\HandleErrors::class,
];

/**
 * Call it after the normal autoloader is registered and before the application is created.
 *
 * @param array<string, string> $files Lesson => file with your class
 */
function plugIn(array $files): void {
    foreach ($files as $lesson => $file) {
        if (!isset(PARTS[$lesson])) {
            throw new \InvalidArgumentException("Lesson '{$lesson}' has no counterpart in the framework.");
        }
        // Lessons also define the classes that solutions use, such as HttpError.
        require_once __DIR__ . "/{$lesson}/lesson.php";
        require_once $file;
        if ($lesson === '4-templates') {
            // Templates must be compiled again when your compiler changes.
            define('WORKSHOP_COMPILER', md5_file($file) . md5_file(__DIR__ . "/{$lesson}/adapter.php"));
        }
    }
    $adapters = array_intersect_key(PARTS, $files);
    spl_autoload_register(static function (string $class) use ($adapters): void {
        $lesson = array_search($class, $adapters, true);
        if ($lesson !== false) {
            require __DIR__ . "/{$lesson}/adapter.php";
        }
    }, prepend: true);
}
