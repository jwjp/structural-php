<?php

// What Composer's autoloader does for this project, in a few lines. The browser has no vendor directory.
spl_autoload_register(static function (string $class): void {
    foreach (['App\\system\\' => 'system/', 'App\\' => 'src/'] as $prefix => $directory) {
        if (str_starts_with($class, $prefix)) {
            $file = dirname(__DIR__) . '/' . $directory . strtr(substr($class, strlen($prefix)), '\\', '/') . '.php';
            if (is_file($file)) {
                require $file;
                return;
            }
        }
    }
});
