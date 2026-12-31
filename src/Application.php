<?php

namespace App;

use App\Middleware\SecurityHeaders;
use App\system\Container;
use App\system\Database;
use App\system\Debug\DebugTools;
use App\system\Debug\ShowErrors;
use App\system\Ini;
use App\system\Kernel;
use App\system\Middleware\HandleErrors;
use App\system\Routing\Routes;
use App\system\View\View;
use PDO;

/**
 * Wires the application together: services in the container, the route
 * table and the global middleware. public/index.php and the tests both
 * start here.
 */
final class Application {
    /** @param ?bool $debug Records requests and explains errors. The default is [APP] DEBUG. */
    public static function create(?Ini $ini = null, ?bool $debug = null): Kernel {
        $root = dirname(__DIR__);
        $ini ??= new Ini();

        // In debug mode each part is replaced by a subclass that records what it does.
        $debug ??= self::isDebug($ini);
        $tools = $debug ? new DebugTools($root . '/.runtime') : null;
        $container = $tools?->container() ?? new Container();

        $container->instance(Ini::class, $ini);

        // One connection per request, opened the first time something needs it.
        $container->singleton(PDO::class, static function (Container $c) use ($tools): PDO {
            $settings = $c->get(Ini::class)->getAll()['DATABASE'] ?? [];
            return $tools?->connect($settings) ?? Database::connect($settings);
        });

        $views = [$root . '/views', $root . '/.runtime/views'];
        $container->singleton(View::class, static fn (): View => $tools?->view(...$views) ?? new View(...$views));

        $routes = $tools?->routes() ?? new Routes();
        (require __DIR__ . '/routes.php')($routes);
        $container->instance(Routes::class, $routes);

        // Outermost first. HandleErrors sits inside SecurityHeaders so that an
        // exception becomes an error response before SecurityHeaders adds its
        // headers; error pages get the same headers as normal pages.
        $middleware = [SecurityHeaders::class, HandleErrors::class, ...($debug ? [ShowErrors::class] : [])];
        return $tools?->kernel($container, $routes, $middleware) ?? new Kernel($container, $routes, $middleware);
    }

    /** Without a setting, debug mode is on for PHP's development server and off everywhere else. */
    private static function isDebug(Ini $ini): bool {
        $app = $ini->getAll()['APP'] ?? [];
        $setting = getenv('APP_DEBUG');
        $setting = $setting !== false ? $setting : (is_array($app) ? $app['DEBUG'] ?? null : null);
        return $setting === null ? PHP_SAPI === 'cli-server' : filter_var($setting, FILTER_VALIDATE_BOOL);
    }
}
